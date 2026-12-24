## 彰化縣國中小學 校網代管系統方案三
### 需求
PHP 8.3 以上（擴充套件：mbstring、xml、curl、zip、gd、exif、mysql、sqlite3）<br>
Laravel 13、MySQL / MariaDB<br>
### 安裝
git clone https://git.com/wangchifu/chcschool.git
進入目錄<br>
composer install<br>
cp .env.example .env<br>
.env 中 DB_DATABASE=chcschool<br>
.env 中 DB_USERNAME 及 DB_PASSWORD 填上正確資料<br>
php artisan key:generate<br>
php artisan storage:link<br>
sudo chmod 777 -R storage bootstrap/cache<br>
php artisan migrate<br>
php artisan db:seed<br>
新增資料庫名為 chcschool 編碼 utf8mb4_vietnamese_ci	<br>
新增該校代碼資料庫，如 s074xxx<br>
### 從 PHP 7 / Laravel 5.7 升級時的注意事項
1. `.env` 的值若含有 `#` 或反斜線 `\`，要用單引號包起來，例如 `DB_PASSWORD='ab#c'`，否則會被截斷或無法啟動<br>
2. `.env` 沒有加密的郵件主機請設 `MAIL_ENCRYPTION=null`<br>
3. 確認每間學校資料庫的 `sqls` 表都已有 `database/sqls` 裡的檔案；套用失敗會記錄在 `storage/logs`<br>
4. 檔案管理員資料夾內若有檔名含看不見的字元，該資料夾會打不開。先找出來改名：<br>
`find storage/app/public -name '*' | grep -P '[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}\x{FEFF}\x{E000}-\x{F8FF}]'`<br>
5. 新的 php.ini 要重新設定 `upload_max_filesize`、`post_max_size`、`memory_limit`<br>
6. 網頁伺服器不要執行上傳資料夾裡的 PHP，nginx 要放在 `location ~ \.php$` 之前：<br>
`location ~* ^/storage/.*\.(php|phtml|phar|pht)$ { deny all; }`<br>
7. 執行 `php artisan view:clear`、`php artisan config:clear`。切換後所有人需要重新登入一次<br>
### 設計模組功能
編輯 ./config/chcschool.php<br>
    'modules'=>[<br>
        'posts'=>'公告系統',<br>
        'open_files'=>'檔案庫',<br>
        'links'=>'好站連結',<br>
        'schools'=>'校務行政',<br>
        'fixes'=>'報修系統',<br>
        'meetings'=>'會議文稿',<br>
    ],<br>

新增一組數據<br>
編輯 ./resource/views/layout/nav.blade.php 添加該模組的連結(參考其他模組 )
