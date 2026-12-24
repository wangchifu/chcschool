<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TrimStrings as Middleware;

class TrimStrings extends Middleware
{
    /**
     * The names of the attributes that should not be trimmed.
     *
     * @var array
     */
    protected $except = [
        'password',
        'password_confirmation',
    ];

    /**
     * 只去掉一般空白。新版預設連全形空白也去掉，會讓段落開頭的縮排不見。
     */
    protected function transform($key, $value)
    {
        if (!is_string($value) || in_array($key, $this->except, true)) {
            return $value;
        }

        return trim($value);
    }
}
