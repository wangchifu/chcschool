<?php

return [

    /*
    |--------------------------------------------------------------------------
    | 寄信設定
    |--------------------------------------------------------------------------
    |
    | .env 沿用原本的 MAIL_DRIVER、MAIL_HOST、MAIL_PORT、MAIL_ENCRYPTION 等名稱。
    | MAIL_ENCRYPTION=ssl 使用 SMTPS；tls 使用 STARTTLS；留空則伺服器支援時自動加密。
    |
    */

    'default' => env('MAIL_MAILER', env('MAIL_DRIVER', 'smtp')),

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_ENCRYPTION') === 'ssl' ? 'smtps' : null,
            'require_tls' => env('MAIL_ENCRYPTION', 'tls') === 'tls',
            'host' => env('MAIL_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => '/usr/sbin/sendmail -bs',
        ],

        'log' => [
            'transport' => 'log',
        ],

        'array' => [
            'transport' => 'array',
        ],
    ],

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', 'Example'),
    ],

    'markdown' => [
        'theme' => 'default',
        'paths' => [
            resource_path('views/vendor/mail'),
        ],
    ],

];
