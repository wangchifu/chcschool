{{-- DNS 管理頁共用樣式。只作用在 .dns-admin 與 .dns-hero 之內，不影響代管中心其他頁面 --}}
<style>
    .dns-hero {
        background: linear-gradient(135deg, #0f2043, #276e90);
        color: #fff;
        padding: 1.5rem 0;
    }

    .dns-admin { color: #1f2937; }
    .dns-admin .card { border-color: #e5e7eb; border-radius: .6rem; }
    .dns-admin .dns-zone-title { border-radius: .6rem .6rem 0 0; }
    .dns-admin code {
        color: #1f2937;
        background: #f3f4f6;
        padding: .12em .4em;
        border-radius: .3rem;
        font-size: .875em;
    }

    /* 灰字與外框按鈕加深一階：原本在淺灰底、綠色新增列上對比不足 4.5 */
    .dns-admin .text-secondary, .dns-admin .badge.text-secondary { color: #4b5563 !important; }
    .dns-admin .btn-outline-secondary { --bs-btn-color: #4b5563; --bs-btn-border-color: #9ca3af; }
    .dns-admin .btn-outline-danger {
        --bs-btn-color: #b91c1c; --bs-btn-border-color: #dc2626;
        --bs-btn-hover-bg: #b91c1c; --bs-btn-hover-border-color: #b91c1c;
        --bs-btn-active-bg: #991b1b; --bs-btn-active-border-color: #991b1b;
    }
    .dns-admin .table-success .dns-ttl, .dns-admin .table-success .dns-note, .dns-admin .table-success .dns-copy { color: #374151; }

    /* 類型標籤：柔和底色 + 深色字，取代高彩度的實心徽章 */
    .dns-tag {
        display: inline-block;
        min-width: 3.2em;
        padding: .22em .65em;
        border-radius: 999px;
        font-size: .72rem;
        font-weight: 600;
        line-height: 1.3;
        text-align: center;
        white-space: nowrap;
        background: #e2e8f0;
        color: #334155;
    }
    .dns-tag-ipv4, .dns-tag-a   { background: #dbeafe; color: #1d4ed8; }
    .dns-tag-ipv4_ptr, .dns-tag-ptr { background: #dcfce7; color: #15803d; }
    .dns-tag-ipv6_ptr, .dns-tag-ptr6 { background: #cffafe; color: #0e7490; }
    .dns-tag-aaaa  { background: #e0e7ff; color: #4338ca; }
    .dns-tag-cname { background: #f3e8ff; color: #7e22ce; }
    .dns-tag-mx    { background: #fef3c7; color: #b45309; }
    .dns-tag-txt   { background: #ccfbf1; color: #0f766e; }
    .dns-tag-srv   { background: #ffe4e6; color: #be123c; }
    .dns-tag-caa   { background: #ffedd5; color: #c2410c; }

    /* 總頁：學校卡片內的 Zone 連結 */
    .dns-zone-item {
        display: flex;
        align-items: center;
        gap: .6rem;
        min-width: 0;
        padding: .4rem .6rem;
        border: 1px solid #e5e7eb;
        border-radius: .4rem;
        background: #f9fafb;
        color: #1f2937;
        font-size: .875rem;
        text-decoration: none;
        transition: background-color .12s, border-color .12s;
    }
    .dns-zone-item:hover, .dns-zone-item:focus-visible {
        background: #eff6ff;
        border-color: #93c5fd;
        color: #1e3a8a;
    }
    .dns-zone-item .dns-tag { min-width: 5.6em; flex-shrink: 0; }
    .dns-zone-item .bi-chevron-right { color: #9ca3af; font-size: .8rem; }
    .dns-school-card .card-header { background: #fff; border-bottom-color: #f1f5f9; }

    /* 異動紀錄：新增 / 刪除標籤，視窗與右側欄共用 */
    .dns-history-add    { background: #dcfce7; color: #15803d; }
    .dns-history-delete { background: #fee2e2; color: #b91c1c; }

    /* Zone 頁右側的最近異動欄：跟著畫面捲動，太長就在欄內捲 */
    .dns-history-panel { position: sticky; top: 1rem; max-height: calc(100vh - 2rem); overflow-y: auto; }
    .dns-history-panel .card-header { position: sticky; top: 0; z-index: 1; }
    .dns-history-item { padding: .6rem .9rem; border-bottom: 1px solid #f1f5f9; font-size: .85rem; }
    .dns-history-item:last-child { border-bottom: 0; }
    .dns-history-item strong { min-width: 0; }
    .dns-history-item .dns-tag { min-width: 0; flex-shrink: 0; }
    .dns-history-value {
        margin-top: .25rem; color: #374151; font-size: .8rem; overflow-wrap: anywhere;
        display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden;
    }
    .dns-history-meta { margin-top: .15rem; color: #6b7280; font-size: .75rem; }
    .dns-history-actions { display: inline-flex; gap: .3rem; flex-shrink: 0; align-items: center; }
    .dns-history-panel .dns-history-actions .btn { --bs-btn-padding-y: .1rem; --bs-btn-padding-x: .45rem; --bs-btn-font-size: .75rem; }

    /* 備註：小字加左側細線，不用圖示 */
    .dns-admin .dns-note, .dns-history-table .dns-note {
        margin-top: .3rem; padding-left: .5rem; border-left: 2px solid #e5e7eb;
        color: #6b7280; font-size: .8rem; overflow-wrap: anywhere;
    }

    /* 內頁：學校標題與同校 Zone 切換 */
    .dns-zone-title { background: #fff; border-bottom: 1px solid #e5e7eb; padding: 1rem 1.25rem; }
    .dns-zone-title h2 { font-size: 1.35rem; margin: 0; font-weight: 700; }
    .dns-zone-tab {
        display: inline-flex;
        align-items: center;
        gap: .45rem;
        padding: .3rem .7rem;
        border: 1px solid #e5e7eb;
        border-radius: .4rem;
        background: #fff;
        color: #374151;
        font-size: .85rem;
        text-decoration: none;
    }
    .dns-zone-tab { max-width: 100%; min-width: 0; }
    .dns-zone-tab .font-monospace { min-width: 0; overflow-wrap: anywhere; }
    .dns-zone-tab:hover { background: #f3f4f6; color: #111827; }

    /* 內頁：Zone 資訊列在窄螢幕自動換行，不撐破版面 */
    .dns-admin .card-header.bg-light,
    .dns-admin .card-header.bg-light > .d-flex { flex-wrap: wrap; row-gap: .5rem; }
    .dns-admin .card-header.bg-light code { overflow-wrap: anywhere; }
    .dns-zone-tab.active { background: #0f2043; border-color: #0f2043; color: #fff; font-weight: 600; }

    /* 內頁：記錄表格 */
    .dns-admin .dns-thead th {
        background: #f8fafc;
        color: #475569;
        font-size: .8rem;
        font-weight: 600;
        border-bottom: 1px solid #e2e8f0;
        padding-top: .6rem;
        padding-bottom: .6rem;
    }
    .dns-admin .table > tbody > tr > td { padding-top: .55rem; padding-bottom: .55rem; border-color: #f1f5f9; }
    /* 表頭固定：桌機且畫面夠高時表格在卡片內捲動，欄位標題與上方搜尋列都留在原位 */
    @media (min-width: 768px) and (min-height: 640px) {
        .dns-admin .dns-table-tools ~ .table-responsive { max-height: calc(100vh - 300px); overflow-y: auto; }
        .dns-admin .dns-thead th { position: sticky; top: 0; z-index: 2; box-shadow: 0 1px 0 #e2e8f0; }
    }

    /* 過長的記錄值收成一行，點一下展開 */
    /* max-width: 0 讓這一欄只吃剩餘寬度，內容再長也不會把「操作」欄擠出畫面 */
    .dns-admin td.dns-value-cell { max-width: 0; width: 55%; }
    .dns-admin code.dns-value-clip {
        display: inline-block;
        max-width: calc(100% - 2rem);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        vertical-align: bottom;
        cursor: pointer;
    }
    .dns-admin code.dns-value-clip.dns-value-open { white-space: normal; word-break: break-all; }
    .dns-admin .dns-copy { color: #6b7280; opacity: 0; transition: opacity .12s; vertical-align: baseline; }
    .dns-admin tr:hover .dns-copy, .dns-admin .dns-copy:focus-visible { opacity: 1; }
    .dns-admin .dns-copy:hover { color: #1d4ed8; }
    .dns-admin .dns-copy { font-size: .75rem; text-decoration: none; }
    .dns-admin .dns-ttl, .dns-filter-count, .dns-admin .badge { font-variant-numeric: tabular-nums; }

    .dns-admin .dns-ttl { color: #6b7280; font-variant-numeric: tabular-nums; font-size: .875rem; white-space: nowrap; }

    /* 觸控裝置沒有滑鼠移入，複製按鈕直接顯示 */
    @media (hover: none) { .dns-admin .dns-copy { opacity: 1; } }

    /* 手機：每筆記錄改成一張卡片，欄位名稱顯示在左側，不必橫向捲動 */
    @media (max-width: 767.98px) {
        .dns-admin .dns-table-tools ~ .table-responsive table,
        .dns-admin .dns-table-tools ~ .table-responsive tbody { display: block; width: 100%; }
        .dns-admin .dns-table-tools ~ .table-responsive thead { display: none; }
        .dns-admin .dns-table-tools ~ .table-responsive tr { display: block; padding: .6rem .9rem; border-bottom: 1px solid #e5e7eb; }
        .dns-admin .dns-table-tools ~ .table-responsive tr.d-none { display: none; }
        .dns-admin .dns-table-tools ~ .table-responsive td {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: .25rem .5rem;
            width: auto;
            max-width: none;
            padding: .15rem 0 !important;
            border: 0;
            text-align: left !important;
            white-space: normal;
        }
        .dns-admin .dns-table-tools ~ .table-responsive td[data-label]::before {
            content: attr(data-label);
            flex: 0 0 4.5em;
            color: #6b7280;
            font-size: .75rem;
        }
        .dns-admin .dns-table-tools ~ .table-responsive td > .d-flex { justify-content: flex-start !important; }
        .dns-admin code.dns-value-clip { max-width: calc(100% - 7rem); }
    }

    /* 右上角浮動訊息 */
    .dns-toasts {
        position: fixed;
        top: 4.5rem;
        right: 1rem;
        z-index: 1090; /* 高於 Bootstrap Modal，新增失敗重新開啟視窗時仍看得到 */
        display: flex;
        flex-direction: column;
        gap: .5rem;
        width: min(27rem, calc(100vw - 2rem));
    }
    .dns-toast {
        display: flex;
        align-items: flex-start;
        gap: .65rem;
        padding: .8rem .9rem;
        background: #fff;
        border: 1px solid #e5e7eb;
        border-left: 4px solid #64748b;
        border-radius: .5rem;
        box-shadow: 0 10px 28px rgba(15, 32, 67, .18);
        font-size: .9rem;
        color: #1f2937;
    }
    .dns-toast-body { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .dns-toast .btn-close { font-size: .7rem; margin-top: .2rem; }
    .dns-toast-success { border-left-color: #16a34a; }
    .dns-toast-error { border-left-color: #dc2626; }

    /* 觸控螢幕：小按鈕、輸入框、分頁加高，手指比較好點 */
    @media (pointer: coarse) {
        .dns-admin .btn-sm { --bs-btn-padding-y: .45rem; }
        .dns-admin .input-group-sm > .form-control, .dns-admin .input-group-sm > .form-select,
        .dns-admin .input-group-sm > .input-group-text, .dns-admin .form-control-sm, .dns-admin .form-select-sm { min-height: 2.4rem; }
        .dns-admin .page-link { padding: .5rem .8rem; }
        .dns-zone-tab { padding-top: .5rem; padding-bottom: .5rem; }
        .dns-hero .btn-sm { --bs-btn-padding-y: .45rem; }
        /* 共用頁首裡的按鈕：這份樣式只有 DNS 管理頁會載入，不影響代管中心其他頁面 */
        .navbar .btn-sm { padding-top: .45rem !important; padding-bottom: .45rem !important; }
        .dns-admin .dns-copy { padding: .4rem .5rem !important; }
    }
</style>
