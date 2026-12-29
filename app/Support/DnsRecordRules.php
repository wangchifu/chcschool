<?php

namespace App\Support;

use Net_DNS2_Resolver;

/**
 * 新增 DNS 記錄前的格式檢查。
 *
 * 記錄最後會被組成 "名稱 TTL IN 類型 值" 的字串交給 Net_DNS2 解析，
 * 所以名稱與值一律用「只允許已知合法格式」的方式檢查，而不是列舉要擋的字元。
 * 除了補上結尾的點與 TXT 的引號之外，不更動使用者輸入的內容 (大小寫照舊)。
 */
class DnsRecordRules
{
    /** 一段主機名稱：英數字、連字號、底線 (底線用於 _dmarc、_domainkey、SRV)，不可用連字號開頭或結尾 */
    const LABEL = '/^[a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9_])?$/i';

    /**
     * 檢查並正規化一筆要新增的記錄。
     *
     * @param  string $type  記錄類型 (A、AAAA、CNAME、TXT、MX、SRV、CAA、NS)
     * @param  string $name  使用者輸入的主機名稱 (可為 @、相對名稱，或含 Zone 的完整名稱)
     * @param  string $value 使用者輸入的記錄值
     * @param  string $zone  Zone 名稱
     * @return array  ['error' => string|null, 'name' => 相對名稱或 '@',
     *                'value' => 組 RR 字串用的值, 'store' => 寫入備註資料表用的值 (與列表顯示一致),
     *                'text' => TXT 的字串陣列 (其他類型為 null)。TXT 請用 buildRecord() 建立 RR，
     *                不要把 value 交給 Net_DNS2 解析：它遇到引號內的空白、反斜線會遺失內容]
     */
    public static function check($type, $name, $value, $zone)
    {
        $type  = strtoupper(trim((string) $type));
        $zone  = rtrim(trim((string) $zone), '.');
        $name  = trim((string) $name);
        $value = trim((string) $value);
        $store = null;
        $text  = null;

        // 控制字元 (含換行、Tab) 在任何欄位都不合法
        if (preg_match('/[\x00-\x1F\x7F]/', $name . $value)) {
            return self::fail('名稱與記錄值不可包含換行或控制字元。');
        }

        // --- 名稱 ---
        $name = rtrim($name, '.');
        if ($name === '' || $name === '@' || strcasecmp($name, $zone) === 0) {
            $name = '@';
        } else {
            // 使用者填了含 Zone 的完整名稱時，去掉結尾的 Zone
            $suffix = '.' . $zone;
            if (strlen($name) > strlen($suffix) && strcasecmp(substr($name, -strlen($suffix)), $suffix) === 0) {
                $name = substr($name, 0, -strlen($suffix));
            }
            if ($error = self::relativeNameError($name, $zone)) {
                return self::fail($error);
            }
        }

        // --- 記錄值 ---
        switch ($type) {
            case 'A':
                if (!filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    return self::fail('A 記錄的值必須是 IPv4 位址，例如 163.23.200.10。');
                }
                break;

            case 'AAAA':
                if (!filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                    return self::fail('AAAA 記錄的值必須是 IPv6 位址，例如 2001:288:5400::1。');
                }
                // 列表顯示的是 DNS 回傳的展開寫法 (2001:288:5400:0:0:0:0:1)，備註要用同一種寫法存，
                // 否則縮寫的 "::" 對不上，備註不會顯示，刪除時也清不掉
                $store = implode(':', array_map('dechex', unpack('n8', inet_pton($value))));
                break;

            case 'CNAME':
                if ($name === '@') {
                    return self::fail('根網域 (@) 不能設定 CNAME。');
                }
                $target = self::fqdn($value);
                if ($target === null) {
                    return self::fail('CNAME 的值必須是完整域名，例如 ghs.google.com.（不能只填主機名稱）。');
                }
                $value = $target;
                break;

            case 'NS':
                $target = self::fqdn($value);
                if ($target === null) {
                    return self::fail('NS 的值必須是完整域名，例如 dns.example.com.。');
                }
                $value = $target;
                break;

            case 'MX':
                if (!preg_match('/^(?:(\d{1,5})\s+)?(\S+)$/', $value, $m)) {
                    return self::fail('MX 的值格式為「優先權 郵件主機」，例如 10 mail.example.com.。');
                }
                $preference = $m[1] === '' ? 20 : (int) $m[1]; // 沒填優先權時沿用原本的預設值 20
                // 目標 "." (null MX) 不放行：Net_DNS2 編不出正確的封包，DNS 伺服器會回報無法解讀
                $target = self::fqdn($m[2]);
                if ($preference > 65535 || $target === null) {
                    return self::fail('MX 的優先權需為 0–65535，郵件主機必須是完整域名，例如 10 mail.example.com.。');
                }
                $value = $preference . ' ' . $target;
                break;

            case 'SRV':
                if (!preg_match('/^(\d{1,5})\s+(\d{1,5})\s+(\d{1,5})\s+(\S+)$/', $value, $m)) {
                    return self::fail('SRV 的值格式為「優先權 權重 連接埠 目標主機」，例如 0 5 5060 sip.example.com.。');
                }
                $target = self::fqdn($m[4]); // 目標 "." 同樣編不出正確的封包，不放行
                if ($m[1] > 65535 || $m[2] > 65535 || $m[3] > 65535 || $target === null) {
                    return self::fail('SRV 的三個數字需為 0–65535，目標主機必須是完整域名。');
                }
                $value = (int) $m[1] . ' ' . (int) $m[2] . ' ' . (int) $m[3] . ' ' . $target;
                break;

            case 'CAA':
                if (!preg_match('/^(\d{1,3})\s+([a-z0-9]+)\s+"?([^"]+)"?$/i', $value, $m) || $m[1] > 255) {
                    return self::fail('CAA 的值格式為「旗標 標籤 "值"」，例如 0 issue "letsencrypt.org"。');
                }
                $value = (int) $m[1] . ' ' . $m[2] . ' "' . $m[3] . '"';
                break;

            case 'TXT':
                if (strlen($value) > 4096) {
                    return self::fail('TXT 記錄的值過長 (上限 4096 字元)。');
                }
                if (strpos($value, '"') === false) {
                    // 沒加引號：整段 (含空白) 視為同一個字串
                    $strings = [$value];
                } elseif (preg_match('/^(?:"(?:[^"\\\\]|\\\\.)*"\s*)+$/', $value)) {
                    // 有加引號：每一對引號是一個字串，引號內可用 \" 表示引號本身
                    preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $value, $m);
                    $strings = array_map(function ($string) {
                        return preg_replace('/\\\\(.)/', '$1', $string);
                    }, $m[1]);
                } else {
                    return self::fail('TXT 記錄的雙引號必須成對，且引號外不可有其他文字。');
                }

                // 單一字串上限 255 bytes，過長 (例如 2048 位元 DKIM) 自動切段
                $text = [];
                foreach ($strings as $string) {
                    foreach ($string === '' ? [''] : str_split($string, 255) as $chunk) {
                        $text[] = $chunk;
                    }
                }
                $store = implode(' ', $text); // 與記錄列表顯示的寫法一致，備註才對得上
                $value = $store;
                break;

            default:
                return self::fail('不支援的記錄類型。');
        }

        return ['error' => null, 'name' => $name, 'value' => $value, 'store' => $store === null ? $value : $store, 'text' => $text];
    }

    /**
     * CNAME 不能和同名的其他記錄並存 (BIND 遇到這種更新會直接忽略，但仍回報成功)。
     * 有衝突就回傳錯誤訊息。
     *
     * 用 Zone 轉送取得現有記錄來比對「名稱完全相同」的記錄；不用一般查詢，
     * 因為 Zone 裡若有萬用字元 (例如 *.openid)，一般查詢會替不存在的名稱合成答案而誤判。
     * 取不到 Zone 內容時不擋，交由 DNS 伺服器自行判斷。
     *
     * @param  string $dnsServer DNS 伺服器
     * @param  string $zone      Zone 名稱
     * @param  string $fqdn      要新增的完整名稱
     * @param  string $type      要新增的記錄類型
     * @return string|null
     */
    public static function cnameConflict($dnsServer, $zone, $fqdn, $type)
    {
        $type = strtoupper($type);
        $fqdn = strtolower(rtrim($fqdn, '.'));

        try {
            $resolver = new Net_DNS2_Resolver(['nameservers' => [$dnsServer], 'timeout' => 5]);
            $response = $resolver->query(rtrim($zone, '.'), 'AXFR');
        } catch (\Exception $e) {
            return null;
        }

        $existing = [];
        foreach ($response->answer as $rr) {
            if (strtolower(rtrim($rr->name, '.')) === $fqdn && !in_array($rr->type, ['SOA', 'RRSIG', 'NSEC', 'NSEC3'], true)) {
                $existing[$rr->type] = true;
            }
        }
        $existing = array_keys($existing);

        if ($type === 'CNAME') {
            // 同名只有 CNAME 時放行：DNS 伺服器會用新的指向取代舊的，等於修改 CNAME
            $others = array_values(array_diff($existing, ['CNAME']));
            if ($others) {
                return "{$fqdn} 已經有 " . implode('、', $others) . ' 記錄，不能再新增 CNAME（請先刪除原有記錄）。';
            }
        } elseif (in_array('CNAME', $existing, true)) {
            return "{$fqdn} 已經是 CNAME，不能再新增 {$type} 記錄（請先刪除該 CNAME）。";
        }

        return null;
    }

    /**
     * 建立要送給 DNS 伺服器的 RR 物件。
     *
     * TXT 不把內容交給 Net_DNS2 的字串解析，而是先用佔位字串建立，再直接指定字串陣列，
     * 內容才不會因為引號內的空白、反斜線而遺失。CAA 同樣直接指定欄位以保留大小寫。
     *
     * @param  string     $fqdn 完整名稱 (結尾有無點皆可)
     * @param  int        $ttl  TTL 秒數
     * @param  string     $type 記錄類型
     * @param  string     $value 記錄值 (TXT 以外的類型使用)
     * @param  array|null $text  TXT 的字串陣列
     * @return \Net_DNS2_RR
     */
    public static function buildRecord($fqdn, $ttl, $type, $value, $text = null)
    {
        $fqdn = rtrim($fqdn, '.') . '.';

        if (strtoupper($type) === 'TXT' && is_array($text)) {
            $rr = \Net_DNS2_RR::fromString("{$fqdn} {$ttl} IN TXT \"x\"");
            $rr->text = array_values($text);

            return $rr;
        }

        // CAA：Net_DNS2 解析字串時會把值轉成小寫；值含大寫的既有記錄就會對不上而刪不掉
        // (DNS 對「刪除不存在的記錄」不報錯，畫面會顯示成功)。這裡直接指定欄位，保留原本的大小寫。
        if (strtoupper($type) === 'CAA' && preg_match('/^(\d{1,3})\s+(\S+)\s+"?(.*?)"?$/', trim((string) $value), $m)) {
            $rr = \Net_DNS2_RR::fromString("{$fqdn} {$ttl} IN CAA {$m[1]} {$m[2]} \"x\"");
            $rr->flags = (int) $m[1];
            $rr->tag   = $m[2];
            $rr->value = $m[3];

            return $rr;
        }

        return \Net_DNS2_RR::fromString("{$fqdn} {$ttl} IN {$type} {$value}");
    }

    /**
     * 列表上顯示的記錄值。新增時存備註、刪除時比對記錄，都以這個寫法為準。
     */
    public static function displayValue($rr)
    {
        switch ($rr->type) {
            case 'A':
            case 'AAAA':
                return $rr->address ?? '';

            case 'NS':
                $value = $rr->nsdname ?? ($rr->ns ?? '');
                return empty($value) ? $value : rtrim($value, '.') . '.';

            case 'CNAME':
                $value = $rr->cname ?? '';
                return empty($value) ? $value : rtrim($value, '.') . '.';

            case 'MX':
                $preference = $rr->preference ?? '';
                $exchange   = $rr->exchange ?? '';
                if (!empty($exchange)) {
                    $exchange = rtrim($exchange, '.') . '.';
                }
                return trim("{$preference} {$exchange}");

            case 'TXT':
                return (isset($rr->text) && is_array($rr->text)) ? implode(' ', $rr->text) : ($rr->rdata ?? '');

            case 'SRV':
                // 不特別處理的話會顯示成二進位 rdata，畫面是亂碼，也無法用它刪除
                return "{$rr->priority} {$rr->weight} {$rr->port} " . rtrim($rr->target, '.') . '.';

            case 'CAA':
                return "{$rr->flags} {$rr->tag} \"" . trim($rr->value, '"') . '"';

            default:
                return $rr->rdata ?? ($rr->address ?? '');
        }
    }

    /**
     * 刪除前，從 DNS 上找出列表那一筆記錄的「原始內容」。
     *
     * 列表上的值是給人看的寫法 (TXT 的字串邊界、CAA 的大小寫等細節已經遺失)，
     * 拿它重組 RR 可能和 DNS 上的內容對不上；而 DNS 對「刪除不存在的記錄」不會報錯，
     * 畫面就會顯示成功卻沒刪掉。所以改成取回 DNS 上的原始記錄，用它來刪，並在找不到時明確回報。
     *
     * @param  string $dnsServer    DNS 伺服器
     * @param  string $zone         Zone 名稱
     * @param  string $fqdn         完整名稱
     * @param  string $type         記錄類型
     * @param  string $displayValue 列表上顯示的記錄值
     * @return \Net_DNS2_RR|null|false 找到的記錄；null = Zone 裡沒有相符的記錄；false = 取不到 Zone 內容
     */
    public static function findRecord($dnsServer, $zone, $fqdn, $type, $displayValue)
    {
        try {
            $resolver = new Net_DNS2_Resolver(['nameservers' => [$dnsServer], 'timeout' => 5]);
            $response = $resolver->query(rtrim($zone, '.'), 'AXFR');
        } catch (\Exception $e) {
            return false;
        }

        $fqdn   = strtolower(rtrim($fqdn, '.'));
        $type   = strtoupper($type);
        $wanted = trim((string) $displayValue);

        foreach ($response->answer as $rr) {
            if ($rr->type === $type
                && strtolower(rtrim($rr->name, '.')) === $fqdn
                && trim((string) self::displayValue($rr)) === $wanted) {
                // Net_DNS2_Updater 會用小寫的 Zone 名稱檢查記錄名稱，這裡統一成小寫
                $rr->name = $fqdn;

                return $rr;
            }
        }

        return null;
    }

    /**
     * DNS 操作失敗時給使用者看的原因。連不上伺服器時例外訊息常是空字串，補上說明。
     */
    public static function errorText($e)
    {
        $message = trim(mb_convert_encoding((string) $e->getMessage(), 'UTF-8', 'UTF-8'));

        return $message !== '' ? $message : '無法連線到 DNS 伺服器，或伺服器沒有回應。';
    }

    /**
     * 把完整名稱轉成列表用的相對名稱：Zone 本身回傳 '@'，其餘去掉結尾的 Zone。
     * 比對不分大小寫 (DNS 名稱本來就不分大小寫；Zone 檔若手動寫成大寫，原本會去不掉而顯示、刪除都出錯)。
     */
    public static function relativeName($name, $zone)
    {
        $name = rtrim((string) $name, '.');
        $zone = rtrim((string) $zone, '.');

        if ($name === '@' || strcasecmp($name, $zone) === 0) {
            return '@';
        }

        $suffix = '.' . $zone;
        if (strlen($name) > strlen($suffix) && strcasecmp(substr($name, -strlen($suffix)), $suffix) === 0) {
            return substr($name, 0, -strlen($suffix));
        }

        return $name;
    }

    /**
     * 刪除正解記錄後，同步清掉備註資料表 (forward) 裡「這一筆記錄」的備註。
     *
     * 同一個名稱、同一種類型常有好幾筆記錄 (例如 @ 的多筆 MX)，各有各的備註，
     * 所以要連記錄值一起比對，不能只用名稱加類型，否則會把其他幾筆的備註一起清掉。
     * 比對方式與列表顯示備註時相同：不分大小寫、忽略結尾的點。
     *
     * @param  \PDO   $pdo
     * @param  string $zone  Zone 名稱
     * @param  string $name  列表上的名稱 (@ 或相對名稱)
     * @param  string $type  記錄類型
     * @param  string $value 列表上的記錄值；空值代表該名稱該類型的記錄已全部刪除
     * @return int 清掉的備註筆數
     */
    public static function deleteForwardNote(\PDO $pdo, $zone, $name, $type, $value)
    {
        if (empty($value)) {
            $stmt = $pdo->prepare('DELETE FROM forward WHERE zone = :zone AND name = :name AND type = :type');
            $stmt->execute([':zone' => $zone, ':name' => $name, ':type' => $type]);

            return $stmt->rowCount();
        }

        $stmt = $pdo->prepare('SELECT id, value FROM forward WHERE zone = :zone AND name = :name AND type = :type');
        $stmt->execute([':zone' => $zone, ':name' => $name, ':type' => $type]);

        $wanted = strtolower(rtrim($value, '.'));
        $deleted = 0;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (strtolower(rtrim((string) $row['value'], '.')) === $wanted) {
                $delete = $pdo->prepare('DELETE FROM forward WHERE id = :id');
                $delete->execute([':id' => $row['id']]);
                $deleted += $delete->rowCount();
            }
        }

        return $deleted;
    }

    /**
     * 刪除反解記錄後，清掉備註資料表 (ptr / ptr6) 中「這一筆」的備註。
     *
     * 同一個 IP 可以有好幾筆反解，各有備註；有給指向域名時只清那一筆，
     * 沒給 (代表該 IP 的反解已全部刪除) 才整個 IP 一起清。
     *
     * @param  \PDO   $pdo
     * @param  string $table  'ptr' 或 'ptr6'
     * @param  string $zone   Zone 名稱
     * @param  string $ip     備註表的 ip 欄：IPv4 為完整 IP，IPv6 為不含結尾點的反解名稱
     * @param  string $domain 列表上的指向域名
     * @return int 清掉的備註筆數
     */
    public static function deletePtrNote(\PDO $pdo, $table, $zone, $ip, $domain)
    {
        $table  = $table === 'ptr6' ? 'ptr6' : 'ptr';
        // Zone 與 ip 一律轉小寫比對：寫入時是小寫，網址帶進來的可能是大寫
        $sql    = "DELETE FROM {$table} WHERE LOWER(zone) = :zone AND LOWER(ip) = :ip";
        $params = [':zone' => strtolower($zone), ':ip' => strtolower($ip)];

        $domain = strtolower(rtrim(trim((string) $domain), '.'));
        if ($domain !== '') {
            $sql .= " AND LOWER(TRIM(TRAILING '.' FROM name)) = :name";
            $params[':name'] = $domain;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    /**
     * 把 TTL 秒數轉成好讀的寫法，例如 86400 -> "1 天"、5400 -> "1 小時 30 分鐘"。
     */
    public static function ttlLabel($seconds)
    {
        $seconds = (int) $seconds;
        if ($seconds <= 0) {
            return '0 秒';
        }

        $parts = [];
        foreach (['天' => 86400, '小時' => 3600, '分鐘' => 60, '秒' => 1] as $unit => $size) {
            if ($seconds >= $size) {
                $parts[] = intdiv($seconds, $size) . ' ' . $unit;
                $seconds %= $size;
            }
        }

        // 最多顯示兩個單位，避免 "1 天 2 小時 3 分鐘 4 秒" 這種過長的寫法
        return implode(' ', array_slice($parts, 0, 2));
    }

    /** 相對名稱 (不含 Zone) 的錯誤訊息，合法則回傳 null */
    private static function relativeNameError($name, $zone)
    {
        if (strlen($name) + strlen($zone) + 1 > 253) {
            return '名稱過長。';
        }

        foreach (explode('.', $name) as $index => $label) {
            if ($label === '*' && $index === 0) {
                continue; // 萬用字元只能放在最前面
            }
            if (!preg_match(self::LABEL, $label)) {
                return '名稱只能使用英數字、連字號 (-) 與底線 (_)，以點分隔，例如 www 或 _dmarc；萬用字元 * 只能放在最前面。';
            }
        }

        return null;
    }

    /**
     * IPv4 反解 Zone 可以填的「IP 最後一碼」範圍，回傳 [最小, 最大]。
     *
     * 切割網段的 Zone 名稱第一段會寫出範圍，例如 "64-26.93.23.163.in-addr.arpa"：
     * 第二個數字是 25~30 且起點剛好落在該遮罩的區塊邊界時，視為遮罩長度 (64/26 = 64~127)；
     * 否則視為起訖 (64-127)。完整 /24 (例如 "200.23.163.in-addr.arpa" 或 "163.23.200") 為 1~254。
     * 結果一律不超出 1~254：不會比加上網段限制之前放得更寬。
     */
    public static function ptrLastOctetRange($zone)
    {
        $min = 1;
        $max = 254;

        $first = explode('.', strtolower(trim((string) $zone)))[0];
        if (preg_match('/^(\d{1,3})[-\/](\d{1,3})$/', $first, $m)) {
            $start = (int) $m[1];
            $n     = (int) $m[2];
            $size  = ($n >= 25 && $n <= 30) ? 1 << (32 - $n) : 0;
            $end   = ($size > 0 && $start % $size === 0) ? $start + $size - 1 : $n;
            if ($start <= $end && $end <= 255) {
                $min = max($min, $start);
                $max = min($max, $end);
            }
        }
        return [$min, $max];
    }

    /**
     * 要拿去組成 "名稱 TTL IN 類型 值" 字串的單一欄位是否安全。
     *
     * 這種字串以空白分隔欄位，分號、括號、引號另有意義；欄位裡混進這些字元，
     * 就能把一筆記錄改寫成別的記錄 (例如繞過「根網域 NS 不可刪」的保護)。
     * 名稱、類型這類來自表單的欄位，組字串前一律先過這一關。
     */
    public static function isSafeToken($value)
    {
        $value = (string) $value;
        return $value !== '' && strlen($value) <= 255 && !preg_match('/[\s;()"\x00-\x1f\x7f]/', $value);
    }

    /** 記錄類型只能是英數字 (A、AAAA、TYPE65…)，且不可是區域轉移或萬用查詢 */
    public static function isRecordType($type)
    {
        $type = strtoupper((string) $type);
        return (bool) preg_match('/^[A-Z0-9]{1,10}$/', $type) && !in_array($type, ['AXFR', 'IXFR', 'ANY'], true);
    }

    /** IPv6 反解的主機前綴：以點分隔的 16 進位數字 (nibble)，例如 "1.0.0.0" */
    public static function isNibbleHost($host)
    {
        return (bool) preg_match('/^[0-9a-f](\.[0-9a-f]){0,31}$/i', (string) $host);
    }

    /** 反解要指向的域名：合法就回傳帶結尾點的完整域名，否則回傳 null */
    public static function ptrTarget($domain)
    {
        return self::fqdn($domain);
    }

    /** 檢查並回傳帶結尾點的完整域名 (大小寫照舊)；不是合法的完整域名則回傳 null */
    private static function fqdn($host)
    {
        $host = rtrim(trim($host), '.');

        // 至少要有兩段，避免把 "mail" 這種相對名稱當成頂層網域送出
        if ($host === '' || strlen($host) > 253 || strpos($host, '.') === false) {
            return null;
        }
        foreach (explode('.', $host) as $label) {
            if (!preg_match(self::LABEL, $label)) {
                return null;
            }
        }

        return $host . '.';
    }

    private static function fail($message)
    {
        return ['error' => $message, 'name' => null, 'value' => null, 'store' => null, 'text' => null];
    }
}
