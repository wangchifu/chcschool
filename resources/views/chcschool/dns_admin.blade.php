@include('chcschool.header')
    <!-- 上方大橫幅 (Hero Banner) -->
    <header class="hero-header text-center">
        <div class="container">            
            <h1 class="display-4 fw-bold mb-3">DNS管理</h1>
            <p class="lead col-lg-8 mx-auto text-light opacity-75 mb-3">
                所有學校 DNS 網域與反解網段管理列表
            </p>
            
            <!-- Hero Banner 內的動作按鈕區 -->
            <div class="d-flex justify-content-center align-items-center gap-2">
                <button type="button" class="btn btn-warning rounded-pill px-3 py-1 btn-sm fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#dnsAdminModal">
                    <i class="bi bi-gear-fill me-1"></i>DNS 管理員名單
                </button>
            </div>
        </div>
    </header>

    <!-- 主要功能按鈕區域 -->
    <main class="container my-5" style="margin-top: -30px !important;">
        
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

        <!-- 分類切換按鈕區 -->
        <div class="card shadow-sm mb-4">
            <div class="card-body p-2 bg-light rounded">
                <!-- 搜尋框：學校名稱 / 學校代碼 / Domain / 網段 -->
                <div class="position-relative mb-2" id="dns-search-box">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="search" id="dns-search-input" class="form-control" autocomplete="off"
                           placeholder="搜尋學校名稱、代碼、Domain 或 IP（例如：163.23.93、163.23.93.100、2001:288:5860）"
                           aria-label="搜尋學校或 Domain">
                    <span class="input-group-text bg-white text-muted small" id="dns-search-count"></span>
                </div>
                    <!-- 搜尋結果下拉清單：點選即可進入該 Zone -->
                    <div id="dns-search-results" class="list-group position-absolute w-100 shadow d-none"
                         style="z-index: 1050; max-height: 360px; overflow-y: auto;"></div>
                </div>
                <div class="d-flex justify-content-center flex-wrap gap-2" id="dns-filter-buttons">
                    <button type="button" class="btn btn-dark active rounded-pill px-4" data-filter="all">
                        🌐 全部 <span class="badge bg-white text-dark ms-1">{{ $totalAll }}</span>
                    </button>
                    <!-- 💡 新增：縣網中心按鈕 (放全部後面) -->
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-filter="chcnet">
                        🏛️ 縣網中心 <span class="badge bg-secondary ms-1">{{ $totalChcnet }}</span>
                    </button>
                    <button type="button" class="btn btn-outline-primary rounded-pill px-4" data-filter="ipv4">
                        🌐 正解網域 <span class="badge bg-primary ms-1">{{ $totalIpv4 }}</span>
                    </button>
                    <button type="button" class="btn btn-outline-success rounded-pill px-4" data-filter="ipv4_ptr">
                        🔄 IPv4 反解 <span class="badge bg-success ms-1">{{ $totalIpv4Ptr }}</span>
                    </button>
                    <button type="button" class="btn btn-outline-info rounded-pill px-4" data-filter="ipv6_ptr">
                        ⚡ IPv6 反解 <span class="badge bg-info ms-1">{{ $totalIpv6Ptr }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- DNS 資料列表區 (一列兩筆) -->
        <div id="dns-card-container">
            <div class="row g-3">
                @forelse($dns_data as $school)
                    
                    {{-- 1. 正解 Zone (ipv4) --}}
                    @foreach($school['ipv4'] ?? [] as $domain)
                        <div class="col-md-6 dns-card-item" data-type="ipv4" data-code="{{ $school['code'] }}">
                            <a href="{{ route('dns_admin.forward', ['my_zoneDomain' => $domain]) }}" class="card shadow-sm h-100 text-decoration-none dns-clickable-card border-primary-hover">
                                <div class="card-body d-flex justify-content-between align-items-center py-3">
                                    <div class="text-truncate">
                                        <span class="badge bg-primary me-2">正解 Zone</span>
                                        <strong class="fs-6 text-dark" title="{{ $domain }}">{{ $domain }}</strong>
                                        <div class="small text-muted mt-1">{{ $school['name'] }} ({{ $school['code'] }})</div>
                                    </div>
                                    <i class="bi bi-chevron-right text-primary fs-5 ms-2"></i>
                                </div>
                            </a>
                        </div>
                    @endforeach

                    {{-- 2. IPv4 反解 Zone (ipv4_ptr) --}}
                    @foreach($school['ipv4_ptr'] ?? [] as $ptrZone)
                        <div class="col-md-6 dns-card-item" data-type="ipv4_ptr" data-code="{{ $school['code'] }}">
                            <a href="{{ route('dns_admin.ptr', ['networkSubnet' => $ptrZone]) }}" class="card shadow-sm h-100 text-decoration-none dns-clickable-card border-success-hover">
                                <div class="card-body d-flex justify-content-between align-items-center py-3">
                                    <div class="text-truncate">
                                        <span class="badge bg-success me-2">IPv4 反解</span>
                                        <strong class="fs-6 text-dark" title="{{ $ptrZone }}">{{ $ptrZone }}</strong>
                                        <div class="small text-muted mt-1">{{ $school['name'] }} ({{ $school['code'] }})</div>
                                    </div>
                                    <i class="bi bi-chevron-right text-success fs-5 ms-2"></i>
                                </div>
                            </a>
                        </div>
                    @endforeach

                    {{-- 3. IPv6 反解 Zone (ipv6_ptr) --}}
                    @foreach($school['ipv6_ptr'] ?? [] as $ptr6Zone)
                        <div class="col-md-6 dns-card-item" data-type="ipv6_ptr" data-code="{{ $school['code'] }}">
                            <a href="{{ route('dns_admin.ptr6', ['networkSubnet' => $ptr6Zone]) }}" class="card shadow-sm h-100 text-decoration-none dns-clickable-card border-info-hover">
                                <div class="card-body d-flex justify-content-between align-items-center py-3">
                                    <div class="text-truncate">
                                        <span class="badge bg-info me-2">IPv6 反解</span>
                                        <strong class="fs-6 text-dark" title="{{ $ptr6Zone }}">{{ $ptr6Zone }}</strong>
                                        <div class="small text-muted mt-1">{{ $school['name'] }} ({{ $school['code'] }})</div>
                                    </div>
                                    <i class="bi bi-chevron-right text-info fs-5 ms-2"></i>
                                </div>
                            </a>
                        </div>
                    @endforeach

                @empty
                    <div class="col-12">
                        <div class="alert alert-warning text-center py-4 shadow-sm">
                            ⚠️ 目前未找到任何 DNS 設定資料，請確認 <code>privacy/dns_data.csv</code> 檔案內容。
                        </div>
                    </div>
                @endforelse
            </div>

            <!-- 無搜尋結果提示 -->
            <div id="no-dns-data" class="alert alert-secondary text-center py-4 shadow-sm mt-3 d-none">
                📭 該分類下目前沒有任何資料。
            </div>
        </div>

    </main>

    <!-- 浮動視窗 (Modal) -->
    <div class="modal fade" id="dnsAdminModal" tabindex="-1" aria-labelledby="dnsAdminModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold" id="dnsAdminModalLabel">
                        <i class="bi bi-shield-lock-fill me-2"></i>DNS 管理員名單管理 (dns_admin.csv)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                
                <div class="modal-body p-4">
                    <!-- 新增管理員區塊 (表單) -->
                    <div class="card bg-light border-0 mb-4">
                        <div class="card-body">
                            <h6 class="fw-bold mb-3"><i class="bi bi-person-plus-fill me-1"></i>新增管理員</h6>
                            <form action="{{ route('dns_admin.add') }}" method="POST" class="row g-2 align-items-center">
                                @csrf
                                <div class="col-md-3">
                                    <input type="text" name="code" class="form-control form-control-sm" placeholder="學校代碼 (例如: 074628)" required>
                                </div>
                                <div class="col-md-4">
                                    <input type="text" name="username" class="form-control form-control-sm" placeholder="帳號 Username (例如: wangchifu)" required>
                                </div>
                                <div class="col-md-3">
                                    <input type="text" name="name" class="form-control form-control-sm" placeholder="姓名 Name (例如: 王志福)" required>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold">
                                        <i class="bi bi-plus-lg me-1"></i>新增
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
                                    <th scope="col" class="text-center" style="width: 10%;">#</th>
                                    <th scope="col" style="width: 25%;">學校代碼 (Code)</th>
                                    <th scope="col" style="width: 25%;">帳號 (Username)</th>
                                    <th scope="col" style="width: 20%;">姓名 (Name)</th>
                                    <th scope="col" class="text-center" style="width: 20%;">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($admin_list as $index => $admin)
                                    <tr>
                                        <td class="text-center text-muted">{{ $loop->iteration }}</td>
                                        <td><span class="badge bg-secondary font-monospace fs-6">{{ $admin['code'] }}</span></td>
                                        <td class="fw-bold">{{ $admin['username'] }}</td>
                                        <td class="fw-bold">{{ $admin['name'] }}</td>
                                        <td class="text-center">
                                            @if(session('dns_username') != $admin['username'] || session('dns_code') != $admin['code'])
                                                <form action="{{ route('dns_admin.delete') }}" method="POST" onsubmit="return confirm('確定要刪除這筆管理員資料嗎？');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="code" value="{{ $admin['code'] }}">
                                                    <input type="hidden" name="username" value="{{ $admin['username'] }}">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill">
                                                        <i class="bi bi-trash-fill me-1"></i>刪除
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

    <!-- 自訂 Hover 效果與 JS 邏輯 -->
    <style>
        .dns-clickable-card {
            transition: all 0.2s ease-in-out;
            cursor: pointer;
        }
        .dns-clickable-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 .5rem 1rem rgba(0,0,0,.15) !important;
        }
        .border-primary-hover:hover {
            border-color: #0d6efd !important;
        }
        .border-success-hover:hover {
            border-color: #198754 !important;
        }
        .border-info-hover:hover {
            border-color: #0dcaf0 !important;
        }
    </style>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const filterButtons = document.querySelectorAll('#dns-filter-buttons button');
            const dnsItems = document.querySelectorAll('.dns-card-item');
            const noDataAlert = document.getElementById('no-dns-data');
            const searchInput = document.getElementById('dns-search-input');
            const searchCount = document.getElementById('dns-search-count');

            const searchBox = document.getElementById('dns-search-box');
            const searchResults = document.getElementById('dns-search-results');
            const MAX_RESULTS = 50;
            const STORAGE_KEY = 'dns_admin_search';

            let currentFilter = 'all';

            // 產生搜尋結果下拉清單 (每筆都是可點進去的連結)
            function renderResults(matched, hasKeyword) {
                searchResults.replaceChildren();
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
                    const badge = item.querySelector('.badge');
                    const link = document.createElement('a');
                    link.href = item.querySelector('a').href;
                    link.className = 'list-group-item list-group-item-action d-flex align-items-center gap-2';

                    const tag = document.createElement('span');
                    tag.className = badge.className.replace('me-2', '').trim();
                    tag.textContent = badge.textContent;

                    const zone = document.createElement('strong');
                    zone.className = 'text-truncate';
                    zone.textContent = item.querySelector('strong').textContent;

                    const school = document.createElement('span');
                    school.className = 'small text-muted ms-auto text-nowrap';
                    school.textContent = item.querySelector('.small').textContent;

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

            // 反解 Zone 名稱是倒寫的，轉回一般 IP 寫法才能用 IP 搜尋
            // IPv4 例："64-26.93.23.163.in-addr.arpa" -> 163.23.93.64 ~ 163.23.93.127
            function parsePtr4(zone) {
                const text = zone.toLowerCase().replace(/\.$/, '');
                let labels, range = null;
                if (text.endsWith('.in-addr.arpa')) {
                    labels = text.slice(0, -'.in-addr.arpa'.length).split('.').reverse();
                } else {
                    labels = text.split('.'); // 已是一般寫法，例："163.23.200"
                }

                const m = labels[labels.length - 1].match(/^(\d+)[-\/](\d+)$/);
                if (m) {
                    labels.pop();
                    const start = Number(m[1]), n = Number(m[2]);
                    // 25~30 視為遮罩長度 (64-26 = 64/26)，其餘視為起訖範圍 (64-127)
                    range = (n >= 25 && n <= 30) ? [start, start + 2 ** (32 - n) - 1] : [start, n];
                }
                if (!labels.every(l => /^\d+$/.test(l))) return null;
                return { labels, range, readable: labels.join('.') + (range ? `.${range[0]}-${range[1]}` : '') };
            }

            // IPv6 例："0.6.8.5.8.8.2.0.1.0.0.2.ip6.arpa" -> 2001:288:5860
            function parsePtr6(zone) {
                const nibbles = zone.toLowerCase().replace(/\.$/, '').replace(/\.ip6\.arpa$/, '').split('.').reverse().join('');
                if (!/^[0-9a-f]+$/.test(nibbles)) return null;
                const readable = nibbles.match(/.{1,4}/g)
                    .map(g => g.padEnd(4, '0').replace(/^0{1,3}/, '')).join(':');
                return { nibbles, readable };
            }

            // 一般 IPv6 寫法展開成 nibble 字串；格式不符回傳 null
            function ipv6ToNibbles(ip) {
                const halves = ip.split('::');
                if (halves.length > 2) return null;
                const [head, tail] = halves.map(h => h ? h.split(':') : []);
                let groups = head;
                if (tail) {
                    const missing = 8 - head.length - tail.length;
                    if (missing < 0) return null;
                    groups = [...head, ...Array(missing).fill('0'), ...tail];
                }
                if (groups.length > 8 || !groups.every(g => /^[0-9a-f]{1,4}$/.test(g))) return null;
                return groups.map(g => g.padStart(4, '0')).join('');
            }

            // 預先建立每張卡片的搜尋資料 (Domain/網段 + 學校名稱 + 代碼)，轉小寫
            const searchData = new Map();
            dnsItems.forEach(item => {
                const type = item.getAttribute('data-type');
                const zone = item.querySelector('strong').textContent.trim();
                searchData.set(item, {
                    text: item.textContent.replace(/\s+/g, ' ').trim().toLowerCase(),
                    ptr4: type === 'ipv4_ptr' ? parsePtr4(zone) : null,
                    ptr6: type === 'ipv6_ptr' ? parsePtr6(zone) : null,
                });
            });

            // 單一關鍵字是否符合卡片
            function matchKeyword(data, kw) {
                if (data.text.includes(kw)) return true;

                if (data.ptr4) {
                    const { labels, range, readable } = data.ptr4;
                    const ip = kw.split('.');
                    // 完整 IP：判斷是否落在此反解網段內
                    if (ip.length === 4 && ip.every(o => /^\d+$/.test(o) && Number(o) <= 255)) {
                        const last = Number(ip[3]);
                        return labels.every((l, i) => l === ip[i])
                            && (!range || (last >= range[0] && last <= range[1]));
                    }
                    return readable.startsWith(kw);
                }

                if (data.ptr6 && kw.includes(':')) {
                    // 去掉各組前導 0 與結尾冒號後比對前綴
                    const prefix = kw.replace(/:+$/, '').split(':').map(g => g.replace(/^0+(?=.)/, '')).join(':');
                    if (prefix && data.ptr6.readable.startsWith(prefix)) return true;
                    // 完整位址：判斷是否落在此反解網段內
                    const nibbles = ipv6ToNibbles(kw);
                    return nibbles !== null && nibbles.startsWith(data.ptr6.nibbles);
                }

                return false;
            }

            // 同時套用「分類按鈕」與「搜尋關鍵字」
            function applyFilters() {
                const keywords = searchInput.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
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
                        isMatch = keywords.every(kw => matchKeyword(searchData.get(item), kw));
                    }

                    item.style.display = isMatch ? 'block' : 'none';
                    if (isMatch) { visibleCount++; matched.push(item); }
                });

                renderResults(matched, keywords.length > 0);

                // 記住搜尋條件，從 Zone 頁回來時還原
                try {
                    sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ q: searchInput.value, filter: currentFilter }));
                } catch (e) {}

                searchCount.textContent = keywords.length > 0 ? `符合 ${visibleCount} 筆` : '';
                noDataAlert.textContent = keywords.length > 0
                    ? '📭 找不到符合搜尋條件的資料。'
                    : '📭 該分類下目前沒有任何資料。';
                noDataAlert.classList.toggle('d-none', visibleCount !== 0 || dnsItems.length === 0);
            }

            searchInput.addEventListener('input', applyFilters);
            searchInput.addEventListener('focus', applyFilters);

            searchInput.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    searchResults.classList.add('d-none');
                } else if (e.key === 'Enter') {
                    // Enter 直接進入第一筆結果
                    const first = searchResults.querySelector('a');
                    if (first) window.location.href = first.href;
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

                    // 切換 Active 樣式
                    filterButtons.forEach(btn => {
                        btn.classList.remove('active');
                        if(btn.dataset.filter === 'all') btn.className = 'btn btn-outline-dark rounded-pill px-4';
                        if(btn.dataset.filter === 'chcnet') btn.className = 'btn btn-outline-secondary rounded-pill px-4';
                        if(btn.dataset.filter === 'ipv4') btn.className = 'btn btn-outline-primary rounded-pill px-4';
                        if(btn.dataset.filter === 'ipv4_ptr') btn.className = 'btn btn-outline-success rounded-pill px-4';
                        if(btn.dataset.filter === 'ipv6_ptr') btn.className = 'btn btn-outline-info rounded-pill px-4';
                    });

                    this.classList.add('active');
                    if(filter === 'all') this.className = 'btn btn-dark active rounded-pill px-4';
                    if(filter === 'chcnet') this.className = 'btn btn-secondary active rounded-pill px-4';
                    if(filter === 'ipv4') this.className = 'btn btn-primary active rounded-pill px-4';
                    if(filter === 'ipv4_ptr') this.className = 'btn btn-success active rounded-pill px-4';
                    if(filter === 'ipv6_ptr') this.className = 'btn btn-info active text-white rounded-pill px-4';

                    applyFilters();
                });
            });

            // 還原上次的搜尋條件
            try {
                const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || 'null');
                if (saved) {
                    searchInput.value = saved.q || '';
                    const savedButton = [...filterButtons].find(btn => btn.dataset.filter === saved.filter);
                    if (savedButton && saved.filter !== 'all') {
                        savedButton.click();
                    } else {
                        applyFilters();
                    }
                }
            } catch (e) {}
        });
    </script>

@include('chcschool.footer')