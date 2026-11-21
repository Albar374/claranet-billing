{{-- Skrip bulk-select bersama semua tabel RADIUS.
     Butuh: #rad-check-all, .rad-check (checkbox baris), #rad-bulk-bar, #rad-bulk-count,
            #rad-bulk-form (form POST bulk-delete), #rad-bulk-delete-btn. --}}
@push('scripts')
<script>
(function () {
    const form  = document.getElementById('rad-bulk-form');
    if (!form) return;
    const all   = document.getElementById('rad-check-all');
    const bar   = document.getElementById('rad-bulk-bar');
    const count = document.getElementById('rad-bulk-count');
    const btn   = document.getElementById('rad-bulk-delete-btn');
    const rows  = () => document.querySelectorAll('.rad-check');

    function update() {
        const n = document.querySelectorAll('.rad-check:checked').length;
        if (count) count.textContent = n;
        if (bar) { bar.classList.toggle('hidden', n === 0); bar.classList.toggle('flex', n > 0); }
    }
    if (all) all.addEventListener('change', function () {
        rows().forEach(c => c.checked = this.checked);
        update();
    });
    rows().forEach(c => c.addEventListener('change', function () {
        if (all) all.checked = [...rows()].every(x => x.checked);
        update();
    }));
    if (btn) btn.addEventListener('click', function () {
        const n = document.querySelectorAll('.rad-check:checked').length;
        if (n === 0) return;
        confirmDialog('Hapus ' + n + ' data terpilih? Tindakan ini tidak bisa dibatalkan.', function () {
            form.submit();
        }, 'Ya, Hapus');
    });
})();
</script>
@endpush
