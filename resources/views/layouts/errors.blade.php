@if($errors->any())
    {{-- 無障礙 4.1.3 修正：加入 role="alert" 與 aria-live="assertive"，讓報讀軟體第一時間主動提醒使用者 --}}
    <div class="alert alert-danger role-alert mb-3" role="alert" aria-live="assertive">
        {{-- 無障礙 HM1130100C 修正：新增結構化小標題 --}}
        <h2 class="h6 font-weight-bold mb-2">
            <i class="fas fa-exclamation-circle" aria-hidden="true"></i> 請修正以下表單輸入錯誤：
        </h2>
        
        <ul class="mb-0 pl-4">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if(session('success'))
    {{-- 無障礙 4.1.3 修正：一般通知使用 role="status" 與 aria-live="polite" 禮貌性報讀 --}}
    <div class="alert alert-success alert-dismissible fade show mb-3" role="status" aria-live="polite">
        {{-- 無障礙 HM1130100C 修正：結構化小標題 --}}
        <h2 class="h6 fw-bold mb-2">
            <i class="fas fa-check-circle me-1" aria-hidden="true"></i> 系統訊息通知：
        </h2>

        @if(is_array(session('success')))
            <ul class="mb-0 ps-4">
                @foreach(session('success') as $msg)
                    <li>{{ $msg }}</li>
                @endforeach
            </ul>
        @else
            <p class="mb-0">{{ session('success') }}</p>
        @endif

        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="關閉訊息"></button>
    </div>
@endif