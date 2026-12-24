<?php

namespace App\Http\Middleware;

use Closure;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * 全站上傳檔案的共同檢查。
 *
 * 1. 不接受伺服器會執行的檔案 (.php 等)：上傳的檔案大多放在網址打得開的資料夾，
 *    只要有一個入口沒檢查，就能在伺服器上執行程式。
 * 2. 去掉上傳檔名裡看不見的字元 (零寬空白、方向控制字元、造字區等)。
 *
 *    這類檔名常來自網頁、LINE 或手機；新版的檔案系統遇到會直接丟例外，
 *    變成公告已經建立、附件卻沒存到。舊版是存檔時自動去掉，這裡統一在進入程式前處理。
 */
class CleanUploadNames
{
    const EXECUTABLE = '/\.(php\d*|phps|phtml|phar|pht|shtml|cgi|htaccess|user\.ini)[\s.]*$/i';

    public function handle($request, Closure $next)
    {
        $files = $request->files->all();
        $blocked = null;
        array_walk_recursive($files, function (&$file) use (&$blocked) {
            if ($file instanceof UploadedFile) {
                $file = $this->clean($file);
                if (preg_match(self::EXECUTABLE, $file->getClientOriginalName())) {
                    $blocked = $file->getClientOriginalName();
                }
            }
        });

        // 檔案管理員改名：避免先上傳沒有副檔名的檔案，再改成 .php
        $newName = $request->input('new_name');
        if (is_string($newName) && preg_match(self::EXECUTABLE, preg_replace('/\p{C}+/u', '', mb_scrub($newName, 'UTF-8')))) {
            $blocked = $newName;
        }

        if ($blocked !== null) {
            $message = '為了安全，不能使用這種檔名：' . $blocked;

            return $request->expectsJson()
                ? response()->json(['message' => $message, 'error' => ['message' => $message]], 422)
                : response('<meta charset="utf-8"><p>' . e($message) . '</p><p><a href="javascript:history.back()">返回</a></p>', 422);
        }

        $request->files->replace($files);

        return $next($request);
    }

    protected function clean(UploadedFile $file)
    {
        $name = $file->getClientOriginalName();
        $clean = preg_replace('/\p{C}+/u', '', mb_scrub($name, 'UTF-8'));

        if ($clean === $name) {
            return $file;
        }

        // 去掉後只剩副檔名或空白時，用時間當檔名
        if (trim(pathinfo($clean, PATHINFO_FILENAME)) === '') {
            $extension = pathinfo($clean, PATHINFO_EXTENSION);
            $clean = date('YmdHis') . ($extension === '' ? '' : '.' . $extension);
        }

        return new UploadedFile($file->getPathname(), $clean, $file->getClientMimeType(), $file->getError());
    }
}
