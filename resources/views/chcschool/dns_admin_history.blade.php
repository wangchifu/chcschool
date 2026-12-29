{{--
    Zone 的異動紀錄：按鈕 + 浮動視窗。放在 Zone 頁右上的按鈕區。
    參數：$zone 目前的 Zone 名稱；$kind 頁面種類 forward / ptr / ptr6。需要 $dns_data (用來把學校代碼換成校名)。
    紀錄來源見 App\Support\DnsAuditLog；只有啟用這項功能之後的新增、刪除才會出現。
--}}
@php
    $historyEntries = \App\Support\DnsAuditLog::recent($zone, 50);
    $historySchools = array_column($dns_data ?? [], 'name', 'code');
@endphp

<button type="button" class="btn btn-outline-secondary btn-sm text-nowrap d-xl-none" data-bs-toggle="modal" data-bs-target="#dnsHistoryModal">
    最近異動
    <span class="badge bg-secondary ms-1">{{ count($historyEntries) }}</span>
</button>

<div class="modal fade" id="dnsHistoryModal" tabindex="-1" aria-labelledby="dnsHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="dnsHistoryModalLabel">
                    最近異動 <code class="ms-1">{{ $zone }}</code>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="關閉"></button>
            </div>
            <div class="modal-body p-0">
                @if(count($historyEntries) === 0)
                    <p class="text-center text-muted py-5 mb-0">
                        這個 Zone 還沒有異動紀錄。<br>
                        <span class="small">啟用這項功能之後的新增與刪除才會記錄在這裡。</span>
                    </p>
                @else
                    <table class="table table-hover align-middle mb-0 dns-history-table">
                        <thead class="dns-thead">
                            <tr>
                                <th class="ps-3 text-nowrap">時間</th>
                                <th>動作</th>
                                <th>名稱</th>
                                <th>類型</th>
                                <th>記錄值</th>
                                <th class="text-nowrap">操作者</th>
                                <th class="text-center text-nowrap">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($historyEntries as $entry)
                                @php $isAdd = ($entry['action'] ?? '') === 'add'; @endphp
                                <tr>
                                    <td class="ps-3 text-nowrap small text-muted">{{ $entry['time'] ?? '' }}</td>
                                    <td>
                                        <span class="dns-tag {{ $isAdd ? 'dns-history-add' : 'dns-history-delete' }}">{{ $isAdd ? '新增' : '刪除' }}</span>
                                    </td>
                                    <td style="word-break: break-all;"><code>{{ $entry['name'] ?? '' }}</code></td>
                                    <td>
                                        <span class="dns-tag dns-tag-{{ strtolower($entry['type'] ?? '') }}">{{ $entry['type'] ?? '' }}</span>
                                    </td>
                                    <td style="word-break: break-all;">
                                        <code>{{ $entry['value'] ?? '' }}</code>
                                        @if(!empty($entry['ttl']))
                                            <span class="small text-muted text-nowrap ms-1">TTL {{ \App\Support\DnsRecordRules::ttlLabel($entry['ttl']) }}</span>
                                        @endif
                                        @if(!empty($entry['note']))
                                            <div class="dns-note">
                                                {{ $entry['note'] }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="small">
                                        <div class="fw-semibold text-nowrap">{{ ($entry['user'] ?? '') ?: (($entry['username'] ?? '') ?: '不明') }}</div>
                                        <div class="text-muted text-nowrap">
                                            {{ ($entry['side'] ?? '') === 'admin' ? '縣網管理員' : ($historySchools[$entry['code'] ?? ''] ?? ($entry['code'] ?? '')) }}
                                        </div>
                                    </td>
                                    <td class="text-center text-nowrap">
                                        @include('chcschool.dns_admin_history_actions', ['entry' => $entry, 'kind' => $kind, 'zone' => $zone])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
            <div class="modal-footer justify-content-between">
                <span class="small text-muted">紀錄保留 {{ \App\Support\DnsAuditLog::RETENTION_MONTHS }} 個月，最多顯示最近 50 筆</span>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">關閉</button>
            </div>
        </div>
    </div>
</div>

<style>
    /* 視窗內捲動時欄位標題留在上方 */
    .dns-history-table thead th { position: sticky; top: 0; z-index: 1; }

    /* 手機：六欄擠不下，改成一筆一塊 —— 時間 / 動作＋名稱 / 類型＋記錄值 / 操作者 */
    @media (max-width: 767.98px) {
        .dns-history-table, .dns-history-table tbody { display: block; }
        .dns-history-table thead { display: none; }
        .dns-history-table tr {
            display: grid; grid-template-columns: auto minmax(0, 1fr); gap: .35rem .6rem; align-items: start;
            padding: .75rem 1rem; border-bottom: 1px solid #e5e7eb;
        }
        .dns-history-table td { display: block; padding: 0 !important; border: 0; }
        .dns-history-table td:nth-child(1), .dns-history-table td:nth-child(6), .dns-history-table td:nth-child(7) { grid-column: 1 / -1; text-align: left !important; }
        .dns-history-table td:nth-child(6) > div { display: inline; margin-right: .4rem; }
    }
</style>

<script>
    // 最近異動的「測試」與「刪除」：右側欄和視窗裡的按鈕共用
    document.addEventListener('DOMContentLoaded', function () {
        const historyModal = document.getElementById('dnsHistoryModal');
        const normalize = text => (text || '').trim().toLowerCase().replace(/\.$/, '');

        // 視窗開著時先關掉它，再做後面的事 (避免兩個視窗疊在一起)
        function afterHistoryClosed(action) {
            if (!historyModal.classList.contains('show')) return action();
            historyModal.addEventListener('hidden.bs.modal', action, { once: true });
            bootstrap.Modal.getOrCreateInstance(historyModal).hide();
        }

        // 測試：視窗裡的測試鈕要等視窗關掉後，再交給該頁原本的測試功能
        historyModal.addEventListener('click', function (e) {
            const button = e.target.closest('.btn-test-dns');
            if (!button || button.dataset.replay) return;
            e.stopPropagation();
            afterHistoryClosed(() => {
                button.dataset.replay = '1';
                button.click();
                delete button.dataset.replay;
            });
        }, true);

        // 刪除：對回表格上同一筆記錄的刪除表單，送出時會跳出原本的刪除確認視窗
        const forms = [...document.querySelectorAll('form.dns-delete-form')];
        document.querySelectorAll('.dns-history-delete-btn').forEach(function (button) {
            const { name, type, value } = button.dataset;
            const form = forms.find(f =>
                (normalize(f.dataset.name) === normalize(name) || normalize(f.dataset.full) === normalize(name))
                && (f.dataset.type || '').toUpperCase() === (type || '').toUpperCase()
                && normalize(f.dataset.value) === normalize(value));

            if (!form) {
                // 這筆新增的記錄現在已經不在 Zone 裡 (之後被刪掉或改掉了)
                const gone = document.createElement('span');
                gone.className = 'small text-muted';
                gone.textContent = '已不存在';
                gone.title = '這筆記錄目前不在這個 Zone 裡';
                button.replaceWith(gone);
                return;
            }
            button.addEventListener('click', () => afterHistoryClosed(() =>
                form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))));
        });
    });
</script>
