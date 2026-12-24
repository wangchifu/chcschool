<?php

// 檔案管理員 (unisharp/laravel-filemanager 2.x)。
// 檔案位置：storage/app/public/{學校代碼}/{photos|files}/{使用者 id 或 shares}/
// 學校代碼由 AppServiceProvider 帶入 filesystems.disks.lfm。

$imageTypes = ['image/jpeg', 'image/pjpeg', 'image/png', 'image/gif', 'image/svg+xml'];

return [

    'use_package_routes' => true,
    // 只有行政人員與管理員能使用 (套件的上傳、改名、刪除等路由都套用)
    'middlewares' => ['web', 'auth', 'admin_exec'],
    'url_prefix' => 'laravel-filemanager',

    // 每人一個私人資料夾 (資料夾名稱為使用者 id)，另有共用資料夾
    'allow_private_folder' => true,
    'private_folder_name' => UniSharp\LaravelFilemanager\Handlers\ConfigHandler::class,
    'allow_shared_folder' => true,
    'shared_folder_name' => 'shares',

    'folder_categories' => [
        'file' => [
            'folder_name' => 'files',
            'startup_view' => 'list',
            'max_size' => 50000, // KB
            'thumb' => true,
            'thumb_width' => 200,
            'thumb_height' => 200,
            'valid_mime' => array_merge($imageTypes, ['application/pdf', 'text/plain']),
        ],
        'image' => [
            'folder_name' => 'photos',
            'startup_view' => 'grid',
            'max_size' => 50000, // KB
            'thumb' => true,
            'thumb_width' => 200,
            'thumb_height' => 200,
            'valid_mime' => $imageTypes,
        ],
    ],

    'paginator' => [
        'perPage' => 30,
    ],

    'disk' => 'lfm',

    'rename_file' => false,
    'rename_duplicates' => false,
    'alphanumeric_filename' => false,
    'alphanumeric_directory' => false,
    'convert_to_alphanumeric' => false,

    'should_validate_size' => false,
    'should_validate_mime' => false,
    'over_write_on_duplicate' => false,

    // 不允許上傳可執行的檔案
    'disallowed_mimetypes' => ['text/x-php', 'text/html'],
    'disallowed_extensions' => ['php', 'phtml', 'phar', 'pht', 'shtml', 'htaccess', 'html', 'htm'],

    'item_columns' => ['name', 'url', 'time', 'icon', 'is_file', 'is_image', 'thumb_url'],

    // 上傳的照片重新存檔並轉正，去掉拍攝地點 (GPS) 等資訊；檔案管理員的圖片任何人都看得到
    'optimize_uploaded_images' => [
        'enabled' => true,
        'mimetypes' => ['image/jpeg', 'image/pjpeg'],
        'quality' => 90,
        'progressive' => false,
        'keep_original_when_larger' => false,
    ],

    'should_create_thumbnails' => true,
    'thumb_folder_name' => 'thumbs',
    'raster_mimetypes' => ['image/jpeg', 'image/pjpeg', 'image/png'],
    'thumb_img_width' => 200,
    'thumb_img_height' => 200,

    'file_type_array' => [
        'pdf'  => 'Adobe Acrobat',
        'doc'  => 'Microsoft Word',
        'docx' => 'Microsoft Word',
        'xls'  => 'Microsoft Excel',
        'xlsx' => 'Microsoft Excel',
        'zip'  => 'Archive',
        'gif'  => 'GIF Image',
        'jpg'  => 'JPEG Image',
        'jpeg' => 'JPEG Image',
        'png'  => 'PNG Image',
        'ppt'  => 'Microsoft PowerPoint',
        'pptx' => 'Microsoft PowerPoint',
    ],

    'php_ini_overrides' => [
        'memory_limit' => '256M',
    ],

    'intervention_driver' => 'gd',

];
