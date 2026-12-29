{{--
    新增表單的防呆，管理端與各校端共用，每頁引入一次：
    1. 送出後停用按鈕，避免連點送出兩次。
    2. 和頁面上已有的記錄比對：完全相同的記錄直接擋下；同一個 IP 已有反解則先提醒，再按一次才送出。
    已有的記錄取自各列刪除表單的 data-name / data-type / data-value，所以要和 dns_delete_confirm 一起使用。
--}}
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const existing = [...document.querySelectorAll('form.dns-delete-form')].map(form => form.dataset);
        const normalize = text => (text || '').trim().toLowerCase().replace(/\.$/, '');

        document.querySelectorAll('.modal[id^="add"] form').forEach(function (form) {
            const button = form.querySelector('button[type="submit"]');
            const buttonText = button.textContent;
            const field = name => (form.elements[name] ? form.elements[name].value : '');
            let acknowledged = null; // 已提醒過的內容；內容沒變再按一次就放行

            const notice = document.createElement('div');
            notice.className = 'alert py-2 small d-none';
            notice.setAttribute('role', 'alert');
            form.querySelector('.modal-body').prepend(notice);

            function show(message, kind) {
                notice.textContent = message;
                notice.className = `alert alert-${kind} py-2 small`;
                notice.scrollIntoView({ block: 'nearest' });
            }

            // 回傳 null (沒問題)，或 { block: 是否直接擋下, key: 用來判斷內容有沒有變, message }
            function findProblem() {
                const target = normalize(field('domain'));

                if (form.elements['ip_last']) {            // IPv4 反解
                    const last = String(Number(field('ip_last')));
                    const hit = existing.find(r => r.type === 'PTR' && (r.name || '').split('.').pop() === last);
                    if (!hit) return null;
                    return normalize(hit.value) === target
                        ? { block: true, message: `${hit.name} 已經有一筆相同的反解記錄（指向 ${hit.value}），不需要重複新增。` }
                        : { block: false, key: `${last} ${target}`, message: `${hit.name} 已經有反解記錄，指向 ${hit.value}。一個 IP 通常只設一筆反解。` };
                }

                if (form.elements['host_part']) {          // IPv6 反解 (只比對得出寫法相同的)
                    const host = normalize(field('host_part'));
                    const hit = existing.find(r => normalize(r.name) === host || normalize(r.full) === host);
                    if (!hit) return null;
                    return normalize(hit.value) === target
                        ? { block: true, message: `${hit.name} 已經有一筆相同的反解記錄（指向 ${hit.value}），不需要重複新增。` }
                        : { block: false, key: `${host} ${target}`, message: `${hit.name} 已經有反解記錄，指向 ${hit.value}。一個位址通常只設一筆反解。` };
                }

                if (form.elements['zoneDomain'] && form.elements['type']) {   // 正解
                    const zone = normalize(field('zoneDomain'));
                    let name = normalize(field('name'));
                    if (name === zone) name = '@';
                    else if (name.endsWith('.' + zone)) name = name.slice(0, -(zone.length + 1));
                    const type = field('type');
                    const value = normalize(field('value'));
                    const hit = existing.find(r => normalize(r.name) === name && r.type === type && normalize(r.value) === value);
                    return hit ? { block: true, message: `「${hit.name}」已經有一筆相同的 ${type} 記錄（${hit.value}），不需要重複新增。` } : null;
                }
                return null;
            }

            form.addEventListener('input', () => notice.classList.add('d-none'));

            form.addEventListener('submit', function (e) {
                const problem = findProblem();
                if (problem && problem.block) {
                    e.preventDefault();
                    show(problem.message, 'danger');
                    return;
                }
                if (problem && acknowledged !== problem.key) {
                    e.preventDefault();
                    acknowledged = problem.key;
                    show(problem.message + ' 確定仍要新增的話，請再按一次「確認新增」。', 'warning');
                    return;
                }
                // 通過檢查：停用按鈕，避免連點送出兩次
                button.disabled = true;
                button.textContent = '新增中…';
                // 正常情況頁面會跳轉；15 秒後還在這一頁 (斷線等) 就讓按鈕恢復，可以再試一次
                setTimeout(restoreButton, 15000);
            });

            // 按上一頁回來時把按鈕恢復
            function restoreButton() {
                button.disabled = false;
                button.textContent = buttonText;
            }
            window.addEventListener('pageshow', restoreButton);
        });
    });
</script>
