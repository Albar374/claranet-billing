{{-- Factory combobox searchable generik. Include SEKALI per halaman di dalam @push('scripts').
     Pakai: makeCombobox({ prefix, data, placeholder, filterFn, onSelect })
       data        → [{ value, label, ...atribut filter }]
       filterFn    → (item) => bool, opsional (mis. filter zona by regional)
       onSelect    → (value) => void, opsional callback setelah pilih
     Mengekspos instance ke window[prefix + 'Combo'] dengan API:
       .toggle() .close() .render() .select(v) .value() .setData(arr) .refresh() --}}
<script>
function makeCombobox(cfg) {
    const P = cfg.prefix;
    const el = id => document.getElementById(P + '_' + id);
    let data = cfg.data || [];
    let activeIdx = -1; // indeks item ter-highlight (navigasi panah keyboard)
    const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    const api = {
        setData(d) { data = d || []; },
        value() { return el('value').value; },
        close() {
            const dd = el('dropdown');
            if (dd && !dd.classList.contains('hidden')) {
                dd.classList.add('hidden');
                el('chevron').style.transform = '';
            }
        },
        toggle() {
            const dd = el('dropdown');
            const open = dd.classList.toggle('hidden') === false;
            el('chevron').style.transform = open ? 'rotate(180deg)' : '';
            if (open) { el('search').value = ''; api.render(); setTimeout(() => el('search').focus(), 30); }
        },
        render() {
            const term = (el('search').value || '').toLowerCase().trim();
            const cur  = el('value').value;
            const items = data.filter(it => (!cfg.filterFn || cfg.filterFn(it)) && String(it.label).toLowerCase().includes(term));
            let html = `<button type="button" data-v="" class="${P}-cb-item w-full text-left px-4 py-2.5 text-sm text-gray-400 hover:bg-blue-50 ${cur === '' ? 'bg-blue-50' : ''}">${esc(cfg.placeholder)}</button>`;
            if (items.length === 0) {
                html += `<p class="px-4 py-3 text-sm text-gray-400 italic">Tidak ada data.</p>`;
            } else {
                html += items.map(it => `<button type="button" data-v="${esc(it.value)}" class="${P}-cb-item w-full text-left px-4 py-2.5 text-sm hover:bg-blue-50 ${String(cur) === String(it.value) ? 'bg-blue-50 text-blue-700 font-semibold' : 'text-gray-700'}">${esc(it.label)}</button>`).join('');
            }
            el('list').innerHTML = html;
            activeIdx = -1; // list dibangun ulang → reset highlight
        },
        select(v) {
            el('value').value = (v === null || v === undefined) ? '' : v;
            const f = data.find(x => String(x.value) === String(v));
            const lab = el('label');
            if (v && f) { lab.textContent = f.label; lab.className = 'text-gray-800 truncate'; }
            else        { lab.textContent = cfg.placeholder; lab.className = 'text-gray-500 truncate'; }
            api.close();
            if (cfg.onSelect) cfg.onSelect(api.value());
        },
        // Re-render + reset kalau opsi terpilih tidak lagi lolos filter (mis. ganti regional)
        refresh() {
            const cur = el('value').value;
            if (cur) {
                const f = data.find(x => String(x.value) === String(cur));
                if (f && cfg.filterFn && !cfg.filterFn(f)) { api.select(''); return; }
            }
            api.render();
        },
    };

    el('list').addEventListener('click', e => {
        const b = e.target.closest('.' + P + '-cb-item');
        if (b) api.select(b.dataset.v);
    });

    // Navigasi keyboard: panah atas/bawah pindah highlight, Enter pilih, Esc tutup.
    const cbItems = () => Array.from(el('list').querySelectorAll('.' + P + '-cb-item'));
    const highlight = i => {
        const list = cbItems();
        if (!list.length) { activeIdx = -1; return; }
        activeIdx = (i + list.length) % list.length; // wrap atas/bawah
        list.forEach((b, idx) => {
            if (idx === activeIdx) { b.style.background = '#dbeafe'; b.scrollIntoView({ block: 'nearest' }); }
            else b.style.background = '';
        });
    };
    el('search').addEventListener('keydown', e => {
        const dd = el('dropdown');
        if (dd.classList.contains('hidden')) {
            if (e.key === 'ArrowDown' || e.key === 'Enter') { e.preventDefault(); api.toggle(); }
            return;
        }
        if (e.key === 'ArrowDown')      { e.preventDefault(); highlight(activeIdx + 1); }
        else if (e.key === 'ArrowUp')   { e.preventDefault(); highlight(activeIdx - 1); }
        else if (e.key === 'Enter')     {
            e.preventDefault();
            const list = cbItems();
            const target = (activeIdx >= 0 && list[activeIdx]) ? list[activeIdx] : list[0];
            if (target) api.select(target.dataset.v);
        } else if (e.key === 'Escape')  { e.preventDefault(); api.close(); }
    });
    document.addEventListener('click', e => {
        const w = el('wrap');
        if (w && !w.contains(e.target)) api.close();
    });

    // Inisialisasi label dari nilai awal (old/data tersimpan)
    const cur = el('value').value;
    if (cur) {
        const f = data.find(x => String(x.value) === String(cur));
        if (f) { el('label').textContent = f.label; el('label').className = 'text-gray-800 truncate'; }
    }

    window[P + 'Combo'] = api;
    return api;
}
</script>
