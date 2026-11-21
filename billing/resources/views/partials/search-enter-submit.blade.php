{{--
    Enter-to-submit untuk semua kolom pencarian/filter.
    Menekan Enter di input pencarian akan langsung men-submit form filternya
    tanpa perlu klik tombol. Berlaku global (delegated listener di document).

    Sasaran: <input type="search">, input dengan atribut data-search-enter, atau
    input yang name-nya mengandung token pencarian (search/q/keyword/cari/query),
    termasuk berimbuhan seperti trx_search / sn_q / log_search.
    TEXTAREA & input non-teks (checkbox/file/dll) diabaikan.
--}}
<script>
(function () {
    // Cocok bila name = token, atau berakhiran _token (mis. trx_search, sn_q, log_search).
    var SEARCH_RE  = /(?:^|_)(search|q|keyword|cari|query|kata_kunci)$/;
    var SKIP_TYPES = ['checkbox', 'radio', 'button', 'submit', 'reset', 'file', 'range', 'color', 'date', 'datetime-local', 'month', 'time', 'week'];

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.isComposing) return;
        var el = e.target;
        if (!el || el.tagName !== 'INPUT') return;

        var type = (el.getAttribute('type') || 'text').toLowerCase();
        if (SKIP_TYPES.indexOf(type) !== -1) return;

        var name = (el.getAttribute('name') || '').toLowerCase();
        var isSearch = type === 'search'
            || el.hasAttribute('data-search-enter')
            || SEARCH_RE.test(name);
        if (!isSearch) return;

        var form = el.form || el.closest('form');
        if (!form) return; // pencarian live (tanpa form) — biarkan JS-nya sendiri

        e.preventDefault();
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
        } else {
            form.submit();
        }
    });
})();
</script>
