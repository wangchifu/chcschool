<?php

namespace App\Http\Middleware;

use Closure;

class RestrictChcSchoolMiddleware
{
    public function handle($request, Closure $next)
    {
        $host = $request->getHost();

        // 定義總站允許的路由路徑（去掉開頭斜線）
        $chcAllowedPaths = [
            '/',
            'index',    
            'pages',
            'chc_air',
            'chcschool_sso',
            'chcschool_auth/callback',
            'chcschool_logout',
        ];

        // DNS 管理 (dns_admin 及底下所有頁面) 從總站的 SSO 登入，總站必須放行
        $isDnsAdmin = $request->is('dns_admin', 'dns_admin/*');

        // 💡 把開發機的網址也加進判斷
        $isChcSchool = in_array($host, [
            'chcschool.chc.edu.tw',
            'chcschool.localhost',
        ]);

        if ($isChcSchool) {
            // 總站連進來，但網址不在白名單內 -> 404
            if (!$isDnsAdmin && !in_array($request->path(), $chcAllowedPaths)) {
                abort(404);
            }
        } else {
            // 各校連進來，但存取到總站專用的 4 個路由 -> 404
            // 注意：各校也要能看自己的首頁 '/' 和 'index'，所以這裡不能直接用 $chcAllowedPaths
            $chcOnlyPaths = [
                'pages',
                'chc_air',
                'chcschool_sso',
                'chcschool_auth/callback',
            ];
            if (in_array($request->path(), $chcOnlyPaths)) {
                abort(404);
            }
        }

        return $next($request);
    }
}
