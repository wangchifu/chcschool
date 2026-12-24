{{--
    操作結果提示：畫面右上角的浮動訊息。
    成功訊息 6 秒後自動消失；錯誤訊息保留到手動關閉，避免來不及看。
    來源：session('success')、session('error')，以及表單驗證失敗的 $errors。
--}}
@php
    $flashErrors = [];
    if (session('error')) {
        $flashErrors[] = session('error');
    }
    if (isset($errors) && $errors->any()) {
        $flashErrors = array_merge($flashErrors, $errors->all());
    }
@endphp

@if(session('success') || $flashErrors)
    <div class="dns-toasts" aria-live="polite">
        @if(session('success'))
            <div class="dns-toast dns-toast-success" role="status" data-autohide="6000">
                <i class="bi bi-check-circle-fill"></i>
                <div class="dns-toast-body">{{ session('success') }}</div>
                <button type="button" class="btn-close" aria-label="關閉"></button>
            </div>
        @endif
        @foreach($flashErrors as $message)
            <div class="dns-toast dns-toast-error" role="alert">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <div class="dns-toast-body">{{ $message }}</div>
                <button type="button" class="btn-close" aria-label="關閉"></button>
            </div>
        @endforeach
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.dns-toast').forEach(toast => {
                const close = () => toast.remove();
                toast.querySelector('.btn-close').addEventListener('click', close);
                if (toast.dataset.autohide) {
                    setTimeout(close, Number(toast.dataset.autohide));
                }
            });
        });
    </script>
@endif
