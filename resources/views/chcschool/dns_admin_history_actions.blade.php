{{--
    最近異動裡每一筆的動作按鈕：測試 (向 DNS 查這筆記錄現在解析得到什麼)、刪除 (只有「新增」的紀錄才有)。
    參數：$entry 一筆異動紀錄；$kind 頁面種類 forward / ptr / ptr6；$zone 目前的 Zone 名稱。
    測試沿用該頁原本的測試視窗 (.btn-test-dns)；刪除由 dns_admin_history 裡的 JS 對回表格上那一筆的刪除表單，
    走同一個確認視窗，後端沒有另外的刪除入口。
--}}
@php
    $entryName = $entry['name'] ?? '';
    $entryType = $entry['type'] ?? '';
@endphp
<span class="dns-history-actions">
    @if($kind === 'forward')
        <button type="button" class="btn btn-outline-secondary btn-sm btn-test-dns"
                data-name="{{ $entryName }}" data-type="{{ $entryType }}" data-zone-domain="{{ $zone }}">測試</button>
    @elseif($kind === 'ptr')
        <button type="button" class="btn btn-outline-secondary btn-sm btn-test-dns"
                data-ip="{{ $entryName }}" data-type="PTR">測試</button>
    @else
        <button type="button" class="btn btn-outline-secondary btn-sm btn-test-dns"
                data-name="{{ $entryName }}" data-type="PTR6">測試</button>
    @endif
    @if(($entry['action'] ?? '') === 'add')
        <button type="button" class="btn btn-outline-danger btn-sm dns-history-delete-btn"
                data-name="{{ $entryName }}" data-type="{{ $entryType }}" data-value="{{ $entry['value'] ?? '' }}">刪除</button>
    @endif
</span>
