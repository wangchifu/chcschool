<?php

return [

    /*
    |--------------------------------------------------------------------------
    | 寄信設定
    |--------------------------------------------------------------------------
    |
    | .env 沿用原本的 MAIL_DRIVER、MAIL_HOST、MAIL_PORT、MAIL_ENCRYPTION 等名稱。
    | MAIL_ENCRYPTION=ssl 使用 SMTPS；tls 使用 STARTTLS；null 或留空則不加密。
    |
    */

    'default' => env('MAIL_MAILER', env('MAIL_DRIVER', 'smtp')),

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_ENCRYPTION') === 'ssl' ? 'smtps' : null,
            'require_tls' => env('MAIL_ENCRYPTION', 'tls') === 'tls',
            // 沒設定加密時不要自動改用 TLS，否則遇到自簽憑證的郵件主機會寄不出去
            'auto_tls' => in_array(env('MAIL_ENCRYPTION', 'tls'), ['tls', 'ssl'], true),
            'host' => env('MAIL_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => env('MAIL_TIMEOUT', 30),
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => '/usr/sbin/sendmail -bs',
        ],

        // 舊設定 MAIL_DRIVER=mail 沿用 sendmail
        'mail' => [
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
