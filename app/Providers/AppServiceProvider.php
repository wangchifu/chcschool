<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Schema::defaultStringLength(191);        
        // 分頁沿用 Bootstrap 4 樣式 (resources/views/vendor/pagination/bootstrap-4.blade.php)
        Paginator::useBootstrapFour();

        // 💡 在非 CLI (網頁請求) 環境下，動態將學校代碼帶入檔案管理員的儲存位置
        // 網址維持 /laravel-filemanager/photos/...、/laravel-filemanager/files/...，舊文章裡的圖片與連結才不會失效
        if (!app()->runningInConsole()) {
            $schoolCode = school_code();

            if ($schoolCode) {
                config(['filesystems.disks.lfm.root' => storage_path('app/public/' . $schoolCode)]);
            }

            config(['filesystems.disks.lfm.url' => url('laravel-filemanager')]);
        }
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

}
