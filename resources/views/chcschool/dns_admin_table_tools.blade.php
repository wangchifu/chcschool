{{--
    記錄表格工具列：關鍵字搜尋、類型下拉 (選用)、只看最近新增、點欄位標題排序。
    放在記錄表格的 .table-responsive 正上方；表格的資料列需加上 class="record-row"。
    參數：$placeholder 搜尋框提示文字；$withType 是否顯示類型下拉 (預設 false)
--}}
<div class="dns-table-tools p-2 border-bottom bg-white d-flex gap-2">
    <div class="input-group input-group-sm">
        @if($withType ?? false)
            {{-- 選項由下方 JS 依此 Zone 實際有的類型產生 --}}
            <select class="form-select dns-type-filter" style="max-width: 170px;" aria-label="依類型篩選">
                <option value="">全部類型</option>
            </select>
        @endif
        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control dns-record-search" autocomplete="off"
               placeholder="{{ $placeholder ?? '搜尋記錄（可用空白分隔多個關鍵字）' }}" aria-label="搜尋記錄">
        <span class="input-group-text bg-white text-muted dns-record-count"></span>
    </div>
    {{-- 只列出 3 小時內新增的記錄 (表格中綠色、帶「新增」標籤的列)；筆數由下方 JS 填入 --}}
    <button type="button" class="btn btn-sm btn-outline-success text-nowrap dns-recent-filter" aria-pressed="false">
        最近新增
        <span class="badge bg-success ms-1 dns-recent-count">0</span>
    </button>
</div>

<style>
    .dns-record-search { text-overflow: ellipsis; }
    /* 沒有篩選時筆數是空的，不顯示空格子，搜尋框右側維持圓角 */
    .dns-record-count:empty { display: none; }
    .dns-table-tools .input-group:has(.dns-record-count:empty) .dns-record-search {
        border-top-right-radius: var(--bs-border-radius-sm); border-bottom-right-radius: var(--bs-border-radius-sm);
    }
    /* 手機：類型與搜尋一列，「最近新增」另起一列，搜尋框才有足夠寬度 */
    @media (max-width: 575.98px) {
        .dns-table-tools { flex-wrap: wrap; }
        .dns-table-tools .input-group { flex: 1 1 100%; flex-wrap: nowrap; }
        .dns-table-tools .dns-type-filter { flex: 0 0 7.5rem; max-width: none !important; }
    }
    th.dns-sortable { cursor: pointer; user-select: none; white-space: nowrap; }
    th.dns-sortable:hover { color: #0f2043; }
    th.dns-sortable .dns-sort-icon { margin-left: .3rem; font-size: .65em; color: #0f2043; }
</style>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const tools = document.querySelector('.dns-table-tools');
        const table = tools.parentElement.querySelector('table');
        const tbody = table.tBodies[0];
        const searchInput = tools.querySelector('.dns-record-search');
        const searchCount = tools.querySelector('.dns-record-count');
        const typeFilter  = tools.querySelector('.dns-type-filter');
        const recentButton = tools.querySelector('.dns-recent-filter');
        let recentOnly = false;
        const headers     = [...table.tHead.rows[0].cells];
        const dataColumns = headers.length - 1; // 最後一欄是「操作」，不搜尋也不排序
        const typeColumn  = headers.findIndex(th => th.textContent.includes('類型'));

        const cellText = td => td.textContent.replace(/\s+/g, ' ').trim();
        // 欄位名稱去掉括號內的英文，例如「域名 (Name)」->「域名」，手機卡片版面顯示在每格左側
        const labels = headers.map(th => cellText(th).replace(/\s*\(.*\)\s*/, ''));

        const rows = [...tbody.querySelectorAll('tr.record-row')].map(row => {
            const dataCells = [...row.cells].slice(0, dataColumns);
            dataCells.forEach((td, i) => { td.dataset.label = labels[i]; });
            const cells = dataCells.map(cellText);
            return {
                row,
                cells,
                // 排序用的值：有 data-sort (例如 TTL 秒數) 就用它，否則用顯示文字
                sortKeys: dataCells.map((td, i) => td.dataset.sort || cells[i]),
                // 搜尋同時比對顯示文字與 data-sort，輸入 86400 或「1 天」都找得到
                text: dataCells.map((td, i) => `${cells[i]} ${td.dataset.sort || ''}`).join(' ').toLowerCase(),
                type: typeColumn >= 0 ? cells[typeColumn].toLowerCase() : '',
                // 排序用：每一格拆成一段一段，判斷關鍵字是不是剛好等於其中一段
                // (只取每格的主要內容，也就是 <code> 裡的名稱與記錄值；同一格裡的備註不算，免得備註剛好提到同樣的字就排到前面)
                tokens: window.DnsZoneSearch
                    ? window.DnsZoneSearch.tokensOf(dataCells.map((td, i) => { const code = td.querySelector('code'); return code ? code.textContent : cells[i]; }))
                    : null,
                // 3 小時內新增的列，伺服器端會加上 table-success
                recent: row.classList.contains('table-success'),
            };
        });

        // ---- 記錄值：過長的收成一行 (點一下展開)，並加上複製按鈕 ----
        const valueColumn = dataColumns - 1;
        rows.forEach(({ row }) => {
            const cell = row.cells[valueColumn];
            const code = cell.querySelector('code');
            if (!code) return;
            cell.classList.add('dns-value-cell');
            const value = code.textContent.trim();

            if (value.length > 70) {
                code.classList.add('dns-value-clip');
                code.title = '點一下展開 / 收合';
                code.tabIndex = 0;
                const toggle = () => code.classList.toggle('dns-value-open');
                code.addEventListener('click', toggle);
                code.addEventListener('keydown', e => { if (e.key === 'Enter') toggle(); });
            }

            const copy = document.createElement('button');
            copy.type = 'button';
            copy.className = 'dns-copy btn btn-link btn-sm p-0 ms-1';
            copy.title = '複製';
            copy.setAttribute('aria-label', '複製記錄值');
            copy.textContent = '複製';
            copy.addEventListener('click', () => {
                copyText(value).then(() => {
                    copy.textContent = '已複製';
                    setTimeout(() => { copy.textContent = '複製'; }, 1200);
                });
            });
            code.after(copy);
        });

        function copyText(text) {
            if (navigator.clipboard && window.isSecureContext) {
                return navigator.clipboard.writeText(text);
            }
            // 非 HTTPS 環境的後備做法
            const area = document.createElement('textarea');
            area.value = text;
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            area.remove();
            return Promise.resolve();
        }

        // 搜尋無結果時顯示的列
        const emptyRow = tbody.insertRow();
        emptyRow.className = 'd-none';
        const emptyCell = emptyRow.insertCell();
        emptyCell.colSpan = headers.length;
        emptyCell.className = 'text-center py-4 text-muted';
        emptyCell.textContent = '找不到符合搜尋條件的記錄。';

        // ---- 類型下拉：依實際出現的類型建立選項 (附筆數) ----
        const typeNames = new Set(rows.map(r => r.type));
        if (typeFilter) {
            const counts = {};
            rows.forEach(r => { counts[r.type] = (counts[r.type] || 0) + 1; });
            Object.keys(counts).sort().forEach(type => {
                const option = document.createElement('option');
                option.value = type;
                option.textContent = `${type.toUpperCase()} (${counts[type]})`;
                typeFilter.appendChild(option);
            });
            typeFilter.addEventListener('change', applyFilters);
        }

        // ---- 最近新增：按一下只看 3 小時內新增的記錄，再按一下恢復 ----
        const recentTotal = rows.filter(r => r.recent).length;
        recentButton.querySelector('.dns-recent-count').textContent = recentTotal;
        recentButton.disabled = recentTotal === 0;
        recentButton.title = recentTotal === 0 ? '3 小時內沒有新增的記錄' : '只顯示 3 小時內新增的記錄';
        recentButton.addEventListener('click', () => {
            recentOnly = !recentOnly;
            recentButton.classList.toggle('active', recentOnly);
            recentButton.setAttribute('aria-pressed', recentOnly);
            applyFilters();
        });

        // 畫面上目前的排列順序 (搜尋時完全符合的會被移到最上面)
        let shown = rows.slice();

        // ---- 搜尋：同時套用類型下拉、最近新增與關鍵字 ----
        function applyFilters() {
            const selectedType = typeFilter ? typeFilter.value : '';
            const keywords = searchInput.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
            let visible = 0;

            rows.forEach(({ row, text, type, recent }) => {
                // 關鍵字剛好是記錄類型 (a、mx…) 時只比對類型欄，避免 "a" 比中所有記錄
                const match = (!selectedType || type === selectedType)
                    && (!recentOnly || recent)
                    && keywords.every(kw => kw === type || (!typeNames.has(kw) && text.includes(kw)));
                row.classList.toggle('d-none', !match);
                if (match) visible++;
            });

            // 有關鍵字時，完全符合的列移到最上面 (例如搜 163.23.200.8，它排在 163.23.200.81 前面)；
            // 清空關鍵字就回到原本的順序。rows 本身的順序 (欄位排序的結果) 不動，只改畫面上的排列。
            const Z = window.DnsZoneSearch;
            const order = (Z && keywords.length > 0)
                ? Z.sortByRank(rows.filter(r => !r.row.classList.contains('d-none')), keywords, r => r.tokens)
                      .concat(rows.filter(r => r.row.classList.contains('d-none')))
                : rows;
            if (order.some((r, i) => r !== shown[i])) {
                order.forEach(r => tbody.insertBefore(r.row, emptyRow));
                shown = order.slice();
            }

            searchCount.textContent = (selectedType || recentOnly || keywords.length > 0) ? `符合 ${visible} / ${rows.length} 筆` : '';
            emptyRow.classList.toggle('d-none', visible !== 0 || rows.length === 0);
        }
        searchInput.addEventListener('input', applyFilters);

        // 從總頁用完整域名或 IP 搜尋進來時，網址會帶 ?q=，直接篩出那一筆
        const presetQuery = new URLSearchParams(window.location.search).get('q');
        if (presetQuery) {
            searchInput.value = presetQuery;
            applyFilters();
        }

        // ---- 排序：點欄位標題切換 升冪 / 降冪 ----
        if (rows.length > 1) {
            headers.slice(0, dataColumns).forEach((th, column) => {
                th.classList.add('dns-sortable');
                th.tabIndex = 0;
                th.title = '點一下排序';
                // 排序方向：只有排序中的那一欄才顯示 ▲ / ▼
                const icon = document.createElement('span');
                icon.className = 'dns-sort-icon';
                icon.setAttribute('aria-hidden', 'true');
                th.appendChild(icon);

                const sort = () => {
                    const descending = th.getAttribute('aria-sort') === 'ascending';
                    headers.forEach(other => {
                        other.removeAttribute('aria-sort');
                        const otherIcon = other.querySelector('.dns-sort-icon');
                        if (otherIcon) otherIcon.textContent = '';
                    });
                    th.setAttribute('aria-sort', descending ? 'descending' : 'ascending');
                    icon.textContent = descending ? '▼' : '▲';

                    // numeric: 數字段依數值比較，IP 與 TTL 才會排對 (9 在 10 前面)
                    rows.sort((a, b) => a.sortKeys[column].localeCompare(b.sortKeys[column], 'en', { numeric: true, sensitivity: 'base' }));
                    if (descending) rows.reverse();
                    rows.forEach(r => tbody.insertBefore(r.row, emptyRow));
                    shown = rows.slice();
                    applyFilters();
                };
                th.addEventListener('click', sort);
                th.addEventListener('keydown', e => {
                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sort(); }
                });
            });
        }
    });
</script>
