{{-- Modal "Lengkapi Data Pelanggan" — muncul saat submit form dengan field wajib kosong.
     Sertakan SETELAH <form id="customer-create-form"> di halaman tambah pelanggan. --}}
<div id="required-fields-modal" class="hidden fixed inset-0 items-center justify-center bg-black/60 backdrop-blur-sm p-4" style="z-index:9999">
    <div class="relative w-full max-w-md bg-white rounded-2xl shadow-2xl overflow-hidden">
        <div class="flex items-center gap-3 px-5 py-4 border-b border-gray-100 bg-amber-50">
            <div class="w-10 h-10 rounded-full bg-amber-100 grid place-items-center flex-shrink-0">
                <i class="fas fa-triangle-exclamation text-amber-600"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800">Lengkapi Data Pelanggan</h3>
                <p class="text-xs text-gray-500">Kolom berikut wajib diisi sebelum menyimpan.</p>
            </div>
        </div>
        <div class="px-5 py-4 max-h-[50vh] overflow-y-auto">
            <ul id="required-fields-list" class="space-y-2 text-sm text-gray-700"></ul>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 flex justify-end">
            <button type="button" onclick="closeRequiredModal()"
                    class="px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700">
                <i class="fas fa-check mr-1"></i> Mengerti
            </button>
        </div>
    </div>
</div>

<script>
(function () {
    const form = document.getElementById('customer-create-form');
    if (!form) return;

    // Matikan tooltip bawaan browser — pakai modal custom ini sebagai gantinya.
    form.setAttribute('novalidate', 'novalidate');

    // Label ramah untuk tiap nama field wajib.
    const FIELD_LABELS = {
        name:               'Nama Pelanggan',
        whatsapp:           'No. WhatsApp',
        id_card:            'No. KTP / NIK',
        address:            'Alamat',
        zone_id:            'Zona',
        package_id:         'Paket Internet',
        connection_type:    'Tipe Koneksi',
        pppoe_username:     'PPPoE Username',
        pppoe_password:     'PPPoE Password',
        ip_address:         'IP Address',
        netmask:            'Netmask',
        gateway:            'Gateway',
        dns:                'DNS',
        mikrotik_device_id: 'Perangkat Mikrotik',
        status:             'Status',
        billing_date:       'Tanggal Billing',
        join_date:          'Tanggal Bergabung',
        latitude:           'Lokasi Instalasi (Latitude)',
        longitude:          'Lokasi Instalasi (Longitude)',
        ktp_photo:          'Foto KTP',
    };

    function labelFor(el) {
        if (el.dataset && el.dataset.label) return el.dataset.label;
        if (FIELD_LABELS[el.name]) return FIELD_LABELS[el.name];
        // Cari <label> terdekat di dalam container field
        let node = el;
        for (let i = 0; i < 4 && node; i++) {
            node = node.parentElement;
            const lbl = node && node.querySelector ? node.querySelector('label') : null;
            if (lbl) return lbl.textContent.replace(/\*/g, '').trim();
        }
        return el.name || 'Kolom wajib';
    }

    function isEmpty(el) {
        if (el.disabled) return false;
        const t = (el.type || '').toLowerCase();
        if (t === 'checkbox') return !el.checked;
        if (t === 'radio') {
            const grp = form.querySelectorAll('[name="' + el.name + '"]');
            return ![...grp].some(r => r.checked);
        }
        if (t === 'file') return el.files.length === 0;
        return !String(el.value || '').trim();
    }

    function collectMissing() {
        const missing = [];
        const seen = new Set();
        form.querySelectorAll('[required]').forEach(el => {
            if (el.type === 'hidden') return;          // hidden bawaan (mis. reseller_id) — abaikan
            if (!el.offsetParent && el.type !== 'file') {
                // Field di section yang sedang disembunyikan (display:none) → lewati,
                // karena tidak relevan dengan tipe koneksi yang dipilih.
                if (el.closest('[style*="display: none"]') || el.closest('[x-cloak]')) return;
            }
            if (!isEmpty(el)) return;
            const label = labelFor(el);
            if (!seen.has(label)) { seen.add(label); missing.push({ el, label }); }
        });
        // Combobox wajib (hidden input dengan data-required) — hanya dicek kalau
        // wrapper-nya sedang tampil (mis. Zona muncul setelah Regional dipilih).
        form.querySelectorAll('input[type="hidden"][data-required]').forEach(el => {
            const wrap = el.dataset.wrap ? document.getElementById(el.dataset.wrap) : el;
            if (wrap && !wrap.offsetParent) return;     // tersembunyi → lewati
            if (String(el.value || '').trim()) return;  // sudah terisi
            const label = el.dataset.label || el.name || 'Kolom wajib';
            if (!seen.has(label)) {
                seen.add(label);
                const trigger = wrap ? wrap.querySelector('button') : el;
                missing.push({ el: trigger || el, label });
            }
        });
        return missing;
    }

    function showRequiredModal(missing) {
        const modal = document.getElementById('required-fields-modal');
        const list  = document.getElementById('required-fields-list');
        if (!modal || !list) return;
        if (modal.parentElement !== document.body) document.body.appendChild(modal);

        list.innerHTML = '';
        missing.forEach(m => {
            const li = document.createElement('li');
            li.className = 'flex items-center gap-2';
            li.innerHTML = '<i class="fas fa-circle-exclamation text-amber-500 text-xs"></i>'
                         + '<span>' + m.label + '</span>';
            list.appendChild(li);
        });

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';

        // Simpan field pertama yang kosong untuk di-fokus saat modal ditutup
        window._firstMissingField = missing.length ? missing[0].el : null;
    }

    form.addEventListener('submit', function (e) {
        const missing = collectMissing();
        if (missing.length === 0) return; // semua terisi → lanjut submit
        e.preventDefault();
        e.stopPropagation();
        showRequiredModal(missing);
    });
})();

function closeRequiredModal() {
    const modal = document.getElementById('required-fields-modal');
    if (modal) { modal.classList.add('hidden'); modal.classList.remove('flex'); }
    document.body.style.overflow = '';
    // Fokus + scroll ke field pertama yang kosong
    if (window._firstMissingField) {
        try {
            window._firstMissingField.scrollIntoView({ behavior: 'smooth', block: 'center' });
            window._firstMissingField.focus({ preventScroll: true });
        } catch (e) {}
        window._firstMissingField = null;
    }
}
</script>
