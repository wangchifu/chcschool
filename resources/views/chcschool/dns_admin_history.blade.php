{{--
    Zone 的異動紀錄：按鈕 + 浮動視窗。放在 Zone 頁右上的按鈕區。
    參數：$zone 目前的 Zone 名稱。需要 $dns_data (用來把學校代碼換成校名)。
    紀錄來源見 App\Support\DnsAuditLog；只有啟用這項功能之後的新增、刪除才會出現。
--}}
@php
    $historyEntries = \App\Support\DnsAuditLog::recent($zone, 50);
    $historySchools = array_column($dns_data ?? [], 'name', 'code');
@endphp

<button type="button" class="btn btn-outline-secondary btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#dnsHistoryModal">
    <i class="bi bi-clock-history me-1"></i>最近異動
    <span class="badge bg-secondary ms-1">{{ count($historyEntries) }}</span>
</button>

<div class="modal fade" id="dnsHistoryModal" tabindex="-1" aria-labelledby="dnsHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="dnsHistoryModalLabel">
                    <i class="bi bi-clock-history me-1"></i>最近異動 <code class="ms-1">{{ $zone }}</code>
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
                                            <div class="small text-muted mt-1">
                                                <i class="bi bi-chat-left-text me-1 text-secondary"></i>{{ $entry['note'] }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="small">
                                        <div class="fw-semibold text-nowrap">{{ ($entry['user'] ?? '') ?: (($entry['username'] ?? '') ?: '不明') }}</div>
                                        <div class="text-muted text-nowrap">
                                            {{ ($entry['side'] ?? '') === 'admin' ? '縣網管理員' : ($historySchools[$entry['code'] ?? ''] ?? ($entry['code'] ?? '')) }}
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
            <div class="modal-footer justify-content-between">
                <span class="small text-muted">最多顯示最近 50 筆，新的在前</span>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">關閉</button>
            </div>
        </div>
    </div>
</div>

<style>
    .dns-history-add    { background: #dcfce7; color: #15803d; }
    .dns-history-delete { background: #fee2e2; color: #b91c1c; }
    /* 視窗內捲動時欄位標題留在上方 */
    .dns-history-table thead th { position: sticky; top: 0; z-index: 1; }
</style>
