{{--
    Zone 頁右側的「最近異動」欄，只在寬螢幕 (xl 以上) 顯示；較窄時改用 dns_admin_history 的按鈕與視窗。
    參數：$zone 目前的 Zone 名稱；$kind 頁面種類 forward / ptr / ptr6。需要 $dns_data (把學校代碼換成校名)。
--}}
@php
    $panelEntries = array_slice(\App\Support\DnsAuditLog::recent($zone, 50), 0, 15);
    $panelSchools = array_column($dns_data ?? [], 'name', 'code');
@endphp
<aside class="card shadow-sm dns-history-panel" aria-label="最近異動">
    <div class="card-header bg-white d-flex align-items-center justify-content-between py-2">
        <strong>最近異動</strong>
        @if(count($panelEntries) > 0)
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-bs-toggle="modal" data-bs-target="#dnsHistoryModal">看全部</button>
        @endif
    </div>
    @if(count($panelEntries) === 0)
        <p class="text-muted small text-center px-3 py-4 mb-0">
            這個 Zone 還沒有異動紀錄。<br>之後的新增與刪除會列在這裡。
        </p>
    @else
        <ol class="list-unstyled mb-0">
            @foreach($panelEntries as $entry)
                @php
                    $isAdd = ($entry['action'] ?? '') === 'add';
                    $who   = ($entry['user'] ?? '') ?: (($entry['username'] ?? '') ?: '不明');
                    $from  = ($entry['side'] ?? '') === 'admin' ? '縣網管理員' : ($panelSchools[$entry['code'] ?? ''] ?? ($entry['code'] ?? ''));
                @endphp
                <li class="dns-history-item">
                    <div class="d-flex align-items-center gap-2">
                        <span class="dns-tag {{ $isAdd ? 'dns-history-add' : 'dns-history-delete' }}">{{ $isAdd ? '新增' : '刪除' }}</span>
                        <strong class="font-monospace text-truncate" title="{{ $entry['name'] ?? '' }}">{{ $entry['name'] ?? '' }}</strong>
                        <span class="dns-tag dns-tag-{{ strtolower($entry['type'] ?? '') }} ms-auto">{{ $entry['type'] ?? '' }}</span>
                    </div>
                    <div class="dns-history-value font-monospace" title="{{ $entry['value'] ?? '' }}">{{ $entry['value'] ?? '' }}</div>
                    <div class="dns-history-meta" title="{{ $entry['time'] ?? '' }}">
                        {{ substr($entry['time'] ?? '', 5, 11) }}．{{ $who }}@if($from !== '')（{{ $from }}）@endif
                    </div>
                    {{-- 動作另起一列，不和時間、操作者擠在一起 --}}
                    <div class="mt-1 text-end">
                        @include('chcschool.dns_admin_history_actions', ['entry' => $entry, 'kind' => $kind, 'zone' => $zone])
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</aside>
