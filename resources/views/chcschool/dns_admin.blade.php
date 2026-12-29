@include('chcschool.header')
@include('chcschool.dns_admin_style')
        @php
            // 計算各種類型的總筆數與縣網中心 (079998) 筆數
            $totalIpv4    = 0;
            $totalIpv4Ptr = 0;
            $totalIpv6Ptr = 0;
            $totalChcnet  = 0;

            foreach($dns_data as $school) {
                $ipv4Count  = count($school['ipv4'] ?? []);
                $ptrCount   = count($school['ipv4_ptr'] ?? []);
                $ptr6Count  = count($school['ipv6_ptr'] ?? []);

                $totalIpv4    += $ipv4Count;
                $totalIpv4Ptr += $ptrCount;
                $totalIpv6Ptr += $ptr6Count;

                // 若學校代碼為 079998 (縣網中心)，累加筆數
                if (($school['code'] ?? '') === '079998') {
                    $totalChcnet += ($ipv4Count + $ptrCount + $ptr6Count);
                }
            }
            $totalAll = $totalIpv4 + $totalIpv4Ptr + $totalIpv6Ptr;
        @endphp

    <!-- 頁首：標題、統計與管理員名單 -->
    <header class="dns-hero">
        <div class="container d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h1 class="h3 fw-bold mb-1">DNS 管理</h1>
                <p class="mb-0 small opacity-75">{{ count($dns_data) }} 間學校．{{ $totalAll }} 個 Zone</p>
            </div>
            <button type="button" class="btn btn-light btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#dnsAdminModal">
                DNS 管理員名單
            </button>
        </div>
    </header>

    <!-- 主要功能按鈕區域 -->
    <main class="container my-4 dns-admin">
        @include('chcschool.dns_admin_flash')
        

        <!-- 分類切換按鈕區 -->
        <div class="card shadow-sm mb-4" id="dns-toolbar">
            <div class="card-body p-3">
                <!-- 搜尋框：學校名稱 / 學校代碼 / Domain / 網段 -->
                <div class="position-relative mb-3" id="dns-search-box">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="search" id="dns-search-input" class="form-control" autocomplete="off"
                           placeholder="搜尋學校名稱、代碼、Domain 或 IP（例如：163.23.93、163.23.93.100、2001:288:5860）"
                           aria-label="搜尋學校或 Domain">
                    <span class="input-group-text bg-white text-muted small" id="dns-search-count"></span>
                </div>
                    <!-- 快速鍵提示：搜尋框內右側的小鍵帽，游標進入或有輸入時隱藏 -->
                    <kbd class="dns-key dns-key-hint d-none d-md-inline-block" title="按 / 開啟快速搜尋" aria-hidden="true">/</kbd>
                    <!-- 搜尋結果下拉清單：點選即可進入該 Zone -->
                    <div id="dns-search-results" class="list-group position-absolute w-100 shadow d-none"
                         style="z-index: 1050; max-height: 360px; overflow-y: auto;"></div>
                </div>
                <!-- 最近開啟的 Zone (記在這台瀏覽器) -->
                <div id="dns-recent" class="d-flex align-items-center flex-wrap gap-2 mb-2 d-none">
                    <span class="small text-muted text-nowrap">最近開啟：</span>
                    <button type="button" id="dns-recent-clear" class="btn btn-link btn-sm p-0 text-muted">清除</button>
                </div>
                <div class="d-flex align-items-center flex-wrap gap-2">
                <div class="d-flex justify-content-center flex-wrap gap-2 flex-grow-1" id="dns-filter-buttons">
                    <button type="button" class="dns-filter active" data-filter="all" aria-pressed="true">全部 <span class="dns-filter-count">{{ $totalAll }}</span></button>
                    <button type="button" class="dns-filter" data-filter="chcnet" aria-pressed="false">縣網中心 <span class="dns-filter-count">{{ $totalChcnet }}</span></button>
                    <button type="button" class="dns-filter" data-filter="ipv4" aria-pressed="false"><span class="dns-dot dns-dot-ipv4"></span>正解 <span class="dns-filter-count">{{ $totalIpv4 }}</span></button>
                    <button type="button" class="dns-filter" data-filter="ipv4_ptr" aria-pressed="false"><span class="dns-dot dns-dot-ipv4_ptr"></span>IPv4 反解 <span class="dns-filter-count">{{ $totalIpv4Ptr }}</span></button>
                    <button type="button" class="dns-filter" data-filter="ipv6_ptr" aria-pressed="false"><span class="dns-dot dns-dot-ipv6_ptr"></span>IPv6 反解 <span class="dns-filter-count">{{ $totalIpv6Ptr }}</span></button>
                </div>
                <!-- 檢視方式：卡片 / 列表 (一校一列) -->
                {{-- 手機上卡片本來就是一欄，兩種檢視長得一樣，所以只在平板以上顯示 --}}
                <div class="btn-group btn-group-sm mx-auto d-none d-md-inline-flex" role="group" aria-label="檢視方式" id="dns-view-toggle">
                    <button type="button" class="btn btn-outline-secondary" data-view="card" title="一校一張卡片">卡片</button>
                    <button type="button" class="btn btn-outline-secondary" data-view="list" title="一校一列，一頁看得比較多">列表</button>
                </div>
                </div>
            </div>
        </div>

        <!-- DNS 資料列表區 (一校一張卡) -->
        <div id="dns-card-container">
            <div class="row g-3">
                @php
                    $zoneTypes = [
                        'ipv4'     => ['label' => '正解',      'color' => 'primary', 'route' => 'dns_admin.forward', 'param' => 'my_zoneDomain'],
                        'ipv4_ptr' => ['label' => 'IPv4 反解', 'color' => 'success', 'route' => 'dns_admin.ptr',     'param' => 'networkSubnet'],
                        'ipv6_ptr' => ['label' => 'IPv6 反解', 'color' => 'info',    'route' => 'dns_admin.ptr6',    'param' => 'networkSubnet'],
                    ];
                @endphp

                {{-- 一校一張卡，卡片內列出該校的正解 / IPv4 反解 / IPv6 反解 Zone --}}
                @forelse($dns_data as $school)
                    <div class="col-md-6 col-xl-4 dns-school-card">
                        <div class="card shadow-sm h-100">
                            <div class="card-header d-flex justify-content-between align-items-center py-2">
                                <strong class="text-truncate" title="{{ $school['name'] }}">
                                    {{ $school['name'] }}
                                </strong>
                                <span class="badge bg-light text-secondary border font-monospace ms-2">{{ $school['code'] }}</span>
                            </div>
                            <div class="card-body d-grid gap-2 p-2 align-content-start">
                                @foreach($zoneTypes as $type => $meta)
                                    @foreach($school[$type] ?? [] as $zone)
                                        <a href="{{ route($meta['route'], [$meta['param'] => $zone]) }}"
                                           class="dns-zone-item"
                                           data-type="{{ $type }}" data-code="{{ $school['code'] }}"
                                           data-school="{{ $school['name'] }} ({{ $school['code'] }})"
                                           title="{{ $meta['label'] }}：{{ $zone }}">
                                            <span class="dns-tag dns-tag-{{ $type }}">{{ $meta['label'] }}</span>
                                            <span class="dns-zone-name font-monospace text-truncate">{{ $zone }}</span>
                                                                                    </a>
                                    @endforeach
                                @endforeach
                            </div>
                        </div>
                    </div>

                @empty
                    <div class="col-12">
                        <div class="alert alert-warning text-center py-4 shadow-sm">
                            目前未找到任何 DNS 設定資料，請確認 <code>privacy/dns_data.csv</code> 檔案內容。
                        </div>
                    </div>
                @endforelse
            </div>

            <!-- 無搜尋結果提示 -->
            <div id="no-dns-data" class="alert alert-secondary text-center py-4 shadow-sm mt-3 d-none">
                該分類下目前沒有任何資料。
            </div>

            <!-- 分頁：在瀏覽器內切換，搜尋仍會找全部學校 -->
            <div id="dns-pager" class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 d-none">
                <span class="small text-muted" id="dns-page-info" aria-live="polite"></span>
                <nav aria-label="學校分頁">
                    <ul class="pagination pagination-sm flex-wrap mb-0" id="dns-page-list"></ul>
                </nav>
                <label class="d-flex align-items-center gap-2 small text-muted text-nowrap">
                    每頁
                    <select id="dns-page-size" class="form-select form-select-sm w-auto">
                        <option value="24">24 間</option>
                        <option value="48">48 間</option>
                        <option value="96">96 間</option>
                        <option value="all">全部</option>
                    </select>
                </label>
            </div>
        </div>

    </main>

    <!-- 浮動視窗 (Modal) -->
    <style>
        /* 開關名單視窗時保留捲軸，頁面寬度不變，卡片就不必重新排版 */
        body.modal-open { overflow-y: scroll !important; padding-right: 0 !important; }

        /* 畫面外的學校卡片先不排版、不繪製，捲到才畫 */
        .dns-school-card { content-visibility: auto; contain-intrinsic-size: auto 200px; }

        #dns-card-container { scroll-margin-top: 1rem; }

        /* 搜尋框的提示文字放不下時用「…」收尾 */
        #dns-search-input { text-overflow: ellipsis; }
        /* 手機：Zone 名稱 (尤其 IPv6 反解) 放不下就換行，不要截斷 */
        @media (max-width: 575.98px) {
            .dns-zone-item .dns-zone-name { white-space: normal; overflow-wrap: anywhere; }
        }

        /* 分類按鈕：平常是白底灰框，選中才變深色 */
        .dns-filter {
            display: inline-flex; align-items: center; gap: .45rem;
            padding: .3rem .9rem; border: 1px solid #e5e7eb; border-radius: 999px;
            background: #fff; color: #374151; font-size: .9rem; line-height: 1.5;
            transition: background-color .12s, border-color .12s;
        }
        .dns-filter:hover { background: #f3f4f6; }
        .dns-filter.active { background: #0f2043; border-color: #0f2043; color: #fff; font-weight: 600; }
        .dns-filter-count { padding: 0 .45rem; border-radius: 999px; background: #f1f5f9; color: #475569; font-size: .75rem; font-weight: 600; }
        .dns-filter.active .dns-filter-count { background: rgba(255, 255, 255, .18); color: #fff; }
        .dns-dot { width: .5rem; height: .5rem; border-radius: 50%; }
        .dns-dot-ipv4 { background: #3b82f6; }
        .dns-dot-ipv4_ptr { background: #22c55e; }
        .dns-dot-ipv6_ptr { background: #06b6d4; }

        /* 桌機：搜尋與分類列固定在畫面上方，捲到後面的學校也能直接搜尋 */
        @media (min-width: 768px) and (min-height: 640px) {
            #dns-toolbar { position: sticky; top: .5rem; z-index: 1020; }
            #dns-card-container { scroll-margin-top: 9rem; }
        }

        /* 搜尋框內的快速鍵提示：淡色小鍵帽，不搶視線 */
        .dns-key-hint {
            position: absolute; right: .6rem; top: 50%; transform: translateY(-50%); z-index: 6;
            pointer-events: none;
        }

        #dns-search-box:focus-within .dns-key-hint,
        #dns-search-box.has-query .dns-key-hint { display: none !important; }
        /* 沒有搜尋時不顯示空的筆數格，搜尋框右側維持圓角 */
        #dns-search-count:empty { display: none; }
        #dns-search-box:not(.has-query) #dns-search-input {
            border-top-right-radius: var(--bs-border-radius); border-bottom-right-radius: var(--bs-border-radius);
        }

        /* 搜尋結果：鍵盤選到的那一筆 */
        #dns-search-results .dns-result-active { background: #eff6ff; box-shadow: inset 3px 0 0 #2563eb; }

        /* 列表檢視：一校一列，Zone 橫排 */
        .dns-view-list > .row { --bs-gutter-y: .4rem; }
        .dns-view-list .dns-school-card { flex: 0 0 100%; width: 100%; max-width: 100%; contain-intrinsic-size: auto 52px; }
        .dns-view-list .dns-school-card .card-body {
            display: flex !important; flex-wrap: wrap; flex: 1 1 auto; min-width: 0;
            gap: .4rem !important; padding: .4rem .5rem !important;
        }
        .dns-view-list .dns-zone-item { padding: .2rem .5rem; max-width: 100%; }
        .dns-view-list .dns-zone-item .dns-tag { min-width: 0; }
        .dns-view-list .dns-zone-item .bi-chevron-right { display: none; }
        @media (min-width: 768px) {
            .dns-view-list .dns-school-card > .card { flex-direction: row; align-items: center; }
            .dns-view-list .dns-school-card .card-header { flex: 0 0 17rem; width: 17rem; border-bottom: 0; border-radius: .6rem; }
        }
    </style>
    {{-- 快速搜尋視窗 (按 / 開啟) 與 Zone 搜尋規則，管理端各頁共用 --}}
    @include('chcschool.dns_admin_palette')

    <div class="modal dns-admin" id="dnsAdminModal" tabindex="-1" aria-labelledby="dnsAdminModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold" id="dnsAdminModalLabel">
                        DNS 管理員名單
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                
                <div class="modal-body p-3 p-sm-4">
                    <!-- 新增管理員區塊 (表單) -->
                    <div class="card bg-light border-0 mb-4">
                        <div class="card-body">
                            <h6 class="fw-bold mb-3">新增管理員</h6>
                            <form action="{{ route('dns_admin.add') }}" method="POST" class="row g-2 align-items-center">
                                @csrf
                                <div class="col-md-3">
                                    <input type="text" name="code" class="form-control form-control-sm" placeholder="學校代碼或校名" list="dns-school-codes" autocomplete="off" required>
                                    {{-- 輸入代碼或校名都能從清單選，送出的值是代碼 --}}
                                    <datalist id="dns-school-codes">
                                        @foreach($dns_data as $school)
                                            <option value="{{ $school['code'] }}">{{ $school['name'] }}</option>
                                        @endforeach
                                    </datalist>
                                </div>
                                <div class="col-md-4">
                                    <input type="text" name="username" class="form-control form-control-sm" placeholder="帳號" required>
                                </div>
                                <div class="col-md-3">
                                    <input type="text" name="name" class="form-control form-control-sm" placeholder="姓名" required>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold">
                                        新增
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- 名單列表 -->
                    <div class="table-responsive">
                        <table class="table table-hover align-middle border">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col" class="text-center d-none d-sm-table-cell" style="width: 10%;">#</th>
                                    <th scope="col">學校</th>
                                    <th scope="col">帳號</th>
                                    <th scope="col">姓名</th>
                                    <th scope="col" class="text-center">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $schoolNames = array_column($dns_data, 'name', 'code'); @endphp
                                @forelse($admin_list as $index => $admin)
                                    <tr>
                                        <td class="text-center text-muted d-none d-sm-table-cell">{{ $loop->iteration }}</td>
                                        <td>
                                            <span class="badge bg-secondary font-monospace fs-6">{{ $admin['code'] }}</span>
                                            <div class="small text-muted">{{ $schoolNames[$admin['code']] ?? '' }}</div>
                                        </td>
                                        <td class="fw-bold" style="word-break: break-all;">{{ $admin['username'] }}</td>
                                        <td class="fw-bold">{{ $admin['name'] }}</td>
                                        <td class="text-center">
                                            @if(session('dns_username') != $admin['username'] || session('dns_code') != $admin['code'])
                                                <form action="{{ route('dns_admin.delete') }}" method="POST" onsubmit="return confirm('確定要刪除這筆管理員資料嗎？');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="code" value="{{ $admin['code'] }}">
                                                    <input type="hidden" name="username" value="{{ $admin['username'] }}">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill">
                                                        刪除
                                                    </button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">目前沒有任何管理員資料</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">關閉</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const filterButtons = document.querySelectorAll('#dns-filter-buttons button');
            const dnsItems = document.querySelectorAll('.dns-zone-item');
            const schoolCards = document.querySelectorAll('.dns-school-card');
            const noDataAlert = document.getElementById('no-dns-data');
            const searchInput = document.getElementById('dns-search-input');
            const searchCount = document.getElementById('dns-search-count');

            const searchBox = document.getElementById('dns-search-box');
            const searchResults = document.getElementById('dns-search-results');
            const MAX_RESULTS = 50;
            const STORAGE_KEY = 'dns_admin_search';

            const pager = document.getElementById('dns-pager');
            const pageInfo = document.getElementById('dns-page-info');
            const pageList = document.getElementById('dns-page-list');
            const pageSize = document.getElementById('dns-page-size');

            let currentFilter = 'all';
            let currentPage = 1;
            let matchedCards = [];
            let activeIndex = -1; // 搜尋結果中鍵盤選到第幾筆，-1 表示還沒選

            // ---- 檢視方式：卡片 / 列表，記在這台瀏覽器 ----
            const cardContainer = document.getElementById('dns-card-container');
            const viewButtons = document.querySelectorAll('#dns-view-toggle button');
            const VIEW_KEY = 'dns_admin_view';

            function setView(view) {
                cardContainer.classList.toggle('dns-view-list', view === 'list');
                viewButtons.forEach(button => {
                    const on = button.dataset.view === view;
                    button.classList.toggle('active', on);
                    button.setAttribute('aria-pressed', on);
                });
                try { localStorage.setItem(VIEW_KEY, view); } catch (e) {}
            }
            viewButtons.forEach(button => button.addEventListener('click', () => setView(button.dataset.view)));
            let savedView = 'card';
            try { if (localStorage.getItem(VIEW_KEY) === 'list') savedView = 'list'; } catch (e) {}
            setView(savedView);

            // ---- Zone 搜尋規則與「最近開啟」來自共用元件 (dns_admin_palette) ----
            const Z = window.DnsZoneSearch;
            const entryOf = new Map([...dnsItems].map(item => [item, Z.find(item.href)]));

            // ---- 最近開啟的 Zone ----
            const recentBox = document.getElementById('dns-recent');
            const recentClear = document.getElementById('dns-recent-clear');

            function renderRecent() {
                recentBox.querySelectorAll('a').forEach(a => a.remove());
                const list = Z.readRecent();
                list.forEach(entry => {
                    const link = document.createElement('a');
                    link.href = entry.href;
                    link.className = 'dns-zone-tab';
                    link.title = `${entry.label}：${entry.zoneName}`;

                    const tag = document.createElement('span');
                    tag.className = `dns-tag dns-tag-${entry.type}`;
                    tag.textContent = entry.label;

                    const school = document.createElement('span');
                    school.className = 'fw-semibold text-nowrap';
                    school.textContent = entry.schoolName;

                    const zone = document.createElement('span');
                    zone.className = 'font-monospace small text-muted';
                    zone.textContent = entry.zoneName;

                    link.append(tag, school, zone);
                    recentBox.insertBefore(link, recentClear);
                });
                recentBox.classList.toggle('d-none', list.length === 0);
            }

            recentClear.addEventListener('click', () => {
                Z.clearRecent();
                renderRecent();
            });
            // 按上一頁回到這裡時頁面不會重新載入，要再更新一次
            window.addEventListener('pageshow', renderRecent);

            // 要顯示的頁碼：第一頁、最後一頁、目前頁的前後各一頁，中間用 … 代替
            function pageNumbers(total) {
                const pages = [];
                for (let n = 1; n <= total; n++) {
                    if (n === 1 || n === total || Math.abs(n - currentPage) <= 1) {
                        pages.push(n);
                    } else if (pages[pages.length - 1] !== null) {
                        pages.push(null);
                    }
                }
                return pages;
            }

            // 只顯示符合條件的學校中，屬於目前這一頁的卡片
            function renderPage() {
                const size = pageSize.value === 'all' ? Math.max(matchedCards.length, 1) : Number(pageSize.value);
                const totalPages = Math.max(1, Math.ceil(matchedCards.length / size));
                currentPage = Math.min(Math.max(1, currentPage), totalPages);
                const start = (currentPage - 1) * size;
                const onPage = new Set(matchedCards.slice(start, start + size));
                schoolCards.forEach(card => card.classList.toggle('d-none', !onPage.has(card)));

                pager.classList.toggle('d-none', matchedCards.length === 0);
                pageInfo.textContent = `第 ${start + 1}–${start + onPage.size} 間，共 ${matchedCards.length} 間`;

                pageList.replaceChildren();
                if (totalPages > 1) {
                    addPageButton('‹', currentPage - 1, currentPage === 1, '上一頁');
                    pageNumbers(totalPages).forEach(n => {
                        n === null ? addPageButton('…', null, true) : addPageButton(String(n), n, false, `第 ${n} 頁`);
                    });
                    addPageButton('›', currentPage + 1, currentPage === totalPages, '下一頁');
                }
                saveState();
            }

            function addPageButton(text, page, disabled, label) {
                const isCurrent = page === currentPage;
                const li = document.createElement('li');
                li.className = 'page-item' + (disabled ? ' disabled' : '') + (isCurrent ? ' active' : '');
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'page-link';
                button.textContent = text;
                button.disabled = disabled;
                if (label) button.setAttribute('aria-label', label);
                if (isCurrent) button.setAttribute('aria-current', 'page');
                button.addEventListener('click', () => {
                    currentPage = page;
                    renderPage();
                    document.getElementById('dns-card-container').scrollIntoView();
                });
                li.appendChild(button);
                pageList.appendChild(li);
            }

            // 記住搜尋條件與頁碼，從 Zone 頁回來時還原
            function saveState() {
                try {
                    sessionStorage.setItem(STORAGE_KEY, JSON.stringify({
                        q: searchInput.value, filter: currentFilter, page: currentPage, size: pageSize.value,
                    }));
                } catch (e) {}
            }

            // 產生搜尋結果下拉清單 (每筆都是可點進去的連結)
            function renderResults(matched, hasKeyword, keywords) {
                searchResults.replaceChildren();
                activeIndex = -1;
                if (!hasKeyword) {
                    searchResults.classList.add('d-none');
                    return;
                }

                if (matched.length === 0) {
                    const empty = document.createElement('div');
                    empty.className = 'list-group-item text-muted text-center';
                    empty.textContent = '找不到符合的資料';
                    searchResults.appendChild(empty);
                }

                matched.slice(0, MAX_RESULTS).forEach(item => {
                    const badge = item.querySelector('.dns-tag');
                    const link = document.createElement('a');
                    link.href = Z.resultHref(entryOf.get(item), keywords);
                    link.className = 'list-group-item list-group-item-action d-flex align-items-center gap-2';

                    const tag = document.createElement('span');
                    tag.className = badge.className;
                    tag.textContent = badge.textContent;

                    const zone = document.createElement('strong');
                    zone.className = 'text-truncate';
                    zone.textContent = item.querySelector('.dns-zone-name').textContent;

                    const school = document.createElement('span');
                    school.className = 'small text-muted ms-auto text-nowrap';
                    school.textContent = item.dataset.school;

                    link.append(tag, zone, school);
                    searchResults.appendChild(link);
                });

                if (matched.length > MAX_RESULTS) {
                    const more = document.createElement('div');
                    more.className = 'list-group-item small text-muted text-center';
                    more.textContent = `還有 ${matched.length - MAX_RESULTS} 筆，請輸入更多關鍵字縮小範圍`;
                    searchResults.appendChild(more);
                }

                // 只有游標在搜尋框時才跳出清單
                searchResults.classList.toggle('d-none', document.activeElement !== searchInput);
            }

            // 同時套用「分類按鈕」與「搜尋關鍵字」
            function applyFilters() {
                const keywords = Z.keywordsOf(searchInput.value);
                let visibleCount = 0;
                const matched = [];

                dnsItems.forEach(item => {
                    let isMatch;
                    if (currentFilter === 'all') {
                        isMatch = true;
                    } else if (currentFilter === 'chcnet') {
                        // 縣網中心條件：代碼為 079998
                        isMatch = (item.getAttribute('data-code') === '079998');
                    } else {
                        isMatch = (item.getAttribute('data-type') === currentFilter);
                    }

                    // 每個關鍵字都要符合
                    if (isMatch && keywords.length > 0) {
                        isMatch = keywords.every(kw => Z.matchKeyword(entryOf.get(item), kw));
                    }

                    item.classList.toggle('d-none', !isMatch);
                    if (isMatch) { visibleCount++; matched.push(item); }
                });

                // 學校卡片內沒有任何符合的 Zone 就整張收起
                matchedCards = [...schoolCards].filter(card => card.querySelector('.dns-zone-item:not(.d-none)') !== null);
                renderPage();

                // 下拉清單裡完全符合的 Zone / 學校排最前面 (卡片本身維持原順序)
                renderResults(Z.sortByRank(matched, keywords, item => entryOf.get(item).tokens), keywords.length > 0, keywords);

                searchBox.classList.toggle('has-query', keywords.length > 0);
                searchCount.textContent = keywords.length > 0 ? `符合 ${matchedCards.length} 校 / ${visibleCount} 個 Zone` : '';
                noDataAlert.textContent = keywords.length > 0
                    ? '找不到符合搜尋條件的資料。'
                    : '該分類下目前沒有任何資料。';
                noDataAlert.classList.toggle('d-none', visibleCount !== 0 || dnsItems.length === 0);
            }

            // 條件改變就回到第 1 頁
            searchInput.addEventListener('input', () => { currentPage = 1; applyFilters(); });
            pageSize.addEventListener('change', () => { currentPage = 1; renderPage(); });
            searchInput.addEventListener('focus', applyFilters);

            // 用上下鍵在搜尋結果中移動，到頭尾會繞回去
            function moveActive(step) {
                const links = [...searchResults.querySelectorAll('a')];
                if (links.length === 0) return;
                searchResults.classList.remove('d-none');
                if (activeIndex < 0) {
                    activeIndex = step > 0 ? 0 : links.length - 1;
                } else {
                    activeIndex = (activeIndex + step + links.length) % links.length;
                }
                links.forEach((link, i) => link.classList.toggle('dns-result-active', i === activeIndex));
                links[activeIndex].scrollIntoView({ block: 'nearest' });
            }

            searchInput.addEventListener('keydown', function (e) {
                // 注音 / 倉頡選字中的按鍵不處理，否則選字的 Enter 會直接跳頁
                if (e.isComposing) return;

                if (e.key === 'Escape') {
                    searchResults.classList.add('d-none');
                } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    moveActive(e.key === 'ArrowDown' ? 1 : -1);
                } else if (e.key === 'Enter') {
                    // Enter 進入選到的那筆；沒選就進第一筆
                    const links = searchResults.querySelectorAll('a');
                    const target = links[activeIndex] || links[0];
                    if (target) {
                        Z.remember(target.href);
                        window.location.href = target.href;
                    }
                }
            });

            // 點搜尋區以外的地方就收起清單
            document.addEventListener('click', function (e) {
                if (!searchBox.contains(e.target)) searchResults.classList.add('d-none');
            });

            filterButtons.forEach(button => {
                button.addEventListener('click', function () {
                    const filter = this.getAttribute('data-filter');
                    currentFilter = filter;
                    currentPage = 1;

                    // 只有選中的那一顆上色
                    filterButtons.forEach(btn => {
                        btn.classList.toggle('active', btn === this);
                        btn.setAttribute('aria-pressed', btn === this);
                    });

                    applyFilters();
                });
            });

            // 還原上次的搜尋條件與頁碼
            let saved = null;
            try {
                saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || 'null');
            } catch (e) {}
            if (saved) {
                searchInput.value = saved.q || '';
                if ([...pageSize.options].some(o => o.value === saved.size)) pageSize.value = saved.size;
                const savedButton = [...filterButtons].find(btn => btn.dataset.filter === saved.filter);
                if (savedButton && saved.filter !== 'all') savedButton.click();
                currentPage = Number(saved.page) || 1;
            }
            applyFilters();
        });
    </script>

@include('chcschool.footer')