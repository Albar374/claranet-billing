@auth
@if(auth()->user()->hidesNominal())
{{-- Sensor Nominal: aktif per user (Akses Tambahan) ATAU per role (Manajemen Role).
     Semua nilai Rupiah di halaman disamarkan jadi "Rp •••", termasuk grafik Chart.js
     (sumbu, tooltip, label). Pendekatan DOM-scan dipakai krn nominal dirender dgn
     ratusan `number_format` lepas di banyak view. Export/cetak/PDF diblokir di server
     (GuardNominalExport). --}}
<style>
    /* Input bernuansa nominal diburamkan agar nilainya tak terbaca,
       tapi value tetap utuh sehingga form tetap bisa disubmit. */
    .nominal-censored-input { filter: blur(6px); }
</style>
<script>
(function () {
    'use strict';

    // Pola angka Rupiah: "Rp" / "Rp." / "IDR" diikuti angka dgn pemisah ribuan/desimal.
    // RP_TEST tanpa flag g: RegExp ber-flag g + .test() menyimpan lastIndex sehingga
    // node berikutnya bisa terlewat (bug versi lama).
    var RP_SRC  = '(?:Rp\\.?|IDR)\\s?-?\\d{1,3}(?:[.,]\\d{3})*(?:[.,]\\d+)?';
    var RP      = new RegExp(RP_SRC, 'gi');
    var RP_TEST = new RegExp(RP_SRC, 'i');
    var MASK = 'Rp •••';

    // Kata kunci nama input / label grafik yang menandakan nilai uang.
    var MONEY_HINT = /(amount|nominal|harga|price|total|saldo|biaya|tarif|bayar|tagih|nilai|modal|komisi|fee|cost|rupiah|pendapatan|revenue|omzet|income|piutang|tunggakan|pemasukan|pengeluaran|keuangan|bagi.?hasil|\brp\b|idr)/i;

    var SKIP_TAGS = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, TEXTAREA: 1, OPTION: 1 };

    function maskText(s) {
        return typeof s === 'string' ? s.replace(RP, MASK) : s;
    }

    function maskTextNodes(root) {
        if (!root) return;
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
            acceptNode: function (node) {
                var p = node.parentNode;
                if (!p || SKIP_TAGS[p.nodeName]) return NodeFilter.FILTER_REJECT;
                if (p.isContentEditable) return NodeFilter.FILTER_REJECT;
                return RP_TEST.test(node.nodeValue) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT;
            }
        });
        var batch = [], n;
        while ((n = walker.nextNode())) batch.push(n);
        batch.forEach(function (node) {
            // Hasil ganti tidak lagi mengandung angka → aman dari pemrosesan ulang.
            node.nodeValue = maskText(node.nodeValue);
        });
    }

    function maskInputs(root) {
        if (!root || !root.querySelectorAll) return;
        root.querySelectorAll('input[type="text"], input[type="number"], input:not([type])').forEach(function (el) {
            if (el.classList.contains('nominal-censored-input')) return;
            var hint = (el.name || '') + ' ' + (el.id || '') + ' ' + (el.className || '');
            if (MONEY_HINT.test(hint)) el.classList.add('nominal-censored-input');
        });
        // Atribut title/placeholder/data-tooltip yang memuat Rupiah.
        root.querySelectorAll('[title],[placeholder],[data-tooltip]').forEach(function (el) {
            ['title', 'placeholder', 'data-tooltip'].forEach(function (a) {
                var v = el.getAttribute(a);
                if (v && RP_TEST.test(v)) el.setAttribute(a, maskText(v));
            });
        });
    }

    function scan(root) {
        maskTextNodes(root);
        maskInputs(root);
    }

    // ── Grafik Chart.js (digambar di canvas → tak terjangkau DOM-scan) ─────────
    // Grafik dianggap "uang" bila label dataset / judul memakai kata kunci uang, atau
    // formatter sumbunya menghasilkan "Rp". Grafik non-uang (trafik, sinyal, jumlah
    // tiket) tidak disentuh kecuali teksnya memang memuat "Rp".
    var NUM = /-?\d[\d.,]*(?:\s?(?:jt|juta|rb|ribu|k|m|b|M|T))?/g;

    function isMoneyChart(chart) {
        try {
            var cfg = chart.config, opts = cfg.options || {};
            var texts = [];
            ((cfg.data && cfg.data.datasets) || []).forEach(function (d) { texts.push(d.label || ''); });
            var t = opts.plugins && opts.plugins.title && opts.plugins.title.text;
            if (t) texts.push(Array.isArray(t) ? t.join(' ') : t);
            Object.keys(opts.scales || {}).forEach(function (k) {
                var sc = opts.scales[k] || {};
                if (sc.title && sc.title.text) texts.push(sc.title.text);
                if (sc.ticks && typeof sc.ticks.callback === 'function') {
                    try { texts.push(String(sc.ticks.callback.call(chart.scales[k] || {}, 1000000, 0, []))); } catch (e) {}
                }
            });
            var canvas = chart.canvas;
            if (canvas) texts.push((canvas.id || '') + ' ' + (canvas.getAttribute('aria-label') || ''));
            return texts.some(function (s) { return MONEY_HINT.test(String(s)) || RP_TEST.test(String(s)); });
        } catch (e) { return false; }
    }

    function maskChartText(out, money) {
        if (Array.isArray(out)) return out.map(function (x) { return maskChartText(x, money); });
        if (typeof out !== 'string' && typeof out !== 'number') return out;
        var s = String(out);
        s = s.replace(RP, MASK);
        if (money) s = s.replace(NUM, '•••');
        return s;
    }

    function wrap(obj, key, money, fallback) {
        var orig = obj[key];
        if (orig && orig.__nominalMasked) return;
        var fn = function () {
            var out = orig ? orig.apply(this, arguments) : (fallback ? fallback.apply(this, arguments) : undefined);
            return out === undefined ? out : maskChartText(out, money);
        };
        fn.__nominalMasked = true;
        obj[key] = fn;
    }

    function patchChart(chart) {
        if (!chart || !chart.config || chart.__nominalMasked) return;
        chart.__nominalMasked = true;
        var money = isMoneyChart(chart);
        var opts  = chart.config.options = chart.config.options || {};
        var type  = chart.config.type;

        // Sumbu nilai (linear/logarithmic) — sumbu kategori (bulan, nama) dibiarkan.
        Object.keys(chart.scales || {}).forEach(function (id) {
            var built = chart.scales[id];
            if (!built || (built.type !== 'linear' && built.type !== 'logarithmic')) return;
            opts.scales = opts.scales || {};
            var sc = opts.scales[id] = opts.scales[id] || {};
            sc.ticks = sc.ticks || {};
            wrap(sc.ticks, 'callback', money, function (v) {
                return this && this.getLabelForValue ? this.getLabelForValue(v) : v;
            });
        });

        // Tooltip
        opts.plugins = opts.plugins || {};
        var tt = opts.plugins.tooltip = opts.plugins.tooltip || {};
        tt.callbacks = tt.callbacks || {};
        wrap(tt.callbacks, 'label', money, function (ctx) {
            var lbl = ctx.dataset && ctx.dataset.label ? ctx.dataset.label + ': ' : '';
            if (type === 'pie' || type === 'doughnut' || type === 'polarArea') lbl = (ctx.label ? ctx.label + ': ' : '');
            return lbl + ctx.formattedValue;
        });
        ['afterLabel', 'footer', 'afterBody', 'title'].forEach(function (k) {
            if (tt.callbacks[k]) wrap(tt.callbacks, k, money && k !== 'title');
        });

        // Plugin datalabels (bila dipakai) & label kategori yang memuat Rupiah.
        if (opts.plugins.datalabels) {
            wrap(opts.plugins.datalabels, 'formatter', money, function (v) { return v; });
        }
        var data = chart.config.data || {};
        if (Array.isArray(data.labels)) data.labels = data.labels.map(function (l) { return maskChartText(l, false); });
        (data.datasets || []).forEach(function (d) { if (d.label) d.label = maskChartText(d.label, false); });

        try { chart.update('none'); } catch (e) {}
    }

    function patchAllCharts() {
        if (!window.Chart) return;
        var inst = window.Chart.instances || {};
        Object.keys(inst).forEach(function (k) { patchChart(inst[k]); });
    }

    // Grafik yang dibuat SETELAH skrip ini: plugin global afterInit.
    if (window.Chart && window.Chart.register) {
        try {
            window.Chart.register({ id: 'nominalCensor', afterInit: function (chart) { setTimeout(function () { patchChart(chart); }, 0); } });
        } catch (e) {}
    }

    function run() {
        scan(document.body);
        patchAllCharts();
        // Grafik yang dibuat di DOMContentLoaded/onload oleh skrip halaman.
        setTimeout(patchAllCharts, 300);
        window.addEventListener('load', function () { setTimeout(patchAllCharts, 100); });

        // Pantau konten yang muncul belakangan (AJAX, modal, dsb).
        var obs = new MutationObserver(function (muts) {
            muts.forEach(function (m) {
                if (m.type === 'characterData') {
                    var t = m.target;
                    if (t.nodeValue && RP_TEST.test(t.nodeValue)) t.nodeValue = maskText(t.nodeValue);
                    return;
                }
                m.addedNodes.forEach(function (node) {
                    if (node.nodeType === 1) scan(node);
                    else if (node.nodeType === 3 && RP_TEST.test(node.nodeValue)) node.nodeValue = maskText(node.nodeValue);
                });
            });
        });
        obs.observe(document.body, { childList: true, subtree: true, characterData: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run);
    } else {
        run();
    }
})();
</script>
@endif
@endauth
