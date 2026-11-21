{{-- Script combobox Paket + Regional + Zona (searchable, alur bertahap Regional→Zona→Paket).
     Sertakan di dalam @push('scripts'). Butuh variable: $packages (regional_id), $regionals, $zones.
     Paket pakai combobox bespoke `pkgbox_*`; Regional/Zona pakai makeCombobox (pr_rg / pr_zn). --}}
@php
    $pkgboxData  = $packages->map(fn($p) => [
        'id' => $p->id, 'name' => $p->name, 'price' => (float) $p->price, 'regional_id' => $p->regional_id,
    ])->values();
    $prRegionals = ($regionals ?? collect())->map(fn($r) => [
        'value' => $r->id, 'label' => $r->name . ($r->code ? ' (' . $r->code . ')' : ''),
    ])->values();
    // Hanya zona milik ISP (reseller_id null) — form prospect ini khusus pelanggan ISP.
    $prZones     = ($zones ?? collect())->whereNull('reseller_id')->map(fn($z) => [
        'value' => $z->id, 'label' => $z->name, 'regional_id' => $z->regional_id,
    ])->values();
@endphp
@include('partials.combobox-core')
<script>
const PKGBOX_DATA  = @json($pkgboxData);
const PR_REGIONALS = @json($prRegionals);
const PR_ZONES     = @json($prZones);

function prRegionalValue() { return String(document.getElementById('pr_rg_value')?.value || ''); }

// ── Combobox Paket (bespoke) ────────────────────────────────────────────────
function pkgEsc(s) {
    return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
function pkgboxLabelText(p) {
    return p.name + ' - Rp ' + Number(p.price).toLocaleString('id-ID') + '/bln';
}
function pkgboxRegionalCurrent() { return prRegionalValue(); }
// Cocokkan paket dgn kata kunci: nama ATAU nominal harga (mis. "150000", "150.000", "150").
function pkgboxMatch(p, term) {
    if (!term) return true;
    const name     = String(p.name).toLowerCase();
    const priceRaw = String(Math.round(Number(p.price) || 0));      // "150000"
    const priceFmt = Number(p.price || 0).toLocaleString('id-ID');  // "150.000"
    if ((name + ' ' + priceRaw + ' ' + priceFmt).toLowerCase().includes(term)) return true;
    // Bandingkan angka tanpa pemisah (titik/spasi) supaya "150.000" cocok dgn "150000".
    const digits = term.replace(/\D/g, '');
    return digits !== '' && priceRaw.includes(digits);
}
function pkgboxFiltered() {
    const term = (document.getElementById('pkgbox_search').value || '').toLowerCase().trim();
    const reg  = pkgboxRegionalCurrent();
    return PKGBOX_DATA.filter(p => {
        // Regional dipilih → paket regional itu ATAU paket tanpa regional (free/official).
        if (reg) {
            const pid = String(p.regional_id || '');
            if (pid !== String(reg) && pid !== '') return false;
        }
        return pkgboxMatch(p, term);
    });
}
function pkgboxRender() {
    const list  = document.getElementById('pkgbox_list');
    const cur   = document.getElementById('pkgbox_value').value;
    const items = pkgboxFiltered();
    if (!items.length) {
        list.innerHTML = '<p class="px-4 py-3 text-sm text-gray-400 italic">Tidak ada paket' + (pkgboxRegionalCurrent() ? ' untuk regional ini' : '') + '.</p>';
        return;
    }
    list.innerHTML = items.map(p => {
        const active = String(cur) === String(p.id) ? 'bg-blue-50 text-blue-700 font-semibold' : 'text-gray-700';
        return '<button type="button" data-id="' + p.id + '" class="pkgbox-item w-full text-left px-4 py-2.5 text-sm hover:bg-blue-50 ' + active + '">' + pkgEsc(pkgboxLabelText(p)) + '</button>';
    }).join('');
}
function pkgboxSelect(id, label) {
    document.getElementById('pkgbox_value').value = id || '';
    const lab = document.getElementById('pkgbox_label');
    if (id) { lab.textContent = label; lab.className = 'text-gray-800 truncate'; }
    else    { lab.textContent = '— Pilih Paket —'; lab.className = 'text-gray-500 truncate'; }
    pkgboxClose();
}
function pkgboxToggle() {
    const dd = document.getElementById('pkgbox_dropdown');
    const open = dd.classList.toggle('hidden') === false;
    document.getElementById('pkgbox_chevron').style.transform = open ? 'rotate(180deg)' : '';
    if (open) {
        document.getElementById('pkgbox_search').value = '';
        pkgboxRender();
        setTimeout(() => document.getElementById('pkgbox_search').focus(), 30);
    }
}
function pkgboxClose() {
    const dd = document.getElementById('pkgbox_dropdown');
    if (dd && !dd.classList.contains('hidden')) {
        dd.classList.add('hidden');
        document.getElementById('pkgbox_chevron').style.transform = '';
    }
}

// ── Filter zona by regional (untuk combobox pr_zn) ──────────────────────────
function prZoneFilter(z) {
    const reg = prRegionalValue();
    if (reg === '') return true;
    // Hanya zona yang persis se-regional dengan yang dipilih.
    return String(z.regional_id || '') === reg;
}

// ── Saat Regional berubah: filter zona & paket, reset yang tak cocok, reveal ──
function onProspectRegionalChange() {
    if (window.pr_znCombo) window.pr_znCombo.refresh();
    const cur = document.getElementById('pkgbox_value').value;
    const reg = prRegionalValue();
    if (cur && reg) {
        const p = PKGBOX_DATA.find(x => String(x.id) === String(cur));
        const pid = p ? String(p.regional_id || '') : '';
        if (p && pid !== reg && pid !== '') pkgboxSelect('', '');
    }
    pkgboxRender();
    regionalStepUpdate();
}

// ── Tampilkan bertahap: Regional → (muncul) Zona → (muncul) Paket ────────────
function regionalStepUpdate() {
    const zonaWrap  = document.getElementById('zona_wrap');
    const paketWrap = document.getElementById('paket_wrap');
    if (!zonaWrap || !paketWrap) return;
    const reg      = prRegionalValue();
    const zonaVal  = String(document.getElementById('pr_zn_value')?.value || '');
    const paketVal = document.getElementById('pkgbox_value')?.value || '';

    const showZona = !!reg || !!zonaVal || !!paketVal;
    zonaWrap.style.display = showZona ? '' : 'none';

    const showPaket = showZona && (!!zonaVal || !!paketVal);
    paketWrap.style.display = showPaket ? '' : 'none';
}

document.addEventListener('click', e => {
    const w = document.getElementById('pkgbox_wrap');
    if (w && !w.contains(e.target)) pkgboxClose();
});
document.getElementById('pkgbox_list').addEventListener('click', e => {
    const b = e.target.closest('.pkgbox-item');
    if (!b) return;
    const p = PKGBOX_DATA.find(x => String(x.id) === b.dataset.id);
    if (p) pkgboxSelect(p.id, pkgboxLabelText(p));
});

document.addEventListener('DOMContentLoaded', () => {
    makeCombobox({ prefix: 'pr_rg', placeholder: '— Pilih Regional —', data: PR_REGIONALS, onSelect: onProspectRegionalChange });
    makeCombobox({ prefix: 'pr_zn', placeholder: '— Pilih Zona —', data: PR_ZONES, filterFn: prZoneFilter, onSelect: regionalStepUpdate });

    // Inisialisasi label paket dari nilai tersimpan (old/edit)
    const cur = document.getElementById('pkgbox_value').value;
    if (cur) {
        const p = PKGBOX_DATA.find(x => String(x.id) === String(cur));
        if (p) pkgboxSelect(p.id, pkgboxLabelText(p));
    }
    regionalStepUpdate();
});
</script>
