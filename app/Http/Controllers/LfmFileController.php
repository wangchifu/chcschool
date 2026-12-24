<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;

/**
 * 輸出檔案管理員上傳的檔案。
 *
 * 檔案放在 storage/app/public/{學校代碼}/{photos|files}/...，網址沿用舊版的
 * /laravel-filemanager/{photos|files}/...，既有文章內容裡的連結都指向這裡。
 */
class LfmFileController extends Controller
{
    public function show($category, $path)
    {
        // ../ 這類路徑一律當作找不到
        if (in_array('..', explode('/', str_replace('\\', '/', $path)), true)) {
            abort(404);
        }

        $root = realpath(Storage::disk('lfm')->path($category));
        $file = realpath(Storage::disk('lfm')->path($category . '/' . $path));

        // 只能讀該資料夾底下的檔案，避免用 ../ 讀到其他地方
        if (!$root || !$file || !is_file($file) || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0) {
            abort(404);
        }

        // 每次向伺服器確認檔案有沒有更新，換掉或刪除的檔案才不會繼續顯示舊的
        $response = response()->file($file);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache');
        $response->isNotModified(request());

        return $response;
    }
}
