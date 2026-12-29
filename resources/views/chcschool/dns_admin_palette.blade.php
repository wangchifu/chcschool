{{--
    快速搜尋視窗：管理端每一頁共用 (總頁與三種 Zone 頁)。
    在頁面任何地方按 / 或 Ctrl+K 開啟，打學校名稱、代碼、完整域名或 IP 找到 Zone，Enter 直接進入。
    在 Zone 頁還會同時找「這個 Zone 的記錄」(名稱、類型、記錄值、備註)，選了就捲到那一筆。
    需要 $dns_data (全部學校的 Zone 清單)。
    同時提供 window.DnsZoneSearch 給總頁的搜尋框使用，比對規則只寫在這裡一份。
--}}
@php
    $paletteTypes = [
        'ipv4'     => ['正解',      'dns_admin.forward', 'my_zoneDomain'],
        'ipv4_ptr' => ['IPv4 反解', 'dns_admin.ptr',     'networkSubnet'],
        'ipv6_ptr' => ['IPv6 反解', 'dns_admin.ptr6',    'networkSubnet'],
    ];
    // 每頁都要帶 600 多個 Zone，所以用精簡寫法：學校另列一份，Zone 只記 [類型, 名稱, 第幾間學校]，
    // 網址由各類型的範本在瀏覽器組出來 (組不出相同結果的才另外附上完整網址)
    $paletteKeys    = array_keys($paletteTypes);
    $paletteBases   = [];
    foreach ($paletteTypes as $paletteMeta) {
        $paletteBases[] = route($paletteMeta[1], [$paletteMeta[2] => '__ZONE__']);
    }
    $paletteSchools = [];
    $paletteZones   = [];
    foreach ($dns_data ?? [] as $paletteSchool) {
        $paletteSchools[] = [$paletteSchool['code'], $paletteSchool['name']];
        $paletteIndex = count($paletteSchools) - 1;
        foreach ($paletteKeys as $paletteTypeIndex => $paletteType) {
            $paletteMeta = $paletteTypes[$paletteType];
            foreach ($paletteSchool[$paletteType] ?? [] as $paletteZone) {
                $paletteRow  = [$paletteTypeIndex, $paletteZone, $paletteIndex];
                $paletteHref = route($paletteMeta[1], [$paletteMeta[2] => $paletteZone]);
                if ($paletteHref !== str_replace('__ZONE__', $paletteZone, $paletteBases[$paletteTypeIndex])) {
                    $paletteRow[] = $paletteHref;
                }
                $paletteZones[] = $paletteRow;
            }
        }
    }
    $paletteData = [
        'types'   => array_map(function ($key) use ($paletteTypes) { return [$key, $paletteTypes[$key][0]]; }, $paletteKeys),
        'bases'   => $paletteBases,
        'schools' => $paletteSchools,
        'zones'   => $paletteZones,
    ];
@endphp

<style>
    /* 淡色小鍵帽 */
    .dns-key {
        display: inline-block; min-width: 1.4rem; padding: .05rem .35rem;
        border: 1px solid #d1d5db; border-radius: .3rem;
        background: #f9fafb; color: #6b7280;
        font-size: .75rem; line-height: 1.4; text-align: center;
    }
    #dnsPalette .modal-dialog { max-width: 720px; margin-top: 12vh; }
    #dnsPalette .modal-content { border: 0; border-radius: .75rem; overflow: hidden; box-shadow: 0 20px 50px rgba(15, 32, 67, .35); }
    .dns-palette-search { display: flex; align-items: center; gap: .75rem; padding: .25rem 1.1rem; border-bottom: 1px solid #e5e7eb; }
    .dns-palette-search .bi-search { color: #6b7280; font-size: 1.15rem; }
    #dns-palette-input { flex: 1; min-width: 0; border: 0; outline: 0; padding: .85rem 0; font-size: 1.15rem; background: transparent; }
    #dns-palette-list { max-height: 55vh; overflow-y: auto; }
    .dns-palette-heading { padding: .6rem 1.1rem .25rem; font-size: .75rem; font-weight: 600; color: #6b7280; }
    .dns-palette-empty { padding: 2rem 1.1rem; text-align: center; color: #6b7280; }
    .dns-palette-item {
        display: flex; align-items: center; gap: .75rem; padding: .55rem 1.1rem;
        border-left: 3px solid transparent; color: #1f2937; text-decoration: none;
    }
    .dns-palette-item.active { background: #eff6ff; border-left-color: #2563eb; color: #1e3a8a; }
    .dns-palette-item .dns-tag { min-width: 5.6em; flex-shrink: 0; }
    .dns-palette-item .dns-palette-value { min-width: 0; color: #6b7280; font-size: .85rem; }
    /* 從視窗選了某一筆記錄後，在表格裡短暫框起來 */
    tr.dns-row-flash > td { box-shadow: inset 0 2px 0 #2563eb, inset 0 -2px 0 #2563eb; background: #eff6ff !important; }
    /* 手機：Zone 名稱可換行，學校 / 備註移到第二行；鍵盤提示用不到就收起 */
    @media (max-width: 575.98px) {
        #dnsPalette .modal-dialog { margin-top: .75rem; }
        .dns-palette-item { flex-wrap: wrap; row-gap: .15rem; }
        .dns-palette-item > strong { flex: 1 1 0; min-width: 0; white-space: normal; overflow-wrap: anywhere; }
        .dns-palette-item > strong.text-nowrap { flex: 0 1 auto; }  /* 記錄名稱不撐開，記錄值緊接在後 */
        .dns-palette-item > .ms-auto { flex: 0 0 100%; margin-left: 0 !important; white-space: normal !important; }
        .dns-palette-item > .dns-palette-value { flex: 1 1 0; }
        .dns-palette-footer > span:not(#dns-palette-info) { display: none; }
    }
    .dns-palette-footer { display: flex; flex-wrap: wrap; gap: 1rem; padding: .5rem 1.1rem; border-top: 1px solid #e5e7eb; background: #f9fafb; font-size: .75rem; color: #6b7280; }
</style>

<div class="modal" id="dnsPalette" tabindex="-1" aria-label="快速搜尋" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="dns-palette-search">
                <i class="bi bi-search"></i>
                <input type="text" id="dns-palette-input" autocomplete="off" spellcheck="false"
                       placeholder="搜尋學校名稱、代碼、完整域名或 IP" aria-label="快速搜尋">
                <kbd class="dns-key d-none d-sm-inline-block">Esc</kbd>
                {{-- 手機沒有 Esc 鍵，給一顆關閉鈕 --}}
                <button type="button" class="btn btn-sm btn-light d-sm-none text-nowrap" data-bs-dismiss="modal">關閉</button>
            </div>
            <div id="dns-palette-list"></div>
            <div class="dns-palette-footer">
                <span><kbd class="dns-key">↑</kbd> <kbd class="dns-key">↓</kbd> 選擇</span>
                <span><kbd class="dns-key">Enter</kbd> 進入</span>
                <span><kbd class="dns-key">Esc</kbd> 關閉</span>
                <span class="ms-auto" id="dns-palette-info"></span>
            </div>
        </div>
    </div>
</div>

<script>
    // ---- Zone 搜尋：比對規則與「最近開啟」，總頁的搜尋框與快速搜尋視窗共用 ----
    window.DnsZoneSearch = (function () {
        const RECENT_KEY = 'dns_admin_recent';
        const MAX_RECENT = 6;

        // 反解 Zone 名稱是倒寫的，轉回一般 IP 寫法才能用 IP 搜尋
        // IPv4 例："64-26.93.23.163.in-addr.arpa" -> 163.23.93.64 ~ 163.23.93.127
        function parsePtr4(zone) {
            const text = zone.toLowerCase().replace(/\.$/, '');
            let labels, range = null;
            if (text.endsWith('.in-addr.arpa')) {
                labels = text.slice(0, -'.in-addr.arpa'.length).split('.').reverse();
            } else {
                labels = text.split('.'); // 已是一般寫法，例："163.23.200"
            }

            const m = labels[labels.length - 1].match(/^(\d+)[-\/](\d+)$/);
            if (m) {
                labels.pop();
                const start = Number(m[1]), n = Number(m[2]);
                // 25~30 視為遮罩長度 (64-26 = 64/26)，其餘視為起訖範圍 (64-127)
                range = (n >= 25 && n <= 30) ? [start, start + 2 ** (32 - n) - 1] : [start, n];
            }
            if (!labels.every(l => /^\d+$/.test(l))) return null;
            return { labels, range, readable: labels.join('.') + (range ? `.${range[0]}-${range[1]}` : '') };
        }

        // IPv6 例："0.6.8.5.8.8.2.0.1.0.0.2.ip6.arpa" -> 2001:288:5860
        function parsePtr6(zone) {
            const nibbles = zone.toLowerCase().replace(/\.$/, '').replace(/\.ip6\.arpa$/, '').split('.').reverse().join('');
            if (!/^[0-9a-f]+$/.test(nibbles)) return null;
            const readable = nibbles.match(/.{1,4}/g)
                .map(g => g.padEnd(4, '0').replace(/^0{1,3}/, '')).join(':');
            return { nibbles, readable };
        }

        // 一般 IPv6 寫法展開成 nibble 字串；格式不符回傳 null
        function ipv6ToNibbles(ip) {
            const halves = ip.split('::');
            if (halves.length > 2) return null;
            const [head, tail] = halves.map(h => h ? h.split(':') : []);
            let groups = head;
            if (tail) {
                const missing = 8 - head.length - tail.length;
                if (missing < 0) return null;
                groups = [...head, ...Array(missing).fill('0'), ...tail];
            }
            if (groups.length > 8 || !groups.every(g => /^[0-9a-f]{1,4}$/.test(g))) return null;
            return groups.map(g => g.padStart(4, '0')).join('');
        }

        // ---- 排序用：完全符合的排最前面 ----
        // 把幾個欄位的文字拆成一段一段 (以空白分隔，結尾的點不算)，之後用來判斷關鍵字是不是「剛好等於」其中一段
        function tokensOf(fields) {
            const tokens = new Set();
            fields.forEach(field => String(field || '').toLowerCase().split(/\s+/).forEach(token => {
                if (token) tokens.add(token.replace(/\.$/, ''));
            }));
            return tokens;
        }
        // 分數越小越前面：每個關鍵字「剛好等於某一段」最好，其次是「某一段以它開頭」，再來才是只出現在中間。
        // 例如搜 163.23.200.8 時，163.23.200.8 排在 163.23.200.81 前面。
        function rank(tokens, keywords) {
            let score = 0;
            keywords.forEach(kw => {
                const key = kw.replace(/\.$/, '');
                if (tokens.has(key)) return;
                score += [...tokens].some(token => token.startsWith(key)) ? 1 : 10;
            });
            return score;
        }
        // 依分數排序，同分維持原本的順序
        function sortByRank(list, keywords, tokensFor) {
            if (keywords.length === 0) return list;
            return list.map((item, index) => ({ item, index, score: rank(tokensFor(item), keywords) }))
                .sort((a, b) => a.score - b.score || a.index - b.index)
                .map(entry => entry.item);
        }

        const isIpv4 = kw => { const ip = kw.split('.'); return ip.length === 4 && ip.every(o => /^\d+$/.test(o) && Number(o) <= 255); };

        // 每個 Zone 一筆：type、label (正解 / IPv4 反解 / IPv6 反解)、zoneName、schoolName、code、href，以及比對用的資料
        const data = @json($paletteData);
        const entries = data.zones.map(([typeIndex, zoneName, schoolIndex, href]) => {
            const [type, label] = data.types[typeIndex];
            const [code, schoolName] = data.schools[schoolIndex];
            return {
                type, label, zoneName, schoolName, code,
                school: `${schoolName} (${code})`,
                href: new URL(href || data.bases[typeIndex].replace('__ZONE__', zoneName), window.location.href).href,
                zone: zoneName.toLowerCase().replace(/\.$/, ''),
                // 類型標籤也能搜，例如「正解」「IPv6 反解」
                text: `${zoneName} ${schoolName} (${code}) ${label}`.toLowerCase(),
                tokens: tokensOf([zoneName, schoolName, code]),
                ptr4: type === 'ipv4_ptr' ? parsePtr4(zoneName) : null,
                ptr6: type === 'ipv6_ptr' ? parsePtr6(zoneName) : null,
            };
        });
        // 網址不分大小寫對回 Zone (網址裡的 Zone 名稱可能大小寫不同)
        const byHref = new Map(entries.map(entry => [entry.href.toLowerCase(), entry]));
        const find = href => byHref.get(String(href).split(/[?#]/)[0].toLowerCase()) || null;

        // 完整域名 (FQDN) 屬於哪個正解 Zone：取結尾相符且最長的那個，
        // 例如 www.bcses.chc.edu.tw 屬於 bcses.chc.edu.tw，而不是上層的 chc.edu.tw
        const forwardZones = entries.filter(e => e.type === 'ipv4').map(e => e.zone).sort((a, b) => b.length - a.length);
        const fqdnCache = new Map();
        function zoneOfFqdn(kw) {
            if (!fqdnCache.has(kw)) {
                const name = kw.replace(/\.$/, '');
                fqdnCache.set(kw, forwardZones.find(zone => name === zone || name.endsWith('.' + zone)) || null);
            }
            return fqdnCache.get(kw);
        }

        // 單一關鍵字 (小寫) 是否符合這個 Zone
        function matchKeyword(entry, kw) {
            if (!entry) return false;
            if (entry.text.includes(kw)) return true;
            if (entry.type === 'ipv4' && zoneOfFqdn(kw) === entry.zone) return true;

            if (entry.ptr4) {
                const { labels, range, readable } = entry.ptr4;
                const ip = kw.split('.');
                // 完整 IP：判斷是否落在此反解網段內
                if (isIpv4(kw)) {
                    const last = Number(ip[3]);
                    return labels.every((l, i) => l === ip[i])
                        && (!range || (last >= range[0] && last <= range[1]));
                }
                return readable.startsWith(kw);
            }

            if (entry.ptr6 && kw.includes(':')) {
                // 去掉各組前導 0 與結尾冒號後比對前綴
                const prefix = kw.replace(/:+$/, '').split(':').map(g => g.replace(/^0+(?=.)/, '')).join(':');
                if (prefix && entry.ptr6.readable.startsWith(prefix)) return true;
                // 完整位址：判斷是否落在此反解網段內
                const nibbles = ipv6ToNibbles(kw);
                return nibbles !== null && nibbles.startsWith(entry.ptr6.nibbles);
            }

            return false;
        }

        // 把輸入的文字拆成關鍵字 (小寫，以空白分隔)
        const keywordsOf = text => text.trim().toLowerCase().split(/\s+/).filter(Boolean);

        // 搜尋結果的連結：用 FQDN 或完整 IPv4 找到的，帶著關鍵字進 Zone 頁，直接篩出那一筆記錄
        function resultHref(entry, keywords) {
            let q = null;
            keywords.forEach(kw => {
                if (entry.type === 'ipv4' && zoneOfFqdn(kw) === entry.zone) {
                    // 去掉 Zone，只留主機名稱；關鍵字就是 Zone 本身時不必篩選
                    q = kw.replace(/\.$/, '').slice(0, -(entry.zone.length + 1)) || q;
                } else if (entry.type === 'ipv4_ptr' && isIpv4(kw)) {
                    q = kw;
                }
            });
            return q ? `${entry.href}?q=${encodeURIComponent(q)}` : entry.href;
        }

        // ---- 最近開啟的 Zone：只記網址，記在這台瀏覽器 ----
        function readRecent() {
            try {
                const list = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]');
                return Array.isArray(list) ? list.map(find).filter(Boolean) : [];
            } catch (e) {
                return [];
            }
        }
        function remember(href) {
            const entry = find(href); // 帶著搜尋關鍵字的連結，記的是 Zone 本身
            if (!entry) return;
            const list = [entry, ...readRecent().filter(e => e !== entry)].slice(0, MAX_RECENT).map(e => e.href);
            try { localStorage.setItem(RECENT_KEY, JSON.stringify(list)); } catch (e) {}
        }
        function clearRecent() {
            try { localStorage.removeItem(RECENT_KEY); } catch (e) {}
        }

        return { entries, find, matchKeyword, keywordsOf, resultHref, readRecent, remember, clearRecent, tokensOf, rank, sortByRank, MAX_RESULTS: 50 };
    })();

    // ---- 快速搜尋視窗 ----
    document.addEventListener('DOMContentLoaded', function () {
        const Z = window.DnsZoneSearch;
        const paletteEl = document.getElementById('dnsPalette');
        const paletteInput = document.getElementById('dns-palette-input');
        const paletteList = document.getElementById('dns-palette-list');
        const paletteInfo = document.getElementById('dns-palette-info');
        let paletteIndex = 0;

        // 目前這一頁如果是某個 Zone，記到「最近開啟」；點到其他 Zone 的連結也記
        Z.remember(window.location.href);
        document.addEventListener('click', e => {
            const link = e.target.closest('a[href]');
            if (link) Z.remember(link.href);
        });

        const paletteLinks = () => [...paletteList.querySelectorAll('a')];

        // ---- 這一頁的記錄 (只有 Zone 頁有)：名稱、類型、記錄值、備註 ----
        const MAX_RECORDS = 20;
        const recordSearch = document.querySelector('.dns-record-search');
        const records = [...document.querySelectorAll('tr.record-row')].map(row => {
            const codes = row.querySelectorAll('td code');
            const name  = codes.length ? codes[0].textContent.trim() : '';
            const value = codes.length > 1 ? codes[codes.length - 1].textContent.trim() : '';
            const tag   = row.querySelector('.dns-tag');
            const note  = row.querySelector('.dns-note');
            const type  = tag ? tag.textContent.trim() : '';
            const noteText = note ? note.textContent.trim() : '';
            return { row, name, value, type, tagClass: tag ? tag.className : 'dns-tag', note: noteText,
                     text: `${name} ${type} ${value} ${noteText}`.toLowerCase(),
                     // 排序只看名稱、類型、記錄值；備註裡剛好提到同樣的字不該排到前面
                     tokens: Z.tokensOf([name, type, value]) };
        });
        if (records.length > 0) {
            paletteInput.placeholder = '搜尋這個 Zone 的記錄，或其他學校、完整域名、IP';
        }

        // 選了某一筆記錄：關掉視窗，把表格篩成同樣的關鍵字，捲到那一筆並框起來
        function showRecord(record) {
            bootstrap.Modal.getOrCreateInstance(paletteEl).hide();
            const typeFilter = document.querySelector('.dns-type-filter');
            if (typeFilter && typeFilter.value !== '') {
                typeFilter.value = '';
                typeFilter.dispatchEvent(new Event('change'));
            }
            recordSearch.value = paletteInput.value.trim();
            recordSearch.dispatchEvent(new Event('input'));
            // 關鍵字在表格那邊篩不出這一筆 (例如開著「最近新增」) 就清掉條件，確保看得到
            if (record.row.classList.contains('d-none')) {
                const recentButton = document.querySelector('.dns-recent-filter.active');
                if (recentButton) recentButton.click();
            }
            if (record.row.classList.contains('d-none')) {
                recordSearch.value = '';
                recordSearch.dispatchEvent(new Event('input'));
            }
            record.row.scrollIntoView({ block: 'center' });
            record.row.classList.add('dns-row-flash');
            setTimeout(() => record.row.classList.remove('dns-row-flash'), 2500);
        }

        function setPaletteActive(index) {
            const links = paletteLinks();
            if (links.length === 0) return;
            paletteIndex = (index + links.length) % links.length;
            links.forEach((link, i) => link.classList.toggle('active', i === paletteIndex));
            links[paletteIndex].scrollIntoView({ block: 'nearest' });
        }

        function addPaletteText(className, text) {
            const div = document.createElement('div');
            div.className = className;
            div.textContent = text;
            paletteList.appendChild(div);
        }

        function renderPalette() {
            const keywords = Z.keywordsOf(paletteInput.value);
            paletteList.replaceChildren();
            paletteInfo.textContent = '';

            // 這個 Zone 裡符合的記錄排在最前面
            const matchedRecords = keywords.length === 0 ? []
                : Z.sortByRank(records.filter(r => keywords.every(kw => r.text.includes(kw))), keywords, r => r.tokens);
            if (matchedRecords.length > 0) {
                addPaletteText('dns-palette-heading', '這個 Zone 的記錄');
                matchedRecords.slice(0, MAX_RECORDS).forEach(record => {
                    const link = document.createElement('a');
                    link.href = '#';
                    link.className = 'dns-palette-item';
                    link.addEventListener('click', e => { e.preventDefault(); showRecord(record); });

                    const tag = document.createElement('span');
                    tag.className = record.tagClass;
                    tag.textContent = record.type;

                    const name = document.createElement('strong');
                    name.className = 'font-monospace text-nowrap';
                    name.textContent = record.name;

                    const value = document.createElement('span');
                    value.className = 'dns-palette-value font-monospace text-truncate';
                    value.textContent = record.value;

                    link.append(tag, name, value);
                    if (record.note) {
                        const note = document.createElement('span');
                        note.className = 'small text-muted ms-auto text-nowrap';
                        note.textContent = record.note;
                        link.append(note);
                    }
                    paletteList.appendChild(link);
                });
            }

            let found;
            if (keywords.length === 0) {
                // 還沒打字：列出最近開啟的 Zone
                found = Z.readRecent();
                if (found.length === 0) {
                    addPaletteText('dns-palette-empty', '輸入學校名稱、代碼、完整域名（例如 www.bcses.chc.edu.tw）或 IP');
                } else {
                    addPaletteText('dns-palette-heading', '最近開啟');
                }
            } else {
                const matched = Z.sortByRank(Z.entries.filter(entry => keywords.every(kw => Z.matchKeyword(entry, kw))), keywords, entry => entry.tokens);
                found = matched.slice(0, Z.MAX_RESULTS);
                if (matched.length === 0 && matchedRecords.length === 0) {
                    addPaletteText('dns-palette-empty', '找不到符合的資料');
                }
                if (matched.length > 0 && matchedRecords.length > 0) {
                    addPaletteText('dns-palette-heading', '學校與 Zone');
                }
                // 右下角的筆數：有記錄時兩種分開寫
                const zoneCount = matched.length > Z.MAX_RESULTS ? `Zone 前 ${Z.MAX_RESULTS} 筆，共 ${matched.length} 筆` : `Zone ${matched.length} 筆`;
                const recordCount = matchedRecords.length > MAX_RECORDS ? `記錄前 ${MAX_RECORDS} 筆，共 ${matchedRecords.length} 筆` : `記錄 ${matchedRecords.length} 筆`;
                paletteInfo.textContent = records.length > 0 ? `${recordCount}．${zoneCount}`
                    : (matched.length > Z.MAX_RESULTS ? `顯示前 ${Z.MAX_RESULTS} 筆，共 ${matched.length} 筆` : (matched.length > 0 ? `共 ${matched.length} 筆` : ''));
            }

            found.forEach(entry => {
                const link = document.createElement('a');
                link.href = Z.resultHref(entry, keywords);
                link.className = 'dns-palette-item';

                const tag = document.createElement('span');
                tag.className = `dns-tag dns-tag-${entry.type}`;
                tag.textContent = entry.label;

                const zone = document.createElement('strong');
                zone.className = 'font-monospace text-truncate';
                zone.textContent = entry.zoneName;

                const school = document.createElement('span');
                school.className = 'small text-muted ms-auto text-nowrap';
                school.textContent = entry.school;

                link.append(tag, zone, school);
                paletteList.appendChild(link);
            });
            setPaletteActive(0); // 預設選第一筆，直接按 Enter 就能進入
        }

        function openPalette() {
            paletteInput.value = '';
            renderPalette();
            bootstrap.Modal.getOrCreateInstance(paletteEl).show();
        }

        paletteEl.addEventListener('shown.bs.modal', () => paletteInput.focus());
        paletteInput.addEventListener('input', renderPalette);
        paletteInput.addEventListener('keydown', function (e) {
            if (e.isComposing) return; // 注音 / 倉頡選字中的按鍵不處理
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                setPaletteActive(paletteIndex + (e.key === 'ArrowDown' ? 1 : -1));
            } else if (e.key === 'Enter') {
                const target = paletteLinks()[paletteIndex];
                if (!target) return;
                if (target.getAttribute('href') === '#') {
                    target.click(); // 這個 Zone 的記錄：捲到那一筆
                } else {
                    Z.remember(target.href);
                    window.location.href = target.href;
                }
            }
        });
        // 滑鼠移到哪一筆就選哪一筆
        paletteList.addEventListener('mousemove', e => {
            const index = paletteLinks().indexOf(e.target.closest('a'));
            if (index >= 0 && index !== paletteIndex) setPaletteActive(index);
        });
        // 按上一頁回來時把視窗收起來
        window.addEventListener('pageshow', e => {
            if (e.persisted) bootstrap.Modal.getOrCreateInstance(paletteEl).hide();
        });

        // 頁面上的「搜尋」按鈕 (手機沒有 / 鍵，也讓人知道有這個功能)
        document.querySelectorAll('[data-dns-palette-open]').forEach(button => button.addEventListener('click', openPalette));

        // 在頁面任何地方按 / 或 Ctrl+K 開啟 (正在打字或已開著其他視窗時除外)
        document.addEventListener('keydown', function (e) {
            const key = e.key || ''; // 瀏覽器自動填入送出的 keydown 可能沒有 key
            const slash = key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey;
            const ctrlK = key.toLowerCase() === 'k' && (e.ctrlKey || e.metaKey) && !e.altKey;
            if (!slash && !ctrlK) return;
            if (document.body.classList.contains('modal-open')) return;
            if (slash && e.target.closest && e.target.closest('input, textarea, select, [contenteditable]')) return;
            e.preventDefault();
            openPalette();
        });
    });
</script>
