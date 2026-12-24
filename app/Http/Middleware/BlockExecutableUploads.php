<?php

namespace App\Http\Middleware;

use Closure;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * 全站都不接受伺服器會執行的檔案 (.php 等)。
 *
 * 上傳的檔案大多放在網址打得開的資料夾，只要有一個入口沒檢查，就能在伺服器上執行程式。
 */
class BlockExecutableUploads
{
    const EXECUTABLE = '/\.(php\d*|phps|phtml|phar|pht|shtml|cgi|htaccess|user\.ini)[\s.]*$/i';

    public function handle($request, Closure $next)
    {
        $names = [];
        $files = $request->files->all();
        array_walk_recursive($files, function ($file) use (&$names) {
            if ($file instanceof UploadedFile) {
                $names[] = $file->getClientOriginalName();
            }
        });

        // 檔案管理員改名：避免先上傳再改成 .php
        if (is_string($request->input('new_name'))) {
            $names[] = $request->input('new_name');
        }

        foreach ($names as $name) {
            // 存檔時會去掉看不見的字元，所以要用去掉之後的檔名判斷
            $clean = preg_replace('/\p{C}+/u', '', mb_scrub($name, 'UTF-8'));

            if (preg_match(self::EXECUTABLE, $clean)) {
                $message = '為了安全，不能使用這種檔名：' . $clean;

                return $request->expectsJson()
                    ? response()->json(['message' => $message, 'error' => ['message' => $message]], 422)
                    : response('<meta charset="utf-8"><p>' . e($message) . '</p><p><a href="javascript:history.back()">返回</a></p>', 422);
            }
        }

        return $next($request);
    }
}
