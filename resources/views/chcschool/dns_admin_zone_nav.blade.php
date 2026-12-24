{{-- 同一間學校的 Zone 切換列：正解 / IPv4 反解 / IPv6 反解。需要 $dns_data 與 $currentZone --}}
@php
    $navCurrent = strtolower(rtrim($currentZone ?? '', '.'));
    $navTypes = [
        'ipv4'     => ['label' => '正解',      'color' => 'primary', 'route' => 'dns_admin.forward', 'param' => 'my_zoneDomain'],
        'ipv4_ptr' => ['label' => 'IPv4 反解', 'color' => 'success', 'route' => 'dns_admin.ptr',     'param' => 'networkSubnet'],
        'ipv6_ptr' => ['label' => 'IPv6 反解', 'color' => 'info',    'route' => 'dns_admin.ptr6',    'param' => 'networkSubnet'],
    ];

    // 找出目前這個 Zone 屬於哪一間學校
    $navSchool = null;
    foreach ($dns_data ?? [] as $candidate) {
        foreach (array_keys($navTypes) as $type) {
            foreach ($candidate[$type] ?? [] as $zone) {
                if (strtolower(rtrim($zone, '.')) === $navCurrent) {
                    $navSchool = $candidate;
                    break 3;
                }
            }
        }
    }
@endphp

@if($navSchool)
    <div class="card-header bg-white d-flex align-items-center gap-2 flex-wrap py-2">
        <span class="small text-muted text-nowrap">
            <i class="bi bi-diagram-3 me-1"></i>{{ $navSchool['code'] }} 的 Zone：
        </span>
        @foreach($navTypes as $type => $meta)
            @foreach($navSchool[$type] ?? [] as $zone)
                @php $isCurrent = strtolower(rtrim($zone, '.')) === $navCurrent; @endphp
                <a href="{{ route($meta['route'], [$meta['param'] => $zone]) }}"
                   class="btn btn-sm rounded-pill {{ $isCurrent ? 'btn-' . $meta['color'] . ' fw-bold' : 'btn-outline-' . $meta['color'] }}"
                   @if($isCurrent) aria-current="page" @endif
                   title="{{ $meta['label'] }}：{{ $zone }}">
                    {{ $meta['label'] }} <span class="font-monospace ms-1">{{ $zone }}</span>
                </a>
            @endforeach
        @endforeach
    </div>
@endif
