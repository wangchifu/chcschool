{{--
    刪除確認視窗：送出刪除前列出這一筆的名稱、類型、記錄值與備註，避免同名多筆時刪錯。
    管理端與各校端共用，不依賴其他樣式檔。每頁引入一次即可。
    用法：刪除表單加上 class="dns-delete-form" 與 data-name / data-type / data-value / data-note
          (data-full 選填：完整名稱)。
    參數：$zone 目前的 Zone 名稱 (顯示用)
--}}
<div class="modal" id="dnsDeleteModal" data-zone="{{ $zone ?? '' }}" tabindex="-1" aria-labelledby="dnsDeleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="dnsDeleteModalLabel">確認刪除這筆記錄？</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="關閉"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning py-2 small d-none" id="dnsDeleteWarning" role="alert"></div>
                <div class="alert alert-info py-2 small d-none" id="dnsDeleteSiblings"></div>
                <table class="table table-sm table-borderless align-top mb-0">
                    <tbody>
                        <tr><th class="text-muted fw-normal text-nowrap" style="width: 5.5em;">Zone</th><td style="word-break: break-all;">{{ $zone ?? '' }}</td></tr>
                        <tr>
                            <th class="text-muted fw-normal text-nowrap">名稱</th>
                            <td style="word-break: break-all;">
                                <strong class="font-monospace" id="dnsDeleteName"></strong>
                                <div class="small text-muted font-monospace" id="dnsDeleteFull"></div>
                            </td>
                        </tr>
                        <tr><th class="text-muted fw-normal text-nowrap">類型</th><td><span class="badge bg-secondary" id="dnsDeleteType"></span></td></tr>
                        <tr>
                            <th class="text-muted fw-normal text-nowrap">記錄值</th>
                            <td><div class="font-monospace bg-light border rounded px-2 py-1" id="dnsDeleteValue" style="word-break: break-all; white-space: pre-wrap; max-height: 9rem; overflow-y: auto;"></div></td>
                        </tr>
                        <tr id="dnsDeleteNoteRow"><th class="text-muted fw-normal text-nowrap">備註</th><td id="dnsDeleteNote" style="word-break: break-all;"></td></tr>
                    </tbody>
                </table>
                {{-- 影響較大的記錄 (@、*、MX、NS) 要親手輸入名稱才能刪 --}}
                <div class="mt-3 d-none" id="dnsDeleteTypedBox">
                    <label for="dnsDeleteTyped" class="form-label small mb-1">
                        這筆記錄影響較大，請輸入 <code id="dnsDeleteExpected"></code> 才能刪除
                    </label>
                    <input type="text" class="form-control font-monospace" id="dnsDeleteTyped" autocomplete="off" spellcheck="false">
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <span class="small text-muted">刪除後立即生效</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" id="dnsDeleteCancel">取消</button>
                    <button type="button" class="btn btn-danger" id="dnsDeleteConfirm">確認刪除</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const forms = [...document.querySelectorAll('form.dns-delete-form')];
        const modalEl = document.getElementById('dnsDeleteModal');
        const byId = id => document.getElementById(id);
        const confirmButton = byId('dnsDeleteConfirm');
        const typedInput = byId('dnsDeleteTyped');
        const normalize = text => text.trim().toLowerCase().replace(/\.$/, '');
        let pending = null;
        let expected = ''; // 需要輸入的名稱；空字串表示不用輸入

        // 影響範圍較大的記錄，多給一句提醒
        function warningFor(name, type) {
            const warnings = [];
            if (name === '@') warnings.push('這是網域本身 (@) 的記錄，刪除可能影響整個網域的服務。');
            if (name.charAt(0) === '*') warnings.push('這是萬用記錄 (*)，刪除後所有沒有另外設定的名稱都會解析不到。');
            if (type === 'MX') warnings.push('刪除 MX 記錄可能導致這個網域收不到信。');
            if (type === 'NS') warnings.push('刪除 NS 記錄會讓這個子網域的委派失效。');
            return warnings.join('\n');
        }

        forms.forEach(form => form.addEventListener('submit', function (e) {
            e.preventDefault();
            const { name = '', type = '', value = '', note = '', full = '' } = form.dataset;

            // 視窗元件沒載入時退回瀏覽器內建的確認框，內容一樣完整
            if (!window.bootstrap) {
                if (confirm(`確定要刪除這筆記錄嗎？\n\n名稱：${name}\n類型：${type}\n記錄值：${value}`)) form.submit();
                return;
            }

            pending = form;
            byId('dnsDeleteName').textContent = name;
            byId('dnsDeleteFull').textContent = full;
            byId('dnsDeleteType').textContent = type;
            byId('dnsDeleteValue').textContent = value || '（空白）';
            byId('dnsDeleteNote').textContent = note;
            byId('dnsDeleteNoteRow').classList.toggle('d-none', note === '');

            // 同名同類型的筆數
            const same = forms.filter(f => f.dataset.name === name && f.dataset.type === type).length;
            // 沒有記錄值時，後端會把這個名稱、這個類型的記錄全部刪掉
            const wholeSet = value === '';
            const warning = [
                wholeSet ? `這一列沒有記錄值，確認後會刪除「${name}」全部的 ${type} 記錄（頁面上共 ${same} 筆），不是只刪一筆。` : '',
                warningFor(name, type),
            ].filter(Boolean).join('\n');
            byId('dnsDeleteWarning').textContent = warning;
            byId('dnsDeleteWarning').style.whiteSpace = 'pre-line';
            byId('dnsDeleteWarning').classList.toggle('d-none', warning === '');

            // 同名同類型有好幾筆時，講清楚只刪這一筆
            byId('dnsDeleteSiblings').textContent = `「${name}」的 ${type} 記錄共有 ${same} 筆，這次只會刪除下面這一筆，其餘 ${same - 1} 筆不受影響。`;
            byId('dnsDeleteSiblings').classList.toggle('d-none', same < 2 || wholeSet);

            // 有警告的記錄要輸入名稱：@ 太短，改成輸入 Zone 名稱
            expected = warning === '' ? '' : (name === '@' ? (modalEl.dataset.zone || name) : name);
            byId('dnsDeleteExpected').textContent = expected;
            byId('dnsDeleteTypedBox').classList.toggle('d-none', expected === '');
            typedInput.value = '';

            confirmButton.disabled = expected !== '';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }));

        typedInput.addEventListener('input', function () {
            confirmButton.disabled = normalize(typedInput.value) !== normalize(expected);
        });
        typedInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.isComposing && !confirmButton.disabled) confirmButton.click();
        });

        // 一般記錄預設停在「取消」，避免手滑按 Enter 就刪掉；要輸入名稱的則停在輸入框
        modalEl.addEventListener('shown.bs.modal', () => (expected !== '' ? typedInput : byId('dnsDeleteCancel')).focus());
        confirmButton.addEventListener('click', function () {
            if (!pending) return;
            confirmButton.disabled = true; // 避免連點送出兩次
            pending.submit();
        });
    });
</script>
