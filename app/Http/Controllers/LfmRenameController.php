<?php

namespace App\Http\Controllers;

use UniSharp\LaravelFilemanager\Controllers\RenameController;

/**
 * 檔案管理員的重新命名：檔案一律保留原本的副檔名。
 *
 * 套件只在上傳時檢查副檔名，改名時不檢查，所以可以把圖片改名成 .php 後執行。
 */
class LfmRenameController extends RenameController
{
    public function getRename()
    {
        $extension = pathinfo((string) request('file'), PATHINFO_EXTENSION);
        $name = trim((string) request('new_name'));

        if ($name !== '' && $extension !== '' && !$this->lfm->setName(request('file'))->isDirectory()) {
            if (strcasecmp(pathinfo($name, PATHINFO_EXTENSION), $extension) !== 0) {
                $name .= '.' . $extension;
            }
            request()->merge(['new_name' => $name]);
        }

        return parent::getRename();
    }
}
