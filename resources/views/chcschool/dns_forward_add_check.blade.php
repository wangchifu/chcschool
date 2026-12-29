{{--
    正解「新增紀錄」視窗 (#addRecordModal) 的瀏覽器端檢查，管理端與各校端共用：
    依記錄類型切換範例與說明、送出前檢查名稱與記錄值的格式、新增失敗被退回時重新打開視窗。
    伺服器端 (DnsRecordRules::check) 仍會完整檢查一次。
--}}
<script>
    // 新增視窗：依記錄類型切換提示，送出前先做基本格式檢查 (伺服器端仍會完整檢查一次)
    document.addEventListener('DOMContentLoaded', function () {
        const form       = document.querySelector('#addRecordModal form');
        const nameInput  = form.querySelector('#name');
        const typeSelect = form.querySelector('#type');
        const valueInput = form.querySelector('#value');
        const valueHelp  = form.querySelector('#value-help'); // 沒有這個元素的頁面就不顯示說明

        const host = '[a-z0-9_]([a-z0-9_-]*[a-z0-9_])?';
        const fqdn = new RegExp(`^${host}(\\.${host})+\\.*$`, 'i');   // 至少兩段，結尾的點可有可無
        const ipv4 = /^(25[0-5]|2[0-4]\d|1?\d?\d)(\.(25[0-5]|2[0-4]\d|1?\d?\d)){3}$/;

        const types = {
            A:     { example: '163.23.200.10', help: 'IPv4 位址',
                     test: v => ipv4.test(v), error: 'A 記錄的值必須是 IPv4 位址，例如 163.23.200.10' },
            AAAA:  { example: '2001:288:5400::1', help: 'IPv6 位址',
                     test: v => v.includes(':') && /^[0-9a-f:.]+$/i.test(v), error: 'AAAA 記錄的值必須是 IPv6 位址，例如 2001:288:5400::1' },
            CNAME: { example: 'ghs.google.com.', help: '完整域名；結尾的點沒打會自動補上',
                     test: v => fqdn.test(v), error: 'CNAME 的值必須是完整域名，例如 ghs.google.com.（不能只填主機名稱）' },
            MX:    { example: '10 mail.example.com.', help: '「優先權 郵件主機」；省略優先權時為 20',
                     test: v => { const m = v.match(/^(?:\d{1,5}\s+)?(\S+)$/); return !!m && fqdn.test(m[1]); },
                     error: 'MX 的值格式為「優先權 郵件主機」，例如 10 mail.example.com.' },
            TXT:   { example: 'v=spf1 include:_spf.google.com ~all', help: '整段文字會存成同一筆，不需要自己加引號',
                     test: v => (v.match(/"/g) || []).length % 2 === 0, error: 'TXT 記錄的雙引號必須成對' },
            SRV:   { example: '0 5 5060 sip.example.com.', help: '「優先權 權重 連接埠 目標主機」',
                     test: v => /^\d{1,5}\s+\d{1,5}\s+\d{1,5}\s+\S+$/.test(v), error: 'SRV 的值格式為「優先權 權重 連接埠 目標主機」' },
            CAA:   { example: '0 issue "letsencrypt.org"', help: '「旗標 標籤 "值"」',
                     test: v => /^\d{1,3}\s+[a-z0-9]+\s+\S.*$/i.test(v), error: 'CAA 的值格式為「旗標 標籤 "值"」，例如 0 issue "letsencrypt.org"' },
        };

        function refreshType() {
            const type = types[typeSelect.value];
            if (!type) return;
            valueInput.placeholder = '例如: ' + type.example;
            if (valueHelp) valueHelp.textContent = type.help;
            checkValue();
        }

        function checkValue() {
            const type = types[typeSelect.value];
            const value = valueInput.value.trim();
            valueInput.setCustomValidity(type && value !== '' && !type.test(value) ? type.error : '');
        }

        function checkName() {
            const name = nameInput.value.trim().toLowerCase();
            const labels = name.split('.').filter((label, i, all) => !(label === '' && i === all.length - 1));
            const valid = name === '@' || labels.every((label, i) =>
                (label === '*' && i === 0) || new RegExp(`^${host}$`, 'i').test(label));
            nameInput.setCustomValidity(name === '' || valid ? '' : '名稱只能使用英數字、連字號 (-) 與底線 (_)，以點分隔；根網域請填 @');
        }

        typeSelect.addEventListener('change', refreshType);
        valueInput.addEventListener('input', checkValue);
        nameInput.addEventListener('input', checkName);
        refreshType();
        checkName(); // 失敗退回時名稱已有內容，載入時就先檢查一次

        // 伺服器退回新增失敗時，重新打開視窗並保留剛才填的內容
        @if((session('error') || $errors->any()) && old('_form') === 'add')
            new bootstrap.Modal(document.getElementById('addRecordModal')).show();
        @endif
    });
</script>
