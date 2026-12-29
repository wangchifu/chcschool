<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Net_DNS2_Resolver;
use Net_DNS2_Updater;
use Net_DNS2_RR;
use Net_DNS2_Exception;
use Carbon\Carbon;

class DnsController extends Controller 
{    
    private $dns_data;    
    private $dnsServer;
    private $zoneDomain;
    private $pdo;

    public function __construct()
    {        
        $this->dnsServer = env('DDNS_SERVER', '127.0.0.1');               
        // 遠端資料庫設定
        $host     = $this->dnsServer;
        $port     = 3306;             
        $dbName   = 'dns_records';      
        $username = env('DDNS_DB_USER');           
        $password = env('DDNS_DB_PASS');

        // 設定 DSN (Data Source Name)
        $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
        
        try {
            $this->pdo = new \PDO($dsn, $username, $password, [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT            => 3, // 建議超時設為 3 秒，避免遠端 DB 沒通時讓網頁卡死太久
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
        } catch (\PDOException $e) {
            // 連線失敗時設為 null，讓後續的 if ($this->pdo) 判斷式能優雅地略過 DB 操作，不會讓整頁爛掉
            $this->pdo = null;
            \Log::error("MySQL 連線失敗: " . $e->getMessage());
        }
    }

    public function index(Request $request, $my_zoneDomain = null)
    {                
        if (!str_contains(auth()->user()->kind ?? '', '資訊')) {
            return redirect()->route('index');
        }                
        $dns_data = $this->getDnsData();
        $this->zoneDomain = (empty($my_zoneDomain)) ? $dns_data['ipv4'][0] : $my_zoneDomain;        
        if (!in_array($this->zoneDomain, $dns_data['ipv4'])) {
            return redirect()->route('index')->with('error', '您無權限管理此網域的 DNS 記錄！');
        }        
        $records = [];
        $error = null;

        // 取得持久化快取中 3 小時內新增的紀錄清單
        $recentAdded = Cache::get('recent_dns_records', []);

        // 💡 1. 從 MySQL 讀取備註並建立對應表（放在迴圈外，只查一次資料庫）
        $notesMap = [];
        if ($this->pdo) {
            $sql = "SELECT name, type, value, note FROM forward WHERE zone = :zone";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':zone' => $this->zoneDomain]);

            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $keyName  = strtolower(rtrim($row['name'], '.'));
                $keyType  = strtoupper($row['type']);
                $keyValue = strtolower(rtrim($row['value'], '.'));

                $mapKey = "{$keyName}|{$keyType}|{$keyValue}";
                $notesMap[$mapKey] = $row['note'];
            }
        }

        try {
            $resolver = new Net_DNS2_Resolver([
                'nameservers' => [$this->dnsServer],
                'timeout'     => 5,
            ]);

            $response = $resolver->query($this->zoneDomain, 'AXFR');

            foreach ($response->answer as $rr) {
                if ($rr->type !== 'SOA') {
                    $rawName = rtrim($rr->name, '.'); // 轉送回來的名稱 (如: chc.edu.tw)
                    
                    // 1. 名稱轉換：如果等於 zoneDomain，名稱統一轉成 '@'
                    $displayName = \App\Support\DnsRecordRules::relativeName($rawName, $this->zoneDomain);

                    // 2. 針對 NS、CNAME、MX、A/AAAA 精確拿取原始紀錄值（保留真實點號）
                    $value = \App\Support\DnsRecordRules::displayValue($rr);

                    // 判斷該名稱是否在 3 小時內新增過
                    $createdAt = isset($recentAdded[$displayName]) ? Carbon::parse($recentAdded[$displayName]) : null;

                    // 💡 2. 進行 MySQL 備註比對（直接利用迴圈外整理好的 $notesMap）
                    $cleanName  = strtolower(rtrim($displayName, '.'));
                    $cleanType  = strtoupper($rr->type);
                    $cleanValue = strtolower(rtrim($value, '.'));
                    $lookupKey  = "{$cleanName}|{$cleanType}|{$cleanValue}";

                    $note = $notesMap[$lookupKey] ?? null;

                    $records[] = [
                        'name'       => $displayName,
                        'type'       => $rr->type,
                        'ttl'        => $rr->ttl,
                        'value'      => trim($value),
                        'note'       => $note, // 成功帶入備註
                        'created_at' => $createdAt,
                    ];
                }
            }

        } catch (Net_DNS2_Exception $e) {
            $error = '無法抓取 Zone 記錄 (請確認 163.23.200.6 是否有開啟 allow-transfer): ' . $e->getMessage();
        }        
        $schools = config('chcschool.schools', []);        

        return view('dns.index', [
            'dns_data'   => $dns_data,
            'dnsServer'  => $this->dnsServer,
            'zoneDomain' => $this->zoneDomain,
            'records'    => $records,
            'error'      => $error,
            'schools'    => $schools,
        ]);
    }

    /**
     * 新增正解記錄
     */
    public function store(Request $request)
    {        
        $request->validate([
            'name'       => 'required|string',
            'type'       => 'required|string|in:A,AAAA,CNAME,TXT,MX,SRV,CAA',
            'ttl_option' => 'required|string',
            'value'      => 'required|string',
            'note'       => 'nullable|string|max:255', // 可為空值，最多 255 字元
        ]);

        $this->zoneDomain = $request->input('zoneDomain');
        if ($denied = $this->denyUnlessOwnsZone($this->zoneDomain, 'ipv4')) {
            return $denied;
        }

        $name      = trim($request->input('name'));
        $type      = strtoupper($request->input('type'));
        $ttlOption = $request->input('ttl_option');
        $value     = trim($request->input('value'));
        $note      = $request->input('note'); // 取得備註內容 (未填則為 null)

        $ttlSeconds = $this->convertTtlToSeconds($ttlOption);

        // 送出前先檢查格式並正規化，不合法就直接回報，不送到 DNS 伺服器
        $checked = \App\Support\DnsRecordRules::check($type, $name, $value, $this->zoneDomain);
        if ($checked['error']) {
            return redirect()->back()->withInput()->with('error', '新增失敗：' . $checked['error']);
        }
        $value   = $checked['value'];
        $saveKey = $checked['name']; // '@' 或不含 Zone 的相對名稱
        $fqdn    = ($saveKey === '@' ? '' : $saveKey . '.') . $this->zoneDomain . '.';

        // CNAME 不能和同名的其他記錄並存
        if ($conflict = \App\Support\DnsRecordRules::cnameConflict($this->dnsServer, $this->zoneDomain, $fqdn, $type)) {
            return redirect()->back()->withInput()->with('error', '新增失敗：' . $conflict);
        }

        try {
            $updater = new Net_DNS2_Updater($this->zoneDomain, [
                'nameservers' => [$this->dnsServer],
                'timeout'     => 5,
            ]);

            $rr = \App\Support\DnsRecordRules::buildRecord($fqdn, $ttlSeconds, $type, $value, $checked['text']);
            $updater->add($rr);
            $updater->update();
            \App\Support\DnsAuditLog::record('add', $this->zoneDomain, $rr, $saveKey, $note);

            // 寫入持久化 Cache (僅保留 3 小時內的紀錄)
            $recentAdded = Cache::get('recent_dns_records', []);

            // 💡 1. 清理超過 3 小時 (10800 秒) 的舊資料
            $now = now();
            foreach ($recentAdded as $key => $timeStr) {
                if ($now->diffInSeconds(\Carbon\Carbon::parse($timeStr)) > 10800) {
                    unset($recentAdded[$key]);
                }
            }

            // 💡 2. 寫入本次新新增的紀錄
            $recentAdded[$saveKey] = $now->toDateTimeString();

            // 💡 3. 重新寫回 Cache (保存 3 小時)
            Cache::put('recent_dns_records', $recentAdded, 10800);            

            // 寫入 MySQL 資料庫 (加上 $this->pdo 連線檢查)
            if (!empty($note) && $this->pdo) {
                $sql = "INSERT INTO forward (name, type, value, zone, note) 
                        VALUES (:name, :type, :value, :zone, :note)";
                
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([
                    ':name'  => $saveKey,
                    ':type'  => $type,
                    ':value' => $checked['store'],
                    ':zone'  => $this->zoneDomain,
                    ':note'  => $note,
                ]);
            }

            return redirect()->route('dns.index')->with('success', "成功新增紀錄：{$saveKey} ({$type})");

        } catch (Net_DNS2_Exception $e) {
            return redirect()->route('dns.index')->with('error', "新增失敗: " . \App\Support\DnsRecordRules::errorText($e));
        }
    }

    /**
     * 刪除指定的正解記錄
     */
    public function destroy(Request $request)
    {
        $request->validate([
            'name'  => 'required|string',
            'type'  => 'required|string',
            'value' => 'nullable|string',
        ]);

        $this->zoneDomain = $request->input('zoneDomain');
        if ($denied = $this->denyUnlessOwnsZone($this->zoneDomain, 'ipv4')) {
            return $denied;
        }

        $name  = trim($request->input('name'));
        $type  = strtoupper($request->input('type'));
        $value = trim($request->input('value'));

        // 名稱與類型會被組成記錄字串，先擋掉會改變字串結構的字元
        if (!\App\Support\DnsRecordRules::isSafeToken($name) || !\App\Support\DnsRecordRules::isRecordType($type)) {
            return redirect()->back()->with('error', '刪除失敗：名稱或類型的格式不正確。');
        }

        // 💡 關鍵安全防護：禁止刪除根網域 (@) 的 NS 紀錄，避免 Zone 崩潰
        if (($name === '@' || $name === $this->zoneDomain) && $type === 'NS') {
            return redirect()->back()->with('error', '刪除失敗：系統保護中，禁止刪除根網域 (@) 的 NS 名稱伺服器紀錄！');
        }

        try {
            $updater = new Net_DNS2_Updater($this->zoneDomain, [
                'nameservers' => [$this->dnsServer],
                'timeout'     => 5,
            ]);

            // $name 來自列表，是「相對於 Zone 的名稱」(@ 代表 Zone 本身)，直接接上 Zone 即可。
            // 不能再把名稱裡的 Zone 去掉：有些記錄的名稱本身就含 Zone (例如誤建的 sfs3.fsjh.chc.edu.tw.fsjh.chc.edu.tw)，
            // 去掉會變成另一個名稱，結果刪不到卻顯示成功。
            $fullName = ($name === '@' ? '' : rtrim($name, '.') . '.') . $this->zoneDomain . '.';

            $rrString = "{$fullName} 86400 IN {$type}";
            if (!empty($value)) {
                $rrString .= " {$value}";
            }

            if (!empty($value)) {
                // 取回 DNS 上的原始記錄來刪，確保真的刪到列表上這一筆 (說明見 DnsRecordRules::findRecord)
                $rr = \App\Support\DnsRecordRules::findRecord($this->dnsServer, $this->zoneDomain, $fullName, $type, $value);
                if ($rr === false) {
                    return redirect()->back()->with('error', '刪除失敗：無法向 DNS 伺服器取得 Zone 內容，沒有執行刪除，請稍後再試。');
                }
                if ($rr === null) {
                    return redirect()->back()->with('error', '刪除失敗：在 DNS 上找不到這筆記錄（可能已被修改或刪除），請重新整理頁面後再試。');
                }
            } else {
                $rr = Net_DNS2_RR::fromString($rrString);
            }
            $updater->delete($rr);
            $updater->update();
            \App\Support\DnsAuditLog::record('delete', $this->zoneDomain, $rr, $name);

            // 💡 刪除 BIND9 紀錄成功後，同步刪除 MySQL forward 資料表中的備註
            // 只清「這一筆」的備註 (比對方式與列表顯示備註時相同：不分大小寫、忽略結尾的點)
            if ($this->pdo) {
                \App\Support\DnsRecordRules::deleteForwardNote($this->pdo, $this->zoneDomain, $name, $type, $value);
            }

            // 💡 使用 back() 可自動彈回上一頁並帶入成功訊息
            return redirect()->back()->with('success', "成功刪除紀錄：{$name} ({$type})");

        } catch (Net_DNS2_Exception $e) {
            return redirect()->back()->with('error', "刪除失敗: " . \App\Support\DnsRecordRules::errorText($e));
        }
    }

    /**
     * 測試 DNS 紀錄解析
     */
    public function check(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'type' => 'required|string',
        ]);

        $name = trim($request->input('name'));
        $type = strtoupper($request->input('type'));
        $zoneDomain = $request->input('zoneDomain');

        if (!\App\Support\DnsRecordRules::isRecordType($type) || !\App\Support\DnsRecordRules::isSafeToken($name)
            || ($zoneDomain !== null && $zoneDomain !== '' && !\App\Support\DnsRecordRules::isSafeToken($zoneDomain))) {
            return response()->json(['success' => false, 'title' => '無法測試', 'message' => '名稱或類型的格式不正確。']);
        }

        // 各校端：只有資訊人員可以測試，正解只能測自己學校的 Zone
        if (!str_contains(auth()->user()->kind ?? '', '資訊')
            || (!in_array($type, ['PTR', 'PTR6'], true) && $this->denyUnlessOwnsZone($zoneDomain, 'ipv4'))) {
            return response()->json(['success' => false, 'title' => '無法測試', 'message' => '您無權限查詢此網域。'], 403);
        }

        // 💡 判斷是否為 PTR 反解查詢 (包含 PTR 與前端帶來的 PTR6)
        if ($type === 'PTR' || $type === 'PTR6') {
            $type = 'PTR'; // Net_DNS2 的標準查詢類型名稱皆為 PTR

            // 1. 傳入標準 IPv4 (例: 163.23.200.10)
            if (filter_var($name, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $ipParts = explode('.', $name);
                $fqdn = sprintf('%s.%s.%s.%s.in-addr.arpa.', $ipParts[3], $ipParts[2], $ipParts[1], $ipParts[0]);
            } 
            // 2. 傳入標準 IPv6 (例: 2001:288:5637::1) -> 補滿 32 位元並倒轉為 ip6.arpa
            elseif (filter_var($name, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $bin = inet_pton($name);
                $hex = unpack('H*', $bin)[1];
                $fqdn = implode('.', array_reverse(str_split($hex))) . '.ip6.arpa.';
            } 
            // 3. 傳入的已經是 in-addr.arpa 或 ip6.arpa 完整 FQDN 格式
            else {
                $fqdn = rtrim($name, '.') . '.';
            }
        } else {
            // 正解邏輯：組裝 FQDN
            $this->zoneDomain = $zoneDomain;
            // $name 來自列表的相對名稱，直接接上 Zone (理由同 destroy)
            $fqdn = $name === '@' ? $this->zoneDomain : rtrim($name, '.') . '.' . $this->zoneDomain;
        }

        try {
            $resolver = new Net_DNS2_Resolver([
                'nameservers' => [$this->dnsServer],
                'timeout'     => 3,
            ]);

            $response = $resolver->query($fqdn, $type);

            if (!empty($response->answer)) {
                $answers = [];
                foreach ($response->answer as $rr) {
                    // 💡 PTR 紀錄精準讀取 ptrdname 欄位
                    if ($type === 'PTR') {
                        $val = $rr->ptrdname ?? ($rr->rdata ?? '');
                    } elseif ($type === 'TXT' && !empty($rr->text)) {
                        $val = is_array($rr->text) ? implode('', $rr->text) : $rr->text;
                    } else {
                        $val = $rr->address ?? $rr->cname ?? $rr->nsdname ?? ($rr->rdata ?? '');
                    }

                    if (!empty($val)) {
                        $cleanVal = mb_convert_encoding($val, 'UTF-8', 'UTF-8');
                        $answers[] = in_array($type, ['CNAME', 'NS', 'MX', 'SRV', 'PTR']) ? (rtrim($cleanVal, '.') . '.') : $cleanVal;
                    }
                }

                $message = "DNS 伺服器 ({$this->dnsServer}) 已順利解析到記錄：\n" . implode("\n", $answers);

                return response()->json([
                    'success' => true,
                    'title'   => '解析成功！',
                    'message' => $message,
                ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
            } else {
                return response()->json([
                    'success' => false,
                    'title'   => '查無此記錄',
                    'message' => "DNS 伺服器 ({$this->dnsServer}) 回應：{$fqdn} 沒有 {$type} 記錄 (這個名稱底下還有其他類型的記錄)。\n"
                               . "如果這筆記錄剛被刪除，表示刪除已經生效。",
                ]);
            }

        } catch (Net_DNS2_Exception $e) {
            // DNS 伺服器有回應，只是明確表示「沒有這個名稱」：這不是連線問題，要講清楚
            if ($e->getCode() === \Net_DNS2_Lookups::E_DNS_NXDOMAIN) {
                return response()->json([
                    'success' => false,
                    'title'   => '查無此名稱',
                    'message' => "DNS 伺服器 ({$this->dnsServer}) 回應：{$fqdn} 這個名稱不存在。\n"
                               . "如果這筆記錄剛被刪除，表示刪除已經生效。",
                ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
            }

            return response()->json([
                'success' => false,
                'title'   => '連線失敗或逾時',
                'message' => "無法從 DNS 伺服器取得回應：\n" . \App\Support\DnsRecordRules::errorText($e),
            ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }

    private function convertTtlToSeconds(string $option): int
    {
        $ttls = [
            '1s'  => 1,
            '1h'  => 3600,
            '3h'  => 10800,
            '6h'  => 21600,
            '12h' => 43200,
            '1d'  => 86400,
            '1w'  => 604800,
            '1m'  => 2592000,
        ];

        return $ttls[$option] ?? 86400;
    }    

    public function ptr(Request $request, $networkSubnet = null)
    {
        if (!str_contains(auth()->user()->kind ?? '', '資訊')) {
            return redirect()->route('index');
        }
        // 1. 若網址未帶入 $networkSubnet 參數，自動抓取目前登入學校的第一組 ipv4_ptr 網段
        if (empty($networkSubnet)) {
            $dns_data = $this->getDnsData(); // 呼叫先前讀取 CSV 的私有方法
            $networkSubnet = $dns_data['ipv4_ptr'][0];
        }

        $records = [];
        $error = null;

        // 2. 判斷傳入的 $networkSubnet 是完整 PTR Zone 名稱還是標準 3 碼 IP 網段
        if (str_contains($networkSubnet, 'in-addr.arpa')) {
            // 情況 A：傳入完整 Zone，例如 "64-26.93.23.163.in-addr.arpa"
            $ptrZoneDomain = rtrim($networkSubnet, '.');

            // 從 Zone 名稱逆向推算基本 IP 前三碼 (例如 "64-26.93.23.163.in-addr.arpa" -> "163.23.93")
            $zoneParts = explode('.', $ptrZoneDomain); // ['64-26', '93', '23', '163', 'in-addr', 'arpa']
            $baseSubnet = count($zoneParts) === 5
                ? "{$zoneParts[2]}.{$zoneParts[1]}.{$zoneParts[0]}"   // 完整 /24，例如 "200.23.163.in-addr.arpa"
                : sprintf('%s.%s.%s', $zoneParts[3] ?? '', $zoneParts[2] ?? '', $zoneParts[1] ?? '');
        } else {
            // 情況 B：傳入標準三碼網段，例如 "163.23.200"
            $ipParts = explode('.', $networkSubnet);
            if (count($ipParts) !== 3) {
                return redirect()->back()->with('error', 'PTR 網段格式錯誤，需為三組數字或完整 PTR Zone 名稱');
            }
            $ptrZoneDomain = sprintf('%s.%s.%s.in-addr.arpa', $ipParts[2], $ipParts[1], $ipParts[0]);
            $baseSubnet = $networkSubnet;
        }

        // 只能看自己學校的反解 Zone (正解的 index() 原本就有同樣的檢查)
        if ($denied = $this->denyUnlessOwnsZone($ptrZoneDomain, 'ipv4_ptr')) {
            return $denied;
        }

        // 3. 取得持久化快取中 3 小時內新增的紀錄清單
        $recentAdded = Cache::get('recent_ptr_records', []);

        // 💡 4. 讀取 MySQL 的 ptr 資料表備註資料並建立關聯索引陣列
        $notesMap = [];
        if ($this->pdo) {
            $sql = "SELECT ip, name, note FROM ptr WHERE zone = :zone";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':zone' => $ptrZoneDomain]);

            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                // 標準化 Key：IP 去空白，域名轉小寫並去除末端的點
                $keyIp   = trim($row['ip']);
                $keyName = strtolower(rtrim($row['name'], '.'));

                $mapKey = "{$keyIp}|{$keyName}";
                $notesMap[$mapKey] = $row['note'];
            }
        }

        try {
            $resolver = new Net_DNS2_Resolver([
                'nameservers' => [$this->dnsServer],
                'timeout'     => 5,
            ]);

            // 發送 AXFR 抓取 PTR Zone 內的所有紀錄
            $response = $resolver->query($ptrZoneDomain, 'AXFR');

            foreach ($response->answer as $rr) {
                // 過濾 SOA 與 NS 紀錄，只保留真正的 PTR 紀錄
                if ($rr->type === 'PTR') {
                    $rawName = rtrim($rr->name, '.'); // 例如: 100.64-26.93.23.163.in-addr.arpa 或 2.200.23.163.in-addr.arpa
                    
                    // 抓出 IP 最後一碼主機號 (例如: "100" 或 "2")
                    $lastOctet = str_replace('.' . $ptrZoneDomain, '', $rawName);
                    
                    // 組裝成完整的 IPv4 位址 (例如: "163.23.93.100")
                    $fullIp = "{$baseSubnet}.{$lastOctet}";

                    // 處理 PTR 指向的主機域名 (ptrdname)
                    $ptrdname = $rr->ptrdname ?? ($rr->rdata ?? '');
                    if (!empty($ptrdname)) {
                        // 安全轉碼，避免非 UTF-8 字元引起 JSON/頁面渲染錯誤
                        $ptrdname = mb_convert_encoding($ptrdname, 'UTF-8', 'UTF-8');
                        $ptrdname = rtrim($ptrdname, '.') . '.';
                    }

                    // 判斷是否為 3 小時內新增
                    $createdAt = isset($recentAdded[$fullIp]) ? Carbon::parse($recentAdded[$fullIp]) : null;

                    // 💡 5. 進行 MySQL 備註比對
                    $cleanIp   = trim($fullIp);
                    $cleanName = strtolower(rtrim($ptrdname, '.'));
                    $lookupKey = "{$cleanIp}|{$cleanName}";

                    $note = $notesMap[$lookupKey] ?? null;

                    $records[] = [
                        'ip_last'    => $lastOctet,   // 最後一碼 IP (如 100)
                        'ip_full'    => $fullIp,      // 完整 IP (如 163.23.93.100)
                        'type'       => $rr->type,    // PTR
                        'ttl'        => $rr->ttl,     // TTL 秒數
                        'domain'     => $ptrdname,    // 指向的完整域名 (如 pc1.chc.edu.tw.)
                        'note'       => $note,        // 💡 帶入備註內容
                        'created_at' => $createdAt,
                    ];
                }
            }

            // 依 IP 最後一碼數字由小到大排序 (例如 .1, .2, .100)
            usort($records, function ($a, $b) {
                return (int)$a['ip_last'] <=> (int)$b['ip_last'];
            });

        } catch (Net_DNS2_Exception $e) {
            $error = "無法抓取 PTR 反解記錄 ({$ptrZoneDomain}): " . \App\Support\DnsRecordRules::errorText($e);
        }

        $schools = config('chcschool.schools', []);

        return view('dns.ptr', [
            'dnsServer'     => $this->dnsServer,
            'networkSubnet' => $networkSubnet,
            'ptrZoneDomain' => $ptrZoneDomain,
            'records'       => $records,
            'error'         => $error,
            'schools'       => $schools,
            'dns_data'      => $this->getDnsData(), // 傳入 view 供上方按鈕列繪製切換選單
        ]);
    }

    public function ptr_store(Request $request)
    {
        $request->validate([
            'network_subnet' => 'required|string',
            'ip_last'        => 'required|integer|between:1,254',
            'ttl_option'     => 'required|string',
            'domain'         => 'required|string',
            'note'           => 'nullable|string|max:255', // 可為空值，最多 255 字元
        ]);

        $networkSubnet = trim($request->input('network_subnet'));
        $ipLast        = (int)$request->input('ip_last');
        $ttlOption     = $request->input('ttl_option');
        $domain        = trim($request->input('domain'));
        $note          = $request->input('note'); // 取得備註內容 (未填則為 null)

        $ttlSeconds = $this->convertTtlToSeconds($ttlOption);

        // 1. 判斷傳入的是 PTR Zone 名稱還是標準 3 碼 IP 網段
        if (str_contains($networkSubnet, 'in-addr.arpa')) {
            // 情況 A：例如 "64-26.93.23.163.in-addr.arpa"
            $ptrZoneDomain = rtrim($networkSubnet, '.');

            // PTR 左側 FQDN (例: "100.64-26.93.23.163.in-addr.arpa.")
            $ptrFqdn = "{$ipLast}.{$ptrZoneDomain}.";

            // 計算完整 IP (供頁面高亮辨識)
            $zoneParts = explode('.', $ptrZoneDomain);
            $baseSubnet = count($zoneParts) === 5
                ? "{$zoneParts[2]}.{$zoneParts[1]}.{$zoneParts[0]}"   // 完整 /24，例如 "200.23.163.in-addr.arpa"
                : sprintf('%s.%s.%s', $zoneParts[3] ?? '', $zoneParts[2] ?? '', $zoneParts[1] ?? '');
            $fullIp = "{$baseSubnet}.{$ipLast}";
        } else {
            // 情況 B：例如 "163.23.200"
            $ipParts = explode('.', $networkSubnet);
            if (count($ipParts) !== 3) {
                return redirect()->back()->with('error', 'PTR 網段格式錯誤');
            }
            $ptrZoneDomain = sprintf('%s.%s.%s.in-addr.arpa', $ipParts[2], $ipParts[1], $ipParts[0]);

            // PTR 左側 FQDN (例: "10.200.23.163.in-addr.arpa.")
            $ptrFqdn = "{$ipLast}.{$ptrZoneDomain}.";
            $fullIp = "{$networkSubnet}.{$ipLast}";
        }

        if ($denied = $this->denyUnlessOwnsZone($ptrZoneDomain, 'ipv4_ptr')) {
            return $denied;
        }

        // 最後一碼必須落在這個 Zone 的網段內 (切割網段例如 64-26 只有 64~127)
        list($ipMin, $ipMax) = \App\Support\DnsRecordRules::ptrLastOctetRange($ptrZoneDomain);
        if ($ipLast < $ipMin || $ipLast > $ipMax) {
            return redirect()->back()->withInput()->with('error', "新增失敗：這個網段的最後一碼只能填 {$ipMin}–{$ipMax}");
        }

        // 2. 指向域名處理 (末端補點)；不是完整域名就不送到 DNS 伺服器
        $targetDomain = \App\Support\DnsRecordRules::ptrTarget($domain);
        if ($targetDomain === null) {
            return redirect()->back()->withInput()->with('error', '新增失敗：指向域名必須是完整域名，例如 pc1.chc.edu.tw.');
        }

        // 3. 組裝 PTR RR 字串 (例: "10.200.23.163.in-addr.arpa. 86400 IN PTR pc1.chc.edu.tw.")
        $rrString = "{$ptrFqdn} {$ttlSeconds} IN PTR {$targetDomain}";

        try {
            // 💡 1. 類別名稱加上全域反斜線 \
            $updater = new \Net_DNS2_Updater($ptrZoneDomain, [
                'nameservers' => [$this->dnsServer],
                'timeout'     => 5,
            ]);

            $rr = \Net_DNS2_RR::fromString($rrString);
            $updater->add($rr);
            $updater->update();
            \App\Support\DnsAuditLog::record('add', $ptrZoneDomain, $rr, $fullIp ?? null, $request->input('note'));

            // 💡 2. 讀取 PTR 快取並進行超過 3 小時 (10800 秒) 的舊資料清理
            $recentAdded = Cache::get('recent_ptr_records', []);
            $now = now();

            foreach ($recentAdded as $key => $timeStr) {
                if ($now->diffInSeconds(\Carbon\Carbon::parse($timeStr)) > 10800) {
                    unset($recentAdded[$key]);
                }
            }

            // 寫入本次新增的 PTR 紀錄 (鍵名為完整 IP)
            $recentAdded[$fullIp] = $now->toDateTimeString();
            Cache::put('recent_ptr_records', $recentAdded, 10800);

            // 寫入 MySQL 資料庫
            if (!empty($note) && $this->pdo) {
                $sql = "INSERT INTO ptr (ip, name, zone, note) VALUES (:ip, :name, :zone, :note)";
                
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([
                    ':ip'   => $fullIp,          // 例如: "163.23.200.10"
                    ':name' => $targetDomain,    // 例如: "pc1.chc.edu.tw."
                    ':zone' => $ptrZoneDomain,  // 例如: "200.23.163.in-addr.arpa"
                    ':note' => $note,
                ]);
            }

            return redirect()->route('dns.ptr', ['networkSubnet' => $networkSubnet])
                            ->with('success', "成功新增 PTR 反解紀錄：{$fullIp} -> {$targetDomain}");

        } catch (\Net_DNS2_Exception $e) {
            // 💡 3. Exception 加上反斜線，並解析標準錯誤碼
            $rcodeName = \Net_DNS2_Lookups::$rcode_name[$e->getCode()] ?? '';
            $extraMsg = $rcodeName ? " (錯誤碼: {$rcodeName})" : '';

            return redirect()->route('dns.ptr', ['networkSubnet' => $networkSubnet])
                            ->withInput()->with('error', "新增 PTR 失敗: " . \App\Support\DnsRecordRules::errorText($e) . $extraMsg);
        }
    }

    public function ptr_destroy(Request $request)
    {        
        $request->validate([
            'network_subnet' => 'required|string',
            'ip_last'        => 'required|integer|between:1,254',
            'domain'         => 'nullable|string',
        ]);

        $networkSubnet = trim($request->input('network_subnet'));
        $ipLast        = (int)$request->input('ip_last');
        $domain        = trim($request->input('domain'));

        if ($domain !== '' && !\App\Support\DnsRecordRules::isSafeToken($domain)) {
            return redirect()->back()->with('error', '刪除失敗：指向域名的格式不正確。');
        }

        // 1. 判斷傳入的是 PTR Zone 名稱還是標準 3 碼 IP 網段
        if (str_contains($networkSubnet, 'in-addr.arpa')) {
            // 情況 A：例如 "64-26.93.23.163.in-addr.arpa"
            $ptrZoneDomain = rtrim($networkSubnet, '.');

            // PTR 左側 FQDN (例: "100.64-26.93.23.163.in-addr.arpa.")
            $ptrFqdn = "{$ipLast}.{$ptrZoneDomain}.";

            // 計算完整 IP (供訊息顯示與資料庫比對)
            $zoneParts = explode('.', $ptrZoneDomain);
            $baseSubnet = count($zoneParts) === 5
                ? "{$zoneParts[2]}.{$zoneParts[1]}.{$zoneParts[0]}"   // 完整 /24，例如 "200.23.163.in-addr.arpa"
                : sprintf('%s.%s.%s', $zoneParts[3] ?? '', $zoneParts[2] ?? '', $zoneParts[1] ?? '');
            $fullIp = "{$baseSubnet}.{$ipLast}";
        } else {
            // 情況 B：例如 "163.23.200"
            $ipParts = explode('.', $networkSubnet);
            if (count($ipParts) !== 3) {
                return redirect()->back()->with('error', 'PTR 網段格式錯誤');
            }
            $ptrZoneDomain = sprintf('%s.%s.%s.in-addr.arpa', $ipParts[2], $ipParts[1], $ipParts[0]);

            // PTR 左側 FQDN (例: "10.200.23.163.in-addr.arpa.")
            $ptrFqdn = "{$ipLast}.{$ptrZoneDomain}.";
            $fullIp = "{$networkSubnet}.{$ipLast}";
        }

        if ($denied = $this->denyUnlessOwnsZone($ptrZoneDomain, 'ipv4_ptr')) {
            return $denied;
        }

        try {
            $updater = new Net_DNS2_Updater($ptrZoneDomain, [
                'nameservers' => [$this->dnsServer],
                'timeout'     => 5,
            ]);

            // 組裝用來刪除的 RR 字串
            $rrString = "{$ptrFqdn} 86400 IN PTR";
            if (!empty($domain)) {
                $targetDomain = rtrim($domain, '.') . '.';
                $rrString .= " {$targetDomain}";
            }

            $rr = Net_DNS2_RR::fromString($rrString);
            $updater->delete($rr);
            $updater->update();
            \App\Support\DnsAuditLog::record('delete', $ptrZoneDomain, $rr, $fullIp ?? null);

            // 刪除成功後，同步清除可能存在的 3 小時高亮 Cache
            $recentAdded = Cache::get('recent_ptr_records', []);
            if (isset($recentAdded[$fullIp])) {
                unset($recentAdded[$fullIp]);
                Cache::put('recent_ptr_records', $recentAdded, 10800);
            }

            // 💡 2. 同步刪除 MySQL ptr 資料表中的備註紀錄
            if ($this->pdo) {
                // 只清被刪的那一筆的備註：同一個 IP 的其他反解各有備註，不能一起刪
                \App\Support\DnsRecordRules::deletePtrNote($this->pdo, 'ptr', $ptrZoneDomain, $fullIp, $domain);
            }

            return redirect()->back()->with('success', "成功刪除 PTR 反解紀錄：{$fullIp}");

        } catch (Net_DNS2_Exception $e) {
            return redirect()->back()->with('error', "刪除 PTR 失敗: " . \App\Support\DnsRecordRules::errorText($e));
        }
    } 

    // ==================== IPv6 PTR 列表頁面 ====================
    public function ptr6(Request $request, $networkSubnet = null)
    {
        if (!str_contains(auth()->user()->kind ?? '', '資訊')) {
            return redirect()->route('index');
        }
        if (empty($networkSubnet)) {
            $dnsData = $this->getDnsData();
            $networkSubnet = $dnsData['ipv6_ptr'][0] ?? null;
        }

        $records = [];
        $error = null;
        
        // 💡 修正 1： Zone 域名統一強制轉為「小寫」
        $ptrZoneDomain = $networkSubnet ? strtolower(rtrim($networkSubnet, '.')) : '';

        // 只能看自己學校的反解 Zone；學校沒有 IPv6 反解 Zone 時維持原本的空白頁
        if ($ptrZoneDomain !== '' && ($denied = $this->denyUnlessOwnsZone($ptrZoneDomain, 'ipv6_ptr'))) {
            return $denied;
        }

        if (!empty($ptrZoneDomain)) {
            $recentAdded = Cache::get('recent_ptr6_records', []);

            // 💡 2. 讀取 MySQL ptr6 資料表備註資料 (使用 LOWER(zone) 確保大小寫無縫匹配)
            $notesMap = [];
            if ($this->pdo) {
                $sql = "SELECT ip, name, note FROM ptr6 WHERE LOWER(zone) = :zone";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([':zone' => $ptrZoneDomain]);

                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    // 標準化 Key：IP (raw_fqdn) 與域名皆轉小寫並去除尾端的點
                    $keyIp   = strtolower(rtrim($row['ip'], '.'));
                    $keyName = strtolower(rtrim($row['name'], '.'));

                    $mapKey = "{$keyIp}|{$keyName}";
                    $notesMap[$mapKey] = $row['note'];
                }
            }

            try {
                $resolver = new Net_DNS2_Resolver([
                    'nameservers' => [$this->dnsServer],
                    'timeout'     => 5,
                ]);

                $response = $resolver->query($ptrZoneDomain, 'AXFR');

                foreach ($response->answer as $rr) {
                    if ($rr->type === 'PTR') {
                        // 💡 修正 3：從 Bind9 抓出的紀錄名稱轉為小寫
                        $rawName = strtolower(rtrim($rr->name, '.')); // 例如: 1.0.0.0...ip6.arpa
                        $hostPart = str_replace('.' . $ptrZoneDomain, '', $rawName);

                        $ptrdname = $rr->ptrdname ?? ($rr->rdata ?? '');
                        if (!empty($ptrdname)) {
                            $ptrdname = mb_convert_encoding($ptrdname, 'UTF-8', 'UTF-8');
                            $ptrdname = rtrim($ptrdname, '.') . '.';
                        }

                        $createdAt = isset($recentAdded[$rawName]) ? Carbon::parse($recentAdded[$rawName]) : null;

                        // 💡 4. 進行 MySQL 備註比對 (雙方 Key 均為小寫)
                        $cleanIp   = strtolower(rtrim($rawName, '.'));
                        $cleanName = strtolower(rtrim($ptrdname, '.'));
                        $lookupKey = "{$cleanIp}|{$cleanName}";

                        $note = $notesMap[$lookupKey] ?? null;

                        $records[] = [
                            'host_part'  => $hostPart,
                            'raw_fqdn'   => $rawName,
                            'type'       => 'PTR',
                            'ttl'        => $rr->ttl,
                            'domain'     => $ptrdname,
                            'note'       => $note, // 帶入備註內容
                            'created_at' => $createdAt,
                        ];
                    }
                }
            } catch (Net_DNS2_Exception $e) {
                $error = "無法抓取 IPv6 PTR 反解記錄 ({$ptrZoneDomain}): " . \App\Support\DnsRecordRules::errorText($e);
            }
        }

        return view('dns.ptr6', [
            'dnsServer'     => $this->dnsServer,
            'networkSubnet' => $networkSubnet,
            'ptrZoneDomain' => $ptrZoneDomain,
            'records'       => $records,
            'error'         => $error,
            'schools'       => config('chcschool.schools', []),
            'dns_data'      => $this->getDnsData(),
        ]);
    }

    // ==================== IPv6 PTR 新增邏輯 ====================
    public function ptr6_store(Request $request)
    {
        $request->validate([
            'network_subnet' => 'required|string',
            'host_part'      => 'required|string',
            'ttl_option'     => 'required|string',
            'domain'         => 'required|string',
            'note'           => 'nullable|string|max:255',
        ]);

        $networkSubnet = trim($request->input('network_subnet'));
        $hostPart      = trim($request->input('host_part'));
        $ttlOption     = $request->input('ttl_option');
        $domain        = trim($request->input('domain'));
        $note          = $request->input('note');

        // 💡 修正 1： Zone 統一轉小寫，確保與比對、DNS 更新、MySQL 的格式一致
        $ptrZoneDomain = strtolower(rtrim($networkSubnet, '.'));
        if ($denied = $this->denyUnlessOwnsZone($ptrZoneDomain, 'ipv6_ptr')) {
            return $denied;
        }
        $ttlSeconds    = $this->convertTtlToSeconds($ttlOption);
        $targetDomain  = \App\Support\DnsRecordRules::ptrTarget($domain);
        if ($targetDomain === null) {
            return redirect()->back()->withInput()->with('error', '新增失敗：指向域名必須是完整域名，例如 host.example.com.');
        }

        // 處理 host_part
        if (filter_var($hostPart, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            // 💡 修正 2：產生的 PTR FQDN 統一轉小寫
            $ptrFqdn = strtolower($this->ipv6ToPtrFqdn($hostPart));
            $cleanPtrFqdn = rtrim($ptrFqdn, '.');
            
            // 兩邊都是小寫，str_ends_with 就能精準比對 (解決 A 與 a 不相符的問題)
            if (!str_ends_with($cleanPtrFqdn, $ptrZoneDomain)) {
                return redirect()->back()->withInput()->with('error', "新增失敗：輸入的 IPv6 位址與目前的 Zone 網段 ({$ptrZoneDomain}) 不符！");
            }
        } else {
            $cleanHost = strtolower(rtrim($hostPart, '.'));
            if (!\App\Support\DnsRecordRules::isNibbleHost($cleanHost)) {
                return redirect()->back()->withInput()->with('error', '新增失敗：請輸入 IPv6 位址，或以點分隔的 16 進位數字 (例如 1.0.0.0)。');
            }
            $ptrFqdn   = "{$cleanHost}.{$ptrZoneDomain}.";
        }

        $rrString = "{$ptrFqdn} {$ttlSeconds} IN PTR {$targetDomain}";

        try {
            $updater = new \Net_DNS2_Updater($ptrZoneDomain, [
                'nameservers' => [$this->dnsServer],
                'timeout'     => 5,
            ]);

            $rr = \Net_DNS2_RR::fromString($rrString);
            $updater->add($rr);
            $updater->update();
            \App\Support\DnsAuditLog::record('add', $ptrZoneDomain, $rr, null, $request->input('note'));

            // 快取的讀取、過濾舊資料與更新寫回 (統一為小寫名稱)
            $rawName = strtolower(rtrim($ptrFqdn, '.'));
            $recentAdded = Cache::get('recent_ptr6_records', []);
            $now = now();

            // 清理超過 3 小時 (10800 秒) 的舊紀錄
            foreach ($recentAdded as $key => $timeStr) {
                if ($now->diffInSeconds(\Carbon\Carbon::parse($timeStr)) > 10800) {
                    unset($recentAdded[$key]);
                }
            }

            // 寫入本次新增的紀錄並重新存入 Cache
            $recentAdded[$rawName] = $now->toDateTimeString();
            Cache::put('recent_ptr6_records', $recentAdded, 10800);
            
            // 寫入 MySQL 資料庫
            if (!empty($note) && $this->pdo) { // 💡 有填備註且 PDO 連線存在才會寫入
                $sql = "INSERT INTO ptr6 (ip, name, zone, note) VALUES (:ip, :name, :zone, :note)";
                
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([
                    ':ip'   => $rawName,       // 完整反解名稱 (小寫)
                    ':name' => $targetDomain,  // 目標域名
                    ':zone' => $ptrZoneDomain, // Zone 網段 (小寫)
                    ':note' => $note,
                ]);
            }           

            return redirect()->route('dns.ptr6', ['networkSubnet' => $networkSubnet])
                            ->with('success', "成功新增 IPv6 PTR 紀錄：{$targetDomain}");

        } catch (\Net_DNS2_Exception $e) {
            $rcodeName = \Net_DNS2_Lookups::$rcode_name[$e->getCode()] ?? '';
            $extraMsg = $rcodeName ? " (錯誤碼: {$rcodeName})" : '';

            return redirect()->route('dns.ptr6', ['networkSubnet' => $networkSubnet])
                            ->withInput()->with('error', "新增失敗: " . \App\Support\DnsRecordRules::errorText($e) . $extraMsg);
        }        
    }

    // ==================== IPv6 PTR 刪除邏輯 ====================
    public function ptr6_destroy(Request $request)
    {
        $request->validate([
            'network_subnet' => 'required|string',
            'raw_fqdn'       => 'required|string',
            'domain'         => 'nullable|string',
        ]);

        $networkSubnet = trim($request->input('network_subnet'));
        $rawFqdn       = trim($request->input('raw_fqdn'));
        $domain        = trim($request->input('domain'));

        if (!\App\Support\DnsRecordRules::isSafeToken($rawFqdn) || ($domain !== '' && !\App\Support\DnsRecordRules::isSafeToken($domain))) {
            return redirect()->back()->with('error', '刪除失敗：名稱或指向域名的格式不正確。');
        }

        $ptrZoneDomain = strtolower(rtrim($networkSubnet, '.'));
        if ($denied = $this->denyUnlessOwnsZone($ptrZoneDomain, 'ipv6_ptr')) {
            return $denied;
        }
        $cleanRawFqdn  = strtolower(rtrim($rawFqdn, '.'));
        $ptrFqdn       = $cleanRawFqdn . '.';

        try {
            $updater = new Net_DNS2_Updater($ptrZoneDomain, [
                'nameservers' => [$this->dnsServer],
                'timeout'     => 5,
            ]);

            $rrString = "{$ptrFqdn} 86400 IN PTR";
            if (!empty($domain)) {
                $rrString .= " " . rtrim($domain, '.') . '.';
            }

            $rr = Net_DNS2_RR::fromString($rrString);
            $updater->delete($rr);
            $updater->update();
            \App\Support\DnsAuditLog::record('delete', $ptrZoneDomain, $rr);

            $recentAdded = Cache::get('recent_ptr6_records', []);
            if (isset($recentAdded[$cleanRawFqdn])) {
                unset($recentAdded[$cleanRawFqdn]);
                Cache::put('recent_ptr6_records', $recentAdded, 10800);
            }

            // 💡 同步刪除 MySQL ptr6 資料表中的備註紀錄 (統一轉小寫比對)
            if ($this->pdo) {
                // 只清被刪的那一筆的備註：同一個位址的其他反解各有備註，不能一起刪
                \App\Support\DnsRecordRules::deletePtrNote($this->pdo, 'ptr6', $ptrZoneDomain, $cleanRawFqdn, $domain);
            }

            return redirect()->back()->with('success', "成功刪除 IPv6 PTR 反解紀錄！");

        } catch (Net_DNS2_Exception $e) {
            return redirect()->back()->with('error', "刪除失敗: " . \App\Support\DnsRecordRules::errorText($e));
        }
    }

    // ==================== IPv6 轉全展開 PTR FQDN Helper ====================
    private function ipv6ToPtrFqdn($ipv6)
    {
        $bin = inet_pton($ipv6);
        if ($bin === false) return $ipv6;

        $hex = unpack('H*', $bin)[1];
        return implode('.', array_reverse(str_split($hex))) . '.ip6.arpa.';
    }    

    /**
     * 寫入動作的權限檢查：必須是「資訊」職務，且 Zone 屬於登入者自己的學校。
     * Zone 名稱來自表單欄位，使用者可以竄改，所以每個新增 / 刪除動作都要呼叫。
     *
     * @param  string|null $zone 要操作的 Zone 名稱
     * @param  string      $type dns_data.csv 的類型：ipv4、ipv4_ptr、ipv6_ptr
     * @return \Illuminate\Http\RedirectResponse|null 無權限時回傳導向，否則 null
     */
    private function denyUnlessOwnsZone($zone, $type)
    {
        if (!str_contains(auth()->user()->kind ?? '', '資訊')) {
            return redirect()->route('index');
        }

        $zone = strtolower(rtrim(trim((string) $zone), '.'));
        $owned = array_map(function ($z) {
            return strtolower(rtrim(trim($z), '.'));
        }, $this->getDnsData()[$type] ?? []);

        if ($zone === '' || !in_array($zone, $owned, true)) {
            return redirect()->route('index')->with('error', '您無權限管理此網域的 DNS 記錄！');
        }

        return null;
    }

    private function getDnsData()
    {
        $userCode = auth()->user()->code ?? null;
        //原斗
        if ($userCode == "074537") $userCode = "074745";

        $result = [
            'code'     => $userCode,
            'name'     => '',
            'ipv4'     => [],
            'ipv4_ptr' => [],
            'ipv6_ptr' => [],
        ];

        $csvPath = 'privacy/dns_data.csv';

        if ($userCode && Storage::exists($csvPath)) {
            $stream = Storage::readStream($csvPath);

            while (($data = fgetcsv($stream)) !== false) {
                if (count($data) >= 4) {
                    $code  = trim($data[0]);
                    $name  = trim($data[1]);
                    $type  = trim($data[2]);
                    $value = trim($data[3]);

                    if ($code === $userCode) {
                        $result['name'] = $name;

                        if (array_key_exists($type, $result)) {
                            $result[$type][] = $value;
                        }
                    }
                }
            }
            fclose($stream);
        }

        return $result;
    }    
}