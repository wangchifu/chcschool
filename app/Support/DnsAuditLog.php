<?php

namespace App\Support;

/**
 * DNS 異動紀錄：誰在什麼時候新增或刪除了哪一筆記錄。
 *
 * 寫在 storage/app/privacy/dns_audit.log，一行一筆 JSON，不需要資料表。
 * 管理端 (dns_admin.*) 與各校端 (dns.*) 共用同一個檔案。
 * 紀錄只是輔助：寫入或讀取失敗都不能影響 DNS 本身的新增、刪除。
 */
class DnsAuditLog
{
    const FILE = 'app/privacy/dns_audit.log';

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
                file_put_contents(storage_path(self::FILE), $line . "\n", FILE_APPEND | LOCK_EX);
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
            $path = storage_path(self::FILE);
            if (!is_file($path)) {
                return [];
            }
            $zone  = self::normalizeZone($zone);
            $lines = self::tailLines($path);
            for ($i = count($lines) - 1; $i >= 0 && count($entries) < $limit; $i--) {
                $entry = json_decode($lines[$i], true);
                if (is_array($entry) && ($entry['zone'] ?? null) === $zone) {
                    $entries[] = $entry;
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('DNS 異動紀錄讀取失敗: ' . $e->getMessage());
        }
        return $cache[$cacheKey] = $entries;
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
