{{-- Enhancer generik: ubah SEMUA <select> di dalam <main> jadi dropdown searchable
     TANPA membongkar markup. <select> asli tetap ada (tersembunyi) sehingga:
       - value tetap ikut ter-submit di form (filter GET & form POST)
       - event `change`/`input` tetap terpicu → Alpine x-model & @change tetap jalan
       - validasi `required` tetap bekerja (native tidak di-display:none)
       - opsi dinamis (x-for) & perubahan value programatik (x-model) tetap tersinkron
     Tandai select dengan `data-no-search` untuk melewati enhancement. --}}
@once
{{-- Mobile-safety global untuk SEMUA dropdown searchable: trigger tak melebar keluar layar
     (label ter-truncate — flex child butuh min-width:0), panel tak melebihi viewport, dan
     opsi teks panjang mem-wrap (bukan memaksa lebar). Inline agar tidak bergantung @stack. --}}
<style>
    .sse-trigger { min-width: 0; max-width: 100%; }
    .sse-label   { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sse-dd      { max-width: min(96vw, 520px); }
    .sse-item    { white-space: normal; word-break: break-word; line-height: 1.35; }
</style>
@push('scripts')
<script>
(function () {
    // Sembunyikan native select tapi TETAP fokusabel (jangan display:none) agar
    // pesan validasi `required` tetap bisa muncul.
    const HIDE = 'position:absolute!important;opacity:0!important;width:1px!important;height:1px!important;padding:0!important;margin:0!important;border:0!important;overflow:hidden!important;pointer-events:none!important;';
    const esc  = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const VDESC = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');

    function closeAll(except) {
        document.querySelectorAll('.sse-dd:not(.hidden)').forEach(dd => {
            if (dd === except) return;
            dd.classList.add('hidden');
            const chev = dd.parentNode.querySelector('.sse-chev');
            if (chev) chev.style.transform = '';
        });
    }
    document.addEventListener('click', e => { if (!e.target.closest('.sse')) closeAll(); });

    function enhance(sel) {
        if (sel.dataset.sseDone || sel.multiple || sel.hasAttribute('data-no-search')) return;
        sel.dataset.sseDone = '1';

        const fullWidth = sel.classList.contains('w-full');
        const cls       = sel.className;
        const measuredW = sel.offsetWidth;

        const wrap = document.createElement('div');
        wrap.className = 'sse relative' + (fullWidth ? ' w-full' : ' inline-block align-top');
        sel.parentNode.insertBefore(wrap, sel);
        wrap.appendChild(sel);
        sel.setAttribute('style', (sel.getAttribute('style') || '') + ';' + HIDE);
        sel.setAttribute('tabindex', '-1');
        sel.setAttribute('aria-hidden', 'true');

        // Trigger: pakai ulang class select supaya ukuran/border identik.
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = cls + ' sse-trigger flex items-center justify-between gap-2 text-left';
        if (fullWidth) btn.classList.add('w-full');
        else btn.style.minWidth = Math.max(measuredW, 150) + 'px';
        btn.innerHTML = '<span class="sse-label truncate"></span>'
            + '<i class="fas fa-chevron-down text-gray-400 text-xs flex-shrink-0 transition-transform duration-200 sse-chev"></i>';

        const dd = document.createElement('div');
        dd.className = 'sse-dd hidden absolute z-30 mt-1 left-0 min-w-full bg-white border border-gray-200 rounded-xl shadow-lg overflow-hidden';
        dd.innerHTML = '<div class="p-2 border-b border-gray-100">'
            + '<input type="text" class="sse-search w-full px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Cari…">'
            + '</div><div class="sse-list max-h-56 overflow-y-auto"></div>';

        wrap.appendChild(btn);
        wrap.appendChild(dd);

        const labelEl  = btn.querySelector('.sse-label');
        const chevEl   = btn.querySelector('.sse-chev');
        const searchEl = dd.querySelector('.sse-search');
        const listEl   = dd.querySelector('.sse-list');

        const selOpt = () => sel.options[sel.selectedIndex] || null;

        function syncLabel() {
            const o = selOpt();
            const placeholder = !o || o.value === '';
            labelEl.textContent = o ? o.textContent.trim() : '';
            labelEl.className = 'sse-label truncate ' + (placeholder ? 'text-gray-500' : 'text-gray-800');
        }

        let activeIdx = -1; // indeks item ter-highlight (navigasi panah keyboard)
        function renderList() {
            activeIdx = -1; // list dibangun ulang → reset highlight
            const term = (searchEl.value || '').toLowerCase().trim();
            const cur  = sel.value;
            const opts = Array.from(sel.options).filter(o => !o.hidden && o.textContent.toLowerCase().includes(term));
            if (!opts.length) {
                listEl.innerHTML = '<p class="px-4 py-3 text-sm text-gray-400 italic">Tidak ada data.</p>';
                return;
            }
            listEl.innerHTML = opts.map(o => {
                const active = String(cur) === String(o.value);
                const base   = o.disabled ? 'text-gray-300 cursor-not-allowed'
                              : active ? 'bg-blue-50 text-blue-700 font-semibold hover:bg-blue-50'
                              : (o.value === '' ? 'text-gray-400 hover:bg-blue-50' : 'text-gray-700 hover:bg-blue-50');
                return '<button type="button" data-v="' + esc(o.value) + '"' + (o.disabled ? ' disabled' : '')
                    + ' class="sse-item w-full text-left px-4 py-2.5 text-sm ' + base + '">' + esc(o.textContent.trim()) + '</button>';
            }).join('');
        }

        function openDD() {
            closeAll(dd);
            dd.classList.remove('hidden');
            chevEl.style.transform = 'rotate(180deg)';
            searchEl.value = '';
            renderList();
            setTimeout(() => searchEl.focus(), 20);
        }
        function closeDD() {
            dd.classList.add('hidden');
            chevEl.style.transform = '';
        }
        function pick(v) {
            VDESC.set.call(sel, v);
            sel.dispatchEvent(new Event('input',  { bubbles: true }));
            sel.dispatchEvent(new Event('change', { bubbles: true }));
            syncLabel();
            closeDD();
        }

        btn.addEventListener('click', e => { e.preventDefault(); dd.classList.contains('hidden') ? openDD() : closeDD(); });
        searchEl.addEventListener('input', renderList);
        const sseItems = () => Array.from(listEl.querySelectorAll('.sse-item:not([disabled])'));
        const sseHighlight = i => {
            const list = sseItems();
            if (!list.length) { activeIdx = -1; return; }
            activeIdx = (i + list.length) % list.length; // wrap atas/bawah
            list.forEach((b, idx) => {
                if (idx === activeIdx) { b.style.background = '#dbeafe'; b.scrollIntoView({ block: 'nearest' }); }
                else b.style.background = '';
            });
        };
        searchEl.addEventListener('keydown', e => {
            if (e.key === 'ArrowDown')      { e.preventDefault(); sseHighlight(activeIdx + 1); }
            else if (e.key === 'ArrowUp')   { e.preventDefault(); sseHighlight(activeIdx - 1); }
            else if (e.key === 'Enter')     {
                e.preventDefault();
                const list = sseItems();
                const target = (activeIdx >= 0 && list[activeIdx]) ? list[activeIdx] : list[0];
                if (target) pick(target.dataset.v);
            }
            else if (e.key === 'Escape')    { closeDD(); btn.focus(); }
        });
        listEl.addEventListener('click', e => {
            const b = e.target.closest('.sse-item');
            if (b && !b.disabled) pick(b.dataset.v);
        });

        // Tangkap perubahan value programatik (Alpine x-model menulis .value tanpa event).
        Object.defineProperty(sel, 'value', {
            configurable: true,
            get() { return VDESC.get.call(this); },
            set(v) { VDESC.set.call(this, v); syncLabel(); if (!dd.classList.contains('hidden')) renderList(); }
        });

        // Opsi dinamis (mis. <template x-for> yang di-render Alpine).
        new MutationObserver(() => { syncLabel(); if (!dd.classList.contains('hidden')) renderList(); })
            .observe(sel, { childList: true });

        sel.addEventListener('change', syncLabel);
        syncLabel();
    }

    function scan(root) {
        if (root) {
            // Root eksplisit (mis. baris/select yang baru ditambahkan): enhance
            // dirinya + turunannya, tanpa dibatasi harus di dalam <main>.
            if (root.matches && root.matches('select')) enhance(root);
            if (root.querySelectorAll) root.querySelectorAll('select').forEach(enhance);
            return;
        }
        document.querySelectorAll('main select').forEach(enhance);
    }

    // Ekspos supaya halaman yang menambah <select> dinamis (mis. form permintaan
    // barang teknisi yang menambah baris) bisa memicu enhancement ulang.
    window.enhanceSelects = scan;

    if (document.readyState !== 'loading') scan();
    else document.addEventListener('DOMContentLoaded', () => scan());
    document.addEventListener('alpine:initialized', () => scan()); // select yang muncul setelah Alpine init
})();
</script>
@endpush
@endonce
