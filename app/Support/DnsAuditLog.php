<?php

namespace App\Support;

/**
 * DNS 異動紀錄：誰在什麼時候新增或刪除了哪一筆記錄。
 *
 * 寫在 storage/app/privacy/ 底下，一個月一個檔 (dns_audit-2026-12.log)，一行一筆 JSON，不需要資料表。
 * 只保留最近 RETENTION_MONTHS 個月：更舊的月份檔會在換月後第一次寫入時刪除，畫面上也不顯示。
 * 管理端 (dns_admin.*) 與各校端 (dns.*) 共用同一個檔案。
 * 紀錄只是輔助：寫入或讀取失敗都不能影響 DNS 本身的新增、刪除。
 */
class DnsAuditLog
{
    const DIR = 'app/privacy';

    /** 改成按月分檔之前的單一紀錄檔；仍會讀取，超過保留期限後刪除 */
    const LEGACY_FILE = 'app/privacy/dns_audit.log';

    /** 紀錄保留幾個月 */
    const RETENTION_MONTHS = 6;

    /** 讀取時最多看檔案最後這麼多位元組 (約一萬多筆)；更舊的仍留在檔案裡，只是不顯示 */
    const READ_LIMIT = 4194304;

    /**
     * 記下一筆異動。請在 DNS 更新成功之後呼叫。
     *
     * @param string       $action 'add' 或 'delete'
     * @param string       $zone   Zone 名稱
     * @param \Net_DNS2_RR $rr     實際送給 DNS 的記錄
     * @param string|null  $label  畫面上顯示的名稱 (相對名稱、IP)；不給就用記錄的完整名稱
     * @param string|null  $note   備註
     */
    public static function record($action, $zone, $rr, $label = null, $note = null)
    {
        if (!is_object($rr)) {
            return;
        }

        try {
            $entry = [
                'time'   => date('Y-m-d H:i:s'),
                'action' => $action,
                'zone'   => self::normalizeZone($zone),
                'name'   => (string) ($label !== null && $label !== '' ? $label : ($rr->name ?? '')),
                'type'   => (string) ($rr->type ?? ''),
                'ttl'    => $action === 'add' ? (int) ($rr->ttl ?? 0) : null,
                'value'  => self::valueOf($rr),
                'note'   => $note !== null && $note !== '' ? (string) $note : null,
            ] + self::actor();

            $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($line !== false) {
                $path  = self::monthFile(date('Y-m'));
                $isNew = !is_file($path);
                file_put_contents($path, $line . "\n", FILE_APPEND | LOCK_EX);
                if ($isNew) {
                    self::prune(); // 每個月第一次寫入時順手清掉過期的月份檔
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('DNS 異動紀錄寫入失敗: ' . $e->getMessage());
        }
    }

    /**
     * 某個 Zone 最近的異動，新的在前。
     *
     * @return array 每筆含 time、action、name、type、ttl、value、note、side、code、username、user
     */
    public static function recent($zone, $limit = 50)
    {
        // 同一個請求裡右側欄與視窗都會讀，同樣的查詢只讀一次檔案
        static $cache = [];
        $cacheKey = self::normalizeZone($zone) . '|' . (int) $limit;
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        $entries = [];
        try {
            $zone   = self::normalizeZone($zone);
            $cutoff = self::cutoff();

            // 從這個月往回一個月一個月讀，湊滿筆數就停
            for ($i = 0; $i <= self::RETENTION_MONTHS && count($entries) < $limit; $i++) {
                $month   = date('Y-m', strtotime(date('Y-m-01') . " -{$i} months"));
                $entries = array_merge($entries, self::matching(self::monthFile($month), $zone, $cutoff, $limit - count($entries)));
            }

            // 舊的單一紀錄檔和月份檔的時間會交錯，所以另外讀、合併後再依時間排
            $legacy = self::matching(storage_path(self::LEGACY_FILE), $zone, $cutoff, $limit);
            if ($legacy) {
                $entries = array_merge($entries, $legacy);
                usort($entries, function ($a, $b) {
                    return strcmp($b['time'] ?? '', $a['time'] ?? '');
                });
                $entries = array_slice($entries, 0, $limit);
            }
        } catch (\Throwable $e) {
            \Log::warning('DNS 異動紀錄讀取失敗: ' . $e->getMessage());
        }
        return $cache[$cacheKey] = $entries;
    }

    /** 從一個紀錄檔裡取出某個 Zone、在保留期限內的紀錄，新的在前，最多 $limit 筆 */
    private static function matching($path, $zone, $cutoff, $limit)
    {
        $found = [];
        if ($limit <= 0 || !is_file($path)) {
            return $found;
        }
        $lines = self::tailLines($path);
        for ($i = count($lines) - 1; $i >= 0 && count($found) < $limit; $i--) {
            $entry = json_decode($lines[$i], true);
            if (is_array($entry) && ($entry['zone'] ?? null) === $zone && ($entry['time'] ?? '') >= $cutoff) {
                $found[] = $entry;
            }
        }
        return $found;
    }

    /** 某個月份 (例如 "2026-12") 的紀錄檔路徑 */
    private static function monthFile($month)
    {
        return storage_path(self::DIR . "/dns_audit-{$month}.log");
    }

    /** 保留期限的起點：這個時間之前的紀錄不顯示 */
    private static function cutoff()
    {
        return date('Y-m-d H:i:s', strtotime('-' . self::RETENTION_MONTHS . ' months'));
    }

    /** 刪掉整個月都已超過保留期限的月份檔，以及久未寫入的舊單一紀錄檔 */
    private static function prune()
    {
        // 起點所在的那個月還有一部分在期限內，要留著；比它更早的月份才刪
        $oldestKept = substr(self::cutoff(), 0, 7);
        foreach (glob(storage_path(self::DIR . '/dns_audit-*.log')) ?: [] as $path) {
            if (preg_match('/dns_audit-(\d{4}-\d{2})\.log$/', $path, $m) && $m[1] < $oldestKept) {
                @unlink($path);
            }
        }

        $legacy = storage_path(self::LEGACY_FILE);
        if (is_file($legacy) && filemtime($legacy) < strtotime(self::cutoff())) {
            @unlink($legacy);
        }
    }

    /** 讀出紀錄檔的每一行；檔案超過 READ_LIMIT 時只讀最後一段 (丟掉開頭被切到一半的那行) */
    private static function tailLines($path)
    {
        $size = filesize($path);
        if ($size === false || $size <= self::READ_LIMIT) {
            return file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }
        fseek($handle, -self::READ_LIMIT, SEEK_END);
        fgets($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return array_values(array_filter(explode("\n", (string) $content), 'strlen'));
    }

    private static function normalizeZone($zone)
    {
        return strtolower(rtrim(trim((string) $zone), '.'));
    }

    /** 記錄值，寫法與列表上顯示的一致 */
    private static function valueOf($rr)
    {
        try {
            if (($rr->type ?? '') === 'PTR') {
                $target = $rr->ptrdname ?? '';
                return $target === '' ? '' : rtrim($target, '.') . '.';
            }
            return (string) DnsRecordRules::displayValue($rr);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** 操作者：管理端取 SSO 登入時存在 session 的資料，各校端取登入的使用者 */
    private static function actor()
    {
        if (request()->routeIs('dns_admin.*')) {
            return [
                'side'     => 'admin',
                'code'     => (string) session('dns_code'),
                'username' => (string) session('dns_username'),
                'user'     => (string) session('dns_name'),
            ];
        }

        $user = auth()->user();
        return [
            'side'     => 'school',
            'code'     => (string) ($user->code ?? ''),
            'username' => (string) ($user->username ?? ''),
            'user'     => (string) ($user->name ?? ''),
        ];
    }
}
