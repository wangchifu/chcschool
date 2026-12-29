@include('chcschool.header')
@include('chcschool.dns_admin_style')        
    <!-- 主要功能按鈕區域 -->
    <main class="container my-4 dns-admin">
        <div class="container mb-5">
            {{-- 操作結果 (成功 / 失敗) 以右上角浮動訊息顯示 --}}
            @include('chcschool.dns_admin_flash')

            {{-- 頁面本身的狀態 (例如抓不到 Zone 記錄) 留在原位，不會自動消失 --}}
            @if($error)
                <div class="alert alert-danger" role="alert">
                    {{ $error }}
                </div>
            @endif

            {{-- 寬螢幕：左邊記錄表格，右邊最近異動 --}}
            <div class="row g-3 align-items-start">
            <div class="col-xl-9">
            <div class="card shadow-sm">
                <div class="dns-zone-title d-flex align-items-center gap-2">
                                        <h2>{{ $schoolName }}</h2>
                    {{-- 開啟快速搜尋視窗 (同按 /) --}}
                    <button type="button" class="btn btn-sm btn-outline-secondary ms-auto text-nowrap" data-dns-palette-open title="搜尋這個 Zone 的記錄，或跳到其他學校">
                        搜尋 <kbd class="dns-key ms-1 d-none d-md-inline-block">/</kbd>
                    </button>
                </div>

                <!-- 同校 Zone 切換列 (正解 / IPv4 反解 / IPv6 反解) -->
                @include('chcschool.dns_admin_zone_nav', ['currentZone' => $zoneDomain])

                <!-- 2. 原本的 Zone 資訊與動作按鈕區 (標題改為小字/副標樣式) -->
                <div class="card-header bg-light d-flex justify-content-between align-items-center py-2">
                    <div class="d-flex align-items-center gap-3">
                        <span class="text-secondary font-weight-bold">
                            Zone: <code class="fs-6 text-dark">{{ $zoneDomain }}</code>
                        </span>
                        <span class="badge bg-light text-secondary border fw-normal">
                            Server: {{ $dnsServer }}
                        </span>
                        <span class="badge bg-light text-secondary border fw-normal">共 {{ count($records) }} 筆記錄</span>
                    </div>

                    <!-- 頂部按鈕動作區 -->
                    <div class="d-flex align-items-center gap-2">
                        <a href="{{ route('dns_admin') }}" class="btn btn-outline-secondary btn-sm">
                            &larr; 回管理總頁
                        </a>
                        @include('chcschool.dns_admin_history', ['zone' => $zoneDomain, 'kind' => 'forward'])

                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addRecordModal">
                            + 新增紀錄
                        </button>
                    </div>
                </div>                
                <div class="card-body p-0">
                    @include('chcschool.dns_admin_table_tools', [
                        'withType'    => true,
                        'placeholder' => '搜尋域名、類型、記錄值或備註（可用空白分隔多個關鍵字，例如：www A）',
                    ])
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="dns-thead">
                                <tr>
                                    <th class="ps-3" style="min-width: 150px;">域名 (Name)</th>
                                    <th style="width: 100px;">類型 (Type)</th>
                                    <th style="width: 90px;">TTL</th>
                                    <th>記錄值 (Value / IP)</th>
                                    <th class="text-center" style="width: 150px; min-width: 150px;">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($records as $record)
                                    {{-- 判斷是否有 created_at，若有代表在 3 小時內，套用高亮綠色 --}}
                                    <tr class="record-row {{ !empty($record['created_at']) ? 'table-success' : '' }}">
                                        <td class="ps-3">
                                            <code>{{ $record['name'] }}</code>
                                            @if(!empty($record['created_at']))
                                                <span class="badge bg-success ms-1">新增</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="dns-tag dns-tag-{{ strtolower($record['type']) }}">
                                                {{ $record['type'] }}
                                            </span>
                                        </td>
                                        <td class="dns-ttl" data-sort="{{ $record['ttl'] }}" title="{{ $record['ttl'] }} 秒">{{ \App\Support\DnsRecordRules::ttlLabel($record['ttl']) }}</td>
                                        {{-- 💡 完整顯示資料庫/DNS 查出來的 value（包含結尾點號） --}}
                                        <td style="word-break: break-all;">
                                            <code>{{ $record['value'] }}</code>
                                            <!-- 漂亮的備註樣式（有值才顯示） -->
                                            @if(!empty($record['note']))
                                                <div class="dns-note">
                                                    <span>{{ $record['note'] }}</span>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                <!-- 測試按鈕 -->
                                                <button type="button" 
                                                        class="btn btn-outline-secondary btn-sm text-nowrap btn-test-dns"
                                                        data-name="{{ $record['name'] }}"
                                                        data-type="{{ $record['type'] }}"
                                                        data-zone-domain="{{ $zoneDomain }}"
                                                        >
                                                    測試
                                                </button>

                                                {{-- 💡 判斷：當域名為 @ 且類型為 NS 時，禁止刪除 --}}
                                                @if($record['name'] === '@' && $record['type'] === 'NS')
                                                    <button class="btn btn-light btn-sm text-muted border text-nowrap" disabled title="根網域 NS 記錄保護中，不可刪除">保護</button>
                                                @else
                                                    <!-- 刪除表單按鈕 -->
                                                    <form action="{{ route('dns_admin.destroy') }}" method="POST" class="dns-delete-form" data-name="{{ $record['name'] }}" data-type="{{ $record['type'] }}" data-value="{{ $record['value'] }}" data-note="{{ $record['note'] ?? '' }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        
                                                        <input type="hidden" name="name" value="{{ $record['name'] }}">
                                                        <input type="hidden" name="type" value="{{ $record['type'] }}">
                                                        <input type="hidden" name="value" value="{{ $record['value'] }}">
                                                        <input type="hidden" name="zoneDomain" value="{{ $zoneDomain }}">

                                                        <button type="submit" class="btn btn-outline-danger btn-sm text-nowrap">刪除</button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>                               
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center py-4 text-muted">
                                            目前沒有找到任何紀錄，或 DNS 伺服器未開放 AXFR 區域轉移。
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            </div>
            <div class="col-xl-3 d-none d-xl-block">
                @include('chcschool.dns_admin_history_panel', ['zone' => $zoneDomain, 'kind' => 'forward'])
            </div>
            </div>
        </div>

        <!-- 新增紀錄浮動 Modal 視窗 -->
        <div class="modal fade" id="addRecordModal" tabindex="-1" aria-labelledby="addRecordModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title" id="addRecordModalLabel">新增 DNS 正解記錄</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form action="{{ route('dns_admin.store') }}" method="POST">
                        @csrf
                        {{-- 標記這是新增表單：失敗退回時據此重開視窗 --}}
                        <input type="hidden" name="_form" value="add">
                        <input type="hidden" name="zoneDomain" value="{{ $zoneDomain }}">
                        <div class="modal-body">
                            <!-- 主機名稱 -->
                            <div class="mb-3">
                                <label for="name" class="form-label font-weight-bold">主機名稱 (Name)</label>
                                <div class="input-group">
                                    <input type="text" class="form-control" id="name" name="name" value="{{ old('name') }}" placeholder="例如: pc1" required>
                                    <span class="input-group-text">.{{ $zoneDomain }}</span>
                                </div>
                                <div class="form-text">只需填寫名稱，系統會自動補上 <code>.{{ $zoneDomain }}</code></div>
                            </div>

                            <!-- 記錄類型 -->
                            <div class="mb-3">
                                <label for="type" class="form-label font-weight-bold">記錄類型 (Type)</label>
                                <select class="form-select" id="type" name="type" required>
                                    <option value="A" {{ old('type', 'A') === 'A' ? 'selected' : '' }}>A (IPv4 位址)</option>
                                    <option value="AAAA" {{ old('type', 'A') === 'AAAA' ? 'selected' : '' }}>AAAA (IPv6 位址)</option>
                                    <option value="CNAME" {{ old('type', 'A') === 'CNAME' ? 'selected' : '' }}>CNAME (別名)</option>
                                    <option value="TXT" {{ old('type', 'A') === 'TXT' ? 'selected' : '' }}>TXT (文字記錄)</option>
                                    <option value="MX" {{ old('type', 'A') === 'MX' ? 'selected' : '' }}>MX (郵件伺服器)</option>
                                    <option value="SRV" {{ old('type', 'A') === 'SRV' ? 'selected' : '' }}>SRV (服務紀錄)</option>
                                    <option value="CAA" {{ old('type', 'A') === 'CAA' ? 'selected' : '' }}>CAA (憑證授權)</option>
                                </select>
                            </div>

                            <!-- TTL 選項 -->
                            <div class="mb-3">
                                <label for="ttl_option" class="form-label font-weight-bold">快取時間 (TTL)</label>
                                <select class="form-select" id="ttl_option" name="ttl_option" required>
                                    <option value="1s" {{ old('ttl_option', '1d') === '1s' ? 'selected' : '' }}>1 秒</option>
                                    <option value="1h" {{ old('ttl_option', '1d') === '1h' ? 'selected' : '' }}>1 小時</option>
                                    <option value="3h" {{ old('ttl_option', '1d') === '3h' ? 'selected' : '' }}>3 小時</option>
                                    <option value="6h" {{ old('ttl_option', '1d') === '6h' ? 'selected' : '' }}>6 小時</option>
                                    <option value="12h" {{ old('ttl_option', '1d') === '12h' ? 'selected' : '' }}>12 小時</option>
                                    <option value="1d" {{ old('ttl_option', '1d') === '1d' ? 'selected' : '' }}>1 天 (預設)</option>
                                    <option value="1w" {{ old('ttl_option', '1d') === '1w' ? 'selected' : '' }}>1 週</option>
                                    <option value="1m" {{ old('ttl_option', '1d') === '1m' ? 'selected' : '' }}>1 個月 (30天)</option>
                                </select>
                            </div>

                            <!-- 記錄值 / IP -->
                            <div class="mb-3">
                                <label for="value" class="form-label font-weight-bold">記錄值 (Value / IP)</label>
                                <input type="text" class="form-control" id="value" name="value" value="{{ old('value') }}" placeholder="例如: 163.23.200.10" required>
                                <div class="form-text" id="value-help">IPv4 位址</div>
                            </div>

                            <!-- 備註 (選填) -->
                            <div class="mb-3">
                                <label for="note" class="form-label font-weight-bold">備註 (Note)</label>
                                <input type="text" class="form-control" id="note" name="note" value="{{ old('note') }}" maxlength="255">
                                <div class="form-text">可填寫此筆紀錄的用途說明，方便日後管理</div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                            <button type="submit" class="btn btn-primary">確認新增</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- 測試結果彈跳視窗 (Modal) -->
        <div class="modal fade" id="testResultModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header" id="testModalHeader">
                        <h5 class="modal-title" id="testModalTitle">DNS 解析測試</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <!-- 載入中動畫 -->
                        <div id="testLoading" class="text-center py-3">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2 text-muted mb-0">正在向 DNS 伺服器發送查詢...</p>
                        </div>

                        <!-- 測試結果文字區 -->
                        <div id="testBody" style="display: none;">
                            <pre id="testMessage" class="bg-light p-3 rounded mb-0" style="white-space: pre-wrap; font-family: monospace;"></pre>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">關閉</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bootstrap & JavaScript 邏輯 -->
        {{-- 快速搜尋視窗：按 / 跳到其他學校或 Zone --}}
        @include('chcschool.dns_admin_palette')

        {{-- 刪除確認視窗 --}}
        @include('chcschool.dns_delete_confirm', ['zone' => $zoneDomain])
        {{-- 新增表單防呆：防連點、重複提醒 --}}
        @include('chcschool.dns_add_guard')
        {{-- 新增表單的格式檢查 --}}
        @include('chcschool.dns_forward_add_check')

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const testModalEl = document.getElementById('testResultModal');
                const testModal = new bootstrap.Modal(testModalEl);
                
                const modalHeader = document.getElementById('testModalHeader');
                const modalTitle  = document.getElementById('testModalTitle');
                const loadingDiv  = document.getElementById('testLoading');
                const bodyDiv     = document.getElementById('testBody');
                const messageEl   = document.getElementById('testMessage');

                // 監聽所有測試按鈕點擊事件
                document.querySelectorAll('.btn-test-dns').forEach(button => {
                    button.addEventListener('click', function () {
                        const name = this.getAttribute('data-name');
                        const type = this.getAttribute('data-type');
                        const zoneDomain = this.getAttribute('data-zone-domain');

                        // 初始化 Modal 狀態 (顯示 Loading)
                        modalHeader.className = 'modal-header bg-primary text-white';
                        modalTitle.textContent = `測試中：${name} (${type})`;
                        loadingDiv.style.display = 'block';
                        bodyDiv.style.display = 'none';
                        testModal.show();

                        // 發送 AJAX POST 請求
                        fetch("{{ route('dns_admin.check') }}", {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({ name: name, type: type, zoneDomain: zoneDomain })
                        })
                        .then(async response => {
                            const contentType = response.headers.get("content-type");
                            if (contentType && contentType.indexOf("application/json") !== -1) {
                                return response.json();
                            } else {
                                const text = await response.text();
                                throw new Error(`伺服器回應異常 (HTTP ${response.status})。請確認路由 /dns/check 是否正確。`);
                            }
                        })
                        .then(data => {
                            loadingDiv.style.display = 'none';
                            bodyDiv.style.display = 'block';

                            if (data.success) {
                                modalHeader.className = 'modal-header bg-success text-white';
                                modalTitle.textContent = '✅ ' + data.title;
                            } else {
                                modalHeader.className = 'modal-header bg-danger text-white';
                                modalTitle.textContent = '❌ ' + data.title;
                            }
                            messageEl.textContent = data.message;
                        })
                        .catch(error => {
                            loadingDiv.style.display = 'none';
                            bodyDiv.style.display = 'block';
                            modalHeader.className = 'modal-header bg-warning text-dark';
                            modalTitle.textContent = '⚠️ 請求失敗';
                            messageEl.textContent = error.message;
                        });
                    });
                });
            });
        </script>        
        

    </main>
@include('chcschool.footer')