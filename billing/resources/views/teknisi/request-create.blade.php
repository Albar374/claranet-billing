@extends('layouts.staff-portal', ['portal' => 'teknisi'])
@section('title', 'Buat Permintaan')
@section('header', 'Buat Permintaan Barang')

@section('content')
@push('styles')
<style>
    /* Cegah kolom "Barang" melebar keluar form: sel & dropdown searchable dipaksa
       menyusut + label panjang ter-truncate (flex butuh min-width:0). */
    /* PENTING: paksa table-layout:fixed via CSS — utility `table-fixed` Tailwind
       ternyata tidak selalu ter-apply (computed jadi `auto`) sehingga tabel melebar
       mengikuti nama barang yang panjang. Tanpa ini, kolom keluar halaman di mobile. */
    #tblItems { table-layout: fixed; width: 100%; }
    /* JANGAN clip sel — kalau overflow:hidden, panel dropdown searchable ikut terpotong. */
    #tblItems td, #tblItems th { overflow: visible; }
    /* Anchor dropdown ke trigger (kolom Barang, paling kiri) supaya tampil pas di depan,
       tidak melenceng ke kanan / terpotong tepi layar. */
    #tblItems .sse { position: relative; }
    #tblItems .sse-trigger { max-width: 100%; min-width: 0; }
    #tblItems .sse-label { min-width: 0; }
    /* Panel dropdown: buka di kiri (rata trigger), lebar aman < layar, teks panjang boleh wrap. */
    #tblItems .sse-dd { z-index: 60; left: 0; right: auto; min-width: 100%; max-width: min(92vw, 420px); }
    #tblItems .sse-item { white-space: normal; word-break: break-word; line-height: 1.3; }
</style>
@endpush
<form method="POST" action="{{ route('teknisi.requests.store') }}" id="formRequest" class="bg-white rounded-xl border border-slate-200 p-5 max-w-3xl">
    @csrf

    <div class="mb-2 flex items-center justify-between">
        <label class="block text-sm font-medium">Daftar Barang</label>
        <button type="button" id="btnAdd" class="text-xs text-emerald-600 hover:underline"><i class="fas fa-plus"></i> Tambah Baris</button>
    </div>

    {{-- table-fixed: kunci lebar kolom agar opsi barang yang panjang tidak melebar keluar form
         (kolom Barang ambil sisa lebar; label di dropdown searchable ter-truncate di dalam sel). --}}
    <table class="w-full text-sm table-fixed" id="tblItems">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
            <tr>
                <th class="text-left px-2 py-1">Barang</th>
                <th class="text-left px-2 py-1 w-20">Qty</th>
                <th class="w-10"></th>
            </tr>
        </thead>
        <tbody>
            <tr class="row-item border-b border-slate-100">
                <td class="p-2">
                    <select name="items[0][id]" class="item-select w-full border border-slate-300 rounded-lg px-2 py-1.5 text-sm" required>
                        <option value="">— Pilih Barang —</option>
                        @foreach ($items as $it)
                            <option value="{{ $it->id }}" data-stock="{{ $it->stock_current }}">{{ $it->name }} ({{ $it->code }}) · stok: {{ $it->stock_current }}</option>
                        @endforeach
                    </select>
                </td>
                <td class="p-2"><input type="number" name="items[0][qty]" min="1" value="1" class="qty-input w-full border border-slate-300 rounded-lg px-2 py-1.5 text-sm" required></td>
                <td class="p-2 text-center"><button type="button" class="btn-remove text-red-500 hover:text-red-700"><i class="fas fa-trash"></i></button></td>
            </tr>
        </tbody>
    </table>

    <div class="mt-5">
        <label class="block text-sm font-medium mb-1">Catatan (opsional)</label>
        <textarea name="notes" rows="2" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm">{{ old('notes') }}</textarea>
    </div>

    <div class="mt-5 flex justify-end gap-2">
        <a href="{{ route('teknisi.requests.index') }}" class="px-4 py-2 rounded-lg border border-slate-300 text-sm">Batal</a>
        <button type="submit" id="btnSubmit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm disabled:opacity-60">Kirim Permintaan</button>
    </div>
</form>

<template id="rowTpl">
    <tr class="row-item border-b border-slate-100">
        <td class="p-2">
            <select name="items[__i__][id]" class="item-select w-full border border-slate-300 rounded-lg px-2 py-1.5 text-sm" required>
                <option value="">— Pilih Barang —</option>
                @foreach ($items as $it)
                    <option value="{{ $it->id }}" data-stock="{{ $it->stock_current }}">{{ $it->name }} ({{ $it->code }}) · stok: {{ $it->stock_current }}</option>
                @endforeach
            </select>
        </td>
        <td class="p-2"><input type="number" name="items[__i__][qty]" min="1" value="1" class="qty-input w-full border border-slate-300 rounded-lg px-2 py-1.5 text-sm" required></td>
        <td class="p-2 text-center"><button type="button" class="btn-remove text-red-500 hover:text-red-700"><i class="fas fa-trash"></i></button></td>
    </tr>
</template>

<script>
    let idx = 1;
    const tbody = document.querySelector('#tblItems tbody');
    document.getElementById('btnAdd').onclick = () => {
        const html = document.getElementById('rowTpl').innerHTML.replace(/__i__/g, idx++);
        tbody.insertAdjacentHTML('beforeend', html);
        // Jadikan dropdown "Pilih Barang" pada baris baru bisa dicari juga.
        if (window.enhanceSelects) window.enhanceSelects(tbody.lastElementChild);
    };
    tbody.addEventListener('click', e => {
        if (e.target.closest('.btn-remove')) {
            const rows = tbody.querySelectorAll('.row-item');
            if (rows.length > 1) e.target.closest('.row-item').remove();
        }
    });

    // ── Batasi qty ≤ stok gudang ────────────────────────────────────────────
    function stockOf(row) {
        const sel = row.querySelector('.item-select');
        const opt = sel && sel.selectedOptions[0];
        const s = opt ? parseInt(opt.dataset.stock) : NaN;
        return isNaN(s) ? null : s;
    }
    function applyStockLimit(row) {
        const qty = row.querySelector('.qty-input');
        const stock = stockOf(row);
        if (!qty) return;
        if (stock === null) { qty.removeAttribute('max'); return; }
        qty.max = stock;
        if (parseInt(qty.value) > stock) qty.value = stock;      // clamp
        if (stock < 1) qty.value = 0;
    }
    // Barang diganti (termasuk via dropdown searchable yang memicu 'change') / qty diketik.
    tbody.addEventListener('change', e => {
        const row = e.target.closest('.row-item');
        if (row && e.target.classList.contains('item-select')) applyStockLimit(row);
    });
    tbody.addEventListener('input', e => {
        const row = e.target.closest('.row-item');
        if (row && e.target.classList.contains('qty-input')) applyStockLimit(row);
    });

    // Cegah double-submit: sekali klik "Kirim", tombol dikunci agar request
    // tidak terkirim 2x (penyebab permintaan kembar).
    let submitting = false;
    document.getElementById('formRequest').addEventListener('submit', function (e) {
        // Validasi qty ≤ stok (jumlahkan bila barang sama muncul di beberapa baris).
        const perItem = {}; const overMsg = [];
        tbody.querySelectorAll('.row-item').forEach(row => {
            const sel = row.querySelector('.item-select');
            const opt = sel && sel.selectedOptions[0];
            if (!sel || !sel.value || !opt) return;
            const stock = parseInt(opt.dataset.stock);
            const qty   = parseInt(row.querySelector('.qty-input').value) || 0;
            perItem[sel.value] = perItem[sel.value] || { qty: 0, stock: isNaN(stock) ? null : stock, name: opt.textContent.split(' (')[0] };
            perItem[sel.value].qty += qty;
        });
        Object.values(perItem).forEach(v => {
            if (v.stock !== null && v.qty > v.stock) overMsg.push(`${v.name}: diminta ${v.qty}, stok ${v.stock}`);
        });
        if (overMsg.length) {
            e.preventDefault();
            alert('Jumlah permintaan melebihi stok gudang:\n- ' + overMsg.join('\n- '));
            return;
        }
        if (submitting) { e.preventDefault(); return; }
        submitting = true;
        const btn = document.getElementById('btnSubmit');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mengirim…';
    });
</script>

{{-- Aktifkan dropdown searchable untuk kolom "Pilih Barang" (barang bisa dicari). --}}
@include('partials.searchable-select')
@endsection
