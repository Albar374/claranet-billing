{{-- ═══════════════════════════════════════════════════════════════════════
     Anti-hilang data form saat REFRESH. Data yang sedang diketik disimpan
     sementara ke localStorage HANYA agar tidak hilang bila halaman di-refresh
     (reload) selagi form masih dibuka.

     PENTING (perilaku yang diminta):
       • Refresh form yang sedang dibuka  → data dipulihkan otomatis.
       • Form ditutup / pindah halaman     → TIDAK disimpan sebagai draft
         (saat form dibuka lagi lewat navigasi biasa, sisa data dibuang).
     Tidak ada indikator draft lintas-halaman & tidak ada tawaran "Pulihkan".

     Otomatis untuk SEMUA form POST (create/edit) yang punya kolom isian.
     Opt-out: tambahkan `data-no-autosave` pada <form> atau field tertentu.
     ═══════════════════════════════════════════════════════════════════════ --}}
<script>
(function () {
    'use strict';
    const PREFIX = 'formdraft:v1:';
    const TTL_MS = 12 * 60 * 60 * 1000; // 12 jam (jaring pengaman kadaluarsa)
    const SKIP_TYPES = ['password', 'file', 'hidden', 'submit', 'button', 'reset', 'image'];
    const SKIP_NAMES = ['_token', '_method', 'password', 'password_confirmation'];

    function storageOk() {
        try { const k = '__t'; localStorage.setItem(k, '1'); localStorage.removeItem(k); return true; }
        catch (e) { return false; }
    }
    if (!storageOk()) return;

    // Apakah pemuatan halaman ini akibat REFRESH (reload), bukan navigasi/klik link?
    // Hanya saat reload data dipulihkan; selain itu draft dibuang.
    function isReload() {
        try {
            const nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
            if (nav && nav.type) return nav.type === 'reload';
        } catch (e) {}
        // Fallback API lama (deprecated tapi masih didukung sebagian browser).
        try { if (performance.navigation) return performance.navigation.type === 1; } catch (e) {}
        return false;
    }
    const RELOADED = isReload();

    function isWriteForm(form) {
        if (form.hasAttribute('data-no-autosave')) return false;
        const method = (form.getAttribute('method') || 'get').toLowerCase();
        const spoof  = form.querySelector('input[name="_method"]');
        // POST (termasuk PUT/PATCH via _method). GET = form filter/search → dilewati.
        return method === 'post' || (spoof && ['put', 'patch'].includes((spoof.value || '').toLowerCase()));
    }

    function fieldSaveable(el) {
        if (!el.name) return false;
        if (el.disabled) return false;
        if (el.hasAttribute('data-no-autosave')) return false;
        if (SKIP_NAMES.includes(el.name)) return false;
        const tag = el.tagName.toLowerCase();
        if (tag === 'textarea' || tag === 'select') return true;
        if (tag === 'input') return !SKIP_TYPES.includes((el.type || 'text').toLowerCase());
        return false;
    }

    // Field "berarti" = ada isian teks/pilihan (biar form aksi tanpa input tak diproses).
    function hasMeaningfulFields(form) {
        return [...form.elements].some(el =>
            fieldSaveable(el) &&
            ['text', 'email', 'tel', 'number', 'url', 'search', 'date', 'month', 'textarea', 'select-one', 'select-multiple']
                .includes((el.type || el.tagName.toLowerCase()))
        );
    }

    function keyFor(form, idx) {
        const id = form.id || form.getAttribute('action') || ('form' + idx);
        return PREFIX + location.pathname + '::' + id;
    }

    function serialize(form) {
        const data = {};
        for (const el of form.elements) {
            if (!fieldSaveable(el)) continue;
            const type = (el.type || '').toLowerCase();
            if (type === 'checkbox') {
                (data[el.name] = data[el.name] || []); if (el.checked) data[el.name].push(el.value);
            } else if (type === 'radio') {
                if (el.checked) data[el.name] = el.value;
            } else if (el.multiple) {
                data[el.name] = [...el.selectedOptions].map(o => o.value);
            } else {
                data[el.name] = el.value;
            }
        }
        return data;
    }

    function restore(form, data) {
        for (const el of form.elements) {
            if (!fieldSaveable(el)) continue;
            if (!(el.name in data)) continue;
            const val = data[el.name];
            const type = (el.type || '').toLowerCase();
            let changed = false;
            if (type === 'checkbox') {
                const arr = Array.isArray(val) ? val : [val];
                const next = arr.includes(el.value);
                if (el.checked !== next) { el.checked = next; changed = true; }
            } else if (type === 'radio') {
                const next = (el.value === val);
                if (el.checked !== next) { el.checked = next; changed = true; }
            } else if (el.multiple && Array.isArray(val)) {
                for (const opt of el.options) opt.selected = val.includes(opt.value);
                changed = true;
            } else if (val != null && el.value !== val) {
                el.value = val; changed = true;
            }
            // Beritahu Alpine/enhancer (searchable-select) & handler lain.
            if (changed) {
                el.dispatchEvent(new Event('input',  { bubbles: true }));
                el.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
    }

    const timers = new WeakMap();
    function debouncedSave(key, form) {
        clearTimeout(timers.get(form));
        timers.set(form, setTimeout(() => {
            try {
                const data = serialize(form);
                // Kosong semua → hapus (jangan tandai form kosong sbg simpanan).
                const empty = Object.values(data).every(v => v == null || v === '' || (Array.isArray(v) && v.length === 0));
                if (empty) { localStorage.removeItem(key); return; }
                localStorage.setItem(key, JSON.stringify({ t: Date.now(), data }));
            } catch (e) { /* kuota penuh / privat → abaikan */ }
        }, 400));
    }

    document.querySelectorAll('form').forEach((form, idx) => {
        if (!isWriteForm(form) || !hasMeaningfulFields(form)) return;
        const key = keyFor(form, idx);

        // 1) Hanya saat REFRESH: pulihkan data yang sedang diketik. Selain itu
        //    (buka baru / kembali dari halaman lain) → buang sisa data, jangan pulihkan.
        try {
            const raw = localStorage.getItem(key);
            if (raw) {
                if (RELOADED) {
                    const parsed = JSON.parse(raw);
                    if (parsed && parsed.t && (Date.now() - parsed.t) < TTL_MS && parsed.data) {
                        requestAnimationFrame(() => restore(form, parsed.data));
                    } else {
                        localStorage.removeItem(key);
                    }
                } else {
                    // Bukan refresh → form dianggap dibuka ulang; jangan simpan sebagai draft.
                    localStorage.removeItem(key);
                }
            }
        } catch (e) { try { localStorage.removeItem(key); } catch (_) {} }

        // 2) Simpan sementara saat mengetik / berubah (agar tahan refresh berikutnya).
        form.addEventListener('input',  () => debouncedSave(key, form));
        form.addEventListener('change', () => debouncedSave(key, form));

        // 3) Hapus saat berhasil di-submit.
        form.addEventListener('submit', () => {
            try { localStorage.removeItem(key); } catch (e) {}
        });
    });
})();
</script>
