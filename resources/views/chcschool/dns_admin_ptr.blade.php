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
                    <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $error }}
                </div>
            @endif

            <div class="card shadow-sm">
                <div class="dns-zone-title d-flex align-items-center gap-2">
                    <i class="bi bi-building fs-4"></i>
                    <h2>{{ $schoolName }}</h2>
                </div>

                <!-- 同校 Zone 切換列 (正解 / IPv4 反解 / IPv6 反解) -->
                @include('chcschool.dns_admin_zone_nav', ['currentZone' => $ptrZoneDomain])

                <!-- 2. 原本的 PTR Zone 資訊與動作按鈕區 -->
                <div class="card-header bg-light d-flex justify-content-between align-items-center py-2">
                    <div class="d-flex align-items-center gap-3">
                        <span class="text-secondary font-weight-bold">
                            PTR Zone: <code class="fs-6 text-dark">{{ $ptrZoneDomain }}</code>
                        </span>
                        <span class="badge bg-light text-secondary border fw-normal">
                            網段: {{ $baseSubnet }}.x / Server: {{ $dnsServer }}
                        </span>
                        <span class="badge bg-light text-secondary border fw-normal">共 {{ count($records) }} 筆紀錄</span>
                    </div>

                    <!-- 頂部按鈕動作區 -->
                    <div class="d-flex align-items-center gap-2">
                        <a href="{{ route('dns_admin') }}" class="btn btn-outline-secondary btn-sm">
                            &larr; 回管理總頁
                        </a>

                        @include('chcschool.dns_admin_history', ['zone' => $ptrZoneDomain])

                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addPtrRecordModal">
                            + 新增 PTR 紀錄
                        </button>
                    </div>
                </div>                
                <div class="card-body p-0">
                    @include('chcschool.dns_admin_table_tools', ['placeholder' => '搜尋 IP、指向域名或備註（可用空白分隔多個關鍵字）'])
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="dns-thead">
                                <tr>
                                    <th class="ps-3" style="width: 180px;">IP 位址 (IP)</th>
                                    <th style="width: 100px;">類型 (Type)</th>
                                    <th style="width: 90px;">TTL</th>
                                    <th>指向域名 (PTR Domain Name)</th>
                                    <th class="text-center" style="width: 150px; min-width: 150px;">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($records as $record)
                                    {{-- 判斷是否有 created_at，若有代表在 3 小時內，套用高亮綠色 --}}
                                    <tr class="record-row {{ !empty($record['created_at']) ? 'table-success' : '' }}">
                                        <td class="ps-3">
                                            <code>{{ $record['ip_full'] }}</code>
                                            @if(!empty($record['created_at']))
                                                <span class="badge bg-success ms-1">新增</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="dns-tag dns-tag-ptr">
                                                {{ $record['type'] }}
                                            </span>
                                        </td>
                                        <td class="dns-ttl" data-sort="{{ $record['ttl'] }}" title="{{ $record['ttl'] }} 秒">{{ \App\Support\DnsRecordRules::ttlLabel($record['ttl']) }}</td>
                                        {{-- 完整顯示指向的完整域名（包含結尾點號） --}}
                                        <td style="word-break: break-all;">
                                            <code>{{ $record['domain'] }}</code>
                                            <!-- 漂亮的備註樣式（有值才顯示） -->
                                            @if(!empty($record['note']))
                                                <div class="small text-muted mt-1 d-flex align-items-center" style="font-size: 0.8rem;">
                                                    <i class="bi bi-chat-left-text me-1 text-secondary"></i>
                                                    <span>{{ $record['note'] }}</span>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                <!-- 測試按鈕 -->
                                                <button type="button" 
                                                        class="btn btn-outline-secondary btn-sm text-nowrap btn-test-dns"
                                                        data-ip="{{ $record['ip_full'] }}"
                                                        data-type="PTR">
                                                    測試
                                                </button>

                                                <!-- 刪除表單按鈕 -->
                                                <form action="{{ route('dns_admin.ptr.destroy') }}" method="POST" onsubmit="return confirm('確定要刪除 {{ $record['ip_full'] }} 的反解紀錄嗎？');">
                                                    @csrf
                                                    @method('DELETE')
                                                    
                                                    <input type="hidden" name="network_subnet" value="{{ $networkSubnet }}">
                                                    <input type="hidden" name="ip_last" value="{{ $record['ip_last'] }}">
                                                    <input type="hidden" name="domain" value="{{ $record['domain'] }}">

                                                    <button type="submit" class="btn btn-outline-danger btn-sm text-nowrap">刪除</button>
                                                </form>
                                            </div>
                                        </td>                               
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center py-4 text-muted">
                                            目前沒有找到任何 PTR 反解紀錄，或 DNS 伺服器未開放 AXFR 區域轉移。
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- 新增 PTR 紀錄浮動 Modal 視窗 -->
        <div class="modal fade" id="addPtrRecordModal" tabindex="-1" aria-labelledby="addPtrRecordModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title" id="addPtrRecordModalLabel">新增 PTR 反解記錄</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form action="{{ route('dns_admin.ptr.store') }}" method="POST">
                        @csrf
                        <input type="hidden" name="network_subnet" value="{{ $networkSubnet }}">

                        <div class="modal-body">
                            <!-- IP 最後一碼 -->
                            <div class="mb-3">
                                <label for="ip_last" class="form-label font-weight-bold">IP 位址 (IP Last Octet)</label>
                                <div class="input-group">
                                    <span class="input-group-text">{{ $baseSubnet }}.</span>
                                    <input type="number" class="form-control" id="ip_last" name="ip_last" placeholder="例如: 10" min="1" max="254" required>
                                </div>
                                <div class="form-text">只需填寫 IP 最後一碼數字（例如：填入 <code>10</code> 代表 <code>{{ $baseSubnet }}.10</code>）</div>
                            </div>

                            <!-- 快取時間 (TTL) -->
                            <div class="mb-3">
                                <label for="ttl_option" class="form-label font-weight-bold">快取時間 (TTL)</label>
                                <select class="form-select" id="ttl_option" name="ttl_option" required>
                                    <option value="1s">1 秒</option>
                                    <option value="1h">1 小時</option>
                                    <option value="3h">3 小時</option>
                                    <option value="6h">6 小時</option>
                                    <option value="12h">12 小時</option>
                                    <option value="1d" selected>1 天 (預設)</option>
                                    <option value="1w">1 週</option>
                                    <option value="1m">1 個月 (30天)</option>
                                </select>
                            </div>

                            <!-- 指向完整域名 -->
                            <div class="mb-3">
                                <label for="domain" class="form-label font-weight-bold">指向域名 (PTR Domain Name)</label>
                                <input type="text" class="form-control" id="domain" name="domain" placeholder="例如: pc1.chc.edu.tw." required>
                                <div class="form-text">請輸入完整 FQDN 域名，末端建議加上點號（例如：<code>pc1.chc.edu.tw.</code>）</div>
                            </div>
                            <!-- 備註 (選填) -->
                            <div class="mb-3">
                                <label for="note" class="form-label font-weight-bold">備註 (Note)</label>
                                <input type="text" class="form-control" id="note" name="note">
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
                        <h5 class="modal-title" id="testModalTitle">PTR 反解測試</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <!-- 載入中動畫 -->
                        <div id="testLoading" class="text-center py-3">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2 text-muted mb-0">正在向 DNS 伺服器發送反解查詢...</p>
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
                        const ip   = this.getAttribute('data-ip');
                        const type = this.getAttribute('data-type');

                        // 初始化 Modal 狀態 (顯示 Loading)
                        modalHeader.className = 'modal-header bg-primary text-white';
                        modalTitle.textContent = `反解測試中：${ip}`;
                        loadingDiv.style.display = 'block';
                        bodyDiv.style.display = 'none';
                        testModal.show();

                        // 發送 AJAX POST 請求到 dns.check (傳送 IP 與 PTR 類型)
                        fetch("{{ route('dns_admin.check') }}", {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({ name: ip, type: type })
                        })
                        .then(async response => {
                            const contentType = response.headers.get("content-type");
                            if (contentType && contentType.indexOf("application/json") !== -1) {
                                return response.json();
                            } else {
                                const text = await response.text();
                                throw new Error(`伺服器回應異常 (HTTP ${response.status})。`);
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