@extends('layouts.app')
@section('title', 'Qiscus Omnichannel')

@section('content')
<div class="space-y-6">

    {{-- Header --}}
    <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl flex items-center justify-center" style="background:#1565c0">
            <i class="fas fa-comments text-white"></i>
        </div>
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Qiscus Omnichannel</h1>
            <p class="text-sm text-gray-500 mt-0.5">Integrasi WhatsApp Business API via Qiscus</p>
        </div>
    </div>

    {{-- Flash --}}
    @if(session('success'))
    <div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- ── Kolom Kiri: Konfigurasi Gateway ─────────────────── --}}
        <div class="lg:col-span-1 space-y-4">

            {{-- Form Gateway --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                        <i class="fas fa-gear text-blue-500"></i> Konfigurasi Gateway
                    </h3>
                    @if($gateway?->is_active)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700">
                        <span class="w-1.5 h-1.5 bg-green-500 rounded-full"></span> Aktif
                    </span>
                    @endif
                </div>
                <form method="POST" action="{{ route('qiscus.save-gateway') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 mb-1">Nama Gateway</label>
                        <input type="text" name="name" value="{{ $gateway?->name ?? 'Qiscus WA' }}" required
                            class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 mb-1">App ID <span class="text-red-500">*</span></label>
                        <input type="text" name="qiscus_app_id" value="{{ $gateway?->extra['app_id'] ?? '' }}" required
                            placeholder="your-app-id" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <p class="text-xs text-gray-400 mt-1">Settings → App Information</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 mb-1">Channel ID <span class="text-red-500">*</span></label>
                        <input type="number" name="qiscus_channel_id" value="{{ $gateway?->extra['channel_id'] ?? '' }}" required
                            placeholder="12345" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <p class="text-xs text-red-400 mt-1 font-medium">Harus angka — dari Integration → WhatsApp</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 mb-1">Secret Key <span class="text-red-500">*</span></label>
                        <input type="text" name="api_key" value="{{ $gateway?->api_key ?? '' }}" required
                            placeholder="secret key" class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="flex items-center gap-4 pt-1">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" {{ $gateway?->is_active ? 'checked' : '' }}
                                class="w-4 h-4 text-blue-600 rounded border-gray-300">
                            <span class="text-xs text-gray-700">Aktif</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="is_default" value="1" {{ $gateway?->is_default ? 'checked' : '' }}
                                class="w-4 h-4 text-blue-600 rounded border-gray-300">
                            <span class="text-xs text-gray-700">Jadikan Default</span>
                        </label>
                    </div>
                    <div class="flex gap-2 pt-1">
                        <button type="submit"
                            style="background:#1565c0;color:#fff;padding:7px 16px;border-radius:10px;font-size:13px;font-weight:600;border:none;cursor:pointer;flex:1">
                            <i class="fas fa-save mr-1"></i> Simpan
                        </button>
                        @if($gateway)
                        <button type="button" onclick="testConnection()"
                            class="px-3 py-2 border border-gray-300 rounded-xl text-xs text-gray-600 hover:bg-gray-50" title="Test Koneksi">
                            <i class="fas fa-plug"></i>
                        </button>
                        @endif
                    </div>
                </form>
            </div>

            {{-- Panduan --}}
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
                <p class="text-xs font-semibold text-blue-700 mb-2"><i class="fas fa-info-circle mr-1"></i> Cara mendapatkan kredensial</p>
                <ol class="text-xs text-blue-600 space-y-1 list-decimal list-inside">
                    <li>Login ke Qiscus Omnichannel Dashboard</li>
                    <li><strong>App ID & Secret Key:</strong> Settings → App Information</li>
                    <li><strong>Channel ID:</strong> Integration → WhatsApp</li>
                    <li>Buat & setujui template di <strong>WhatsApp Business Manager</strong></li>
                </ol>
            </div>

            {{-- API Reference --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
                <p class="text-xs font-semibold text-gray-500 mb-2">Endpoint</p>
                <p class="text-xs font-mono text-gray-600 break-all bg-gray-50 rounded-lg p-2">
                    POST omnichannel.qiscus.com/whatsapp/v1/<span class="text-blue-600">{app_id}</span>/<span class="text-blue-600">{channel_id}</span>/messages
                </p>
            </div>
        </div>

        {{-- ── Kolom Kanan: Tabel Template Notifikasi ───────────── --}}
        <div class="lg:col-span-2">
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h3 class="font-semibold text-gray-800 flex items-center gap-2">
                            <i class="fas fa-layer-group text-purple-500"></i> Template per Jenis Notifikasi
                        </h3>
                        <p class="text-xs text-gray-400 mt-0.5">Setiap notifikasi menggunakan template WhatsApp yang berbeda</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('qiscus.save-templates') }}">
                    @csrf
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="border-b border-gray-100 bg-gray-50">
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase w-40">Jenis Notifikasi</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Nama Template</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Namespace</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase w-20">Bahasa</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Urutan Parameter {{1}},{{2}},...
                                        <span class="ml-1 text-gray-400 font-normal normal-case">pisah koma</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                @foreach($channels as $ch)
                                @php
                                    $icon = match($ch->notification_type) {
                                        'invoice'           => ['fa-receipt',            'text-blue-500',   'bg-blue-50'],
                                        'payment_confirm'   => ['fa-money-bill-wave',    'text-green-500',  'bg-green-50'],
                                        'suspension'        => ['fa-ban',               'text-red-500',    'bg-red-50'],
                                        'isolir_broadcast'  => ['fa-tower-broadcast',    'text-red-500',    'bg-red-50'],
                                        'ticket_install'    => ['fa-screwdriver-wrench', 'text-yellow-600', 'bg-yellow-50'],
                                        'ticket_complaint'  => ['fa-ticket',            'text-orange-500', 'bg-orange-50'],
                                        'customer_inactive' => ['fa-user-slash',        'text-slate-500',  'bg-slate-50'],
                                        'customer_active'   => ['fa-user-check',        'text-teal-500',   'bg-teal-50'],
                                        default             => ['fa-bell',              'text-gray-400',   'bg-gray-50'],
                                    };
                                    $availableVars = match($ch->notification_type) {
                                        'invoice'           => 'nama_pelanggan, nomor_invoice, periode, total, jatuh_tempo, link_bayar, link_invoice, nama_isp',
                                        'payment_confirm'   => 'nama_pelanggan, nomor_invoice, total, tanggal_bayar, metode_bayar, nama_isp',
                                        'suspension'        => 'nama_pelanggan, nomor_invoice, total, periode, jatuh_tempo, link_bayar, link_invoice, nama_isp',
                                        'isolir_broadcast'  => 'nama_pelanggan, id_pelanggan, paket, zona, total_tunggakan, jumlah_tagihan, nomor_invoice, total, jatuh_tempo, link_bayar, link_invoice, nama_isp',
                                        'customer_inactive' => 'nama_pelanggan, id_pelanggan, paket, pppoe_username, zona, nama_isp',
                                        'customer_active'   => 'nama_pelanggan, id_pelanggan, paket, pppoe_username, zona, nama_isp',
                                        default             => 'nama_pelanggan, nama_isp',
                                    };
                                    $storedParams = $ch->qiscus_template_params
                                        ? implode(', ', json_decode($ch->qiscus_template_params, true) ?? [])
                                        : '';
                                @endphp
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-2">
                                            <div class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 {{ $icon[2] }}">
                                                <i class="fas {{ $icon[0] }} text-xs {{ $icon[1] }}"></i>
                                            </div>
                                            <span class="text-sm font-medium text-gray-700">{{ $ch->label }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <input type="text"
                                            name="templates[{{ $ch->id }}][template_name]"
                                            value="{{ $ch->qiscus_template_name }}"
                                            placeholder="cth: tagihan_internet"
                                            class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                                    </td>
                                    <td class="px-4 py-3">
                                        <input type="text"
                                            name="templates[{{ $ch->id }}][template_namespace]"
                                            value="{{ $ch->qiscus_template_namespace }}"
                                            placeholder="xxxxxxxx-xxxx-xxxx-xxxx"
                                            class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono text-xs focus:outline-none focus:ring-2 focus:ring-purple-400">
                                    </td>
                                    <td class="px-4 py-3">
                                        <select name="templates[{{ $ch->id }}][language_code]"
                                            class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-400 bg-white">
                                            <option value="id" {{ ($ch->qiscus_language_code ?? 'id') === 'id' ? 'selected' : '' }}>id</option>
                                            <option value="en" {{ ($ch->qiscus_language_code ?? '') === 'en' ? 'selected' : '' }}>en</option>
                                        </select>
                                    </td>
                                    <td class="px-4 py-3">
                                        <input type="text"
                                            name="templates[{{ $ch->id }}][params]"
                                            value="{{ $storedParams }}"
                                            placeholder="{{ $availableVars }}"
                                            class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-400">
                                        <p class="text-xs text-gray-400 mt-1">Variabel tersedia: <span class="font-mono">{{ $availableVars }}</span></p>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-5 py-4 border-t border-gray-100 flex items-center justify-between">
                        <p class="text-xs text-gray-400">
                            <i class="fas fa-lightbulb text-yellow-400 mr-1"></i>
                            Template harus sudah disetujui WhatsApp & memiliki minimal 1 parameter body text (<code class="bg-gray-100 px-1 rounded">&#123;&#123;1&#125;&#125;</code>)
                        </p>
                        <button type="submit"
                            style="background:#7c3aed;color:#fff;padding:8px 20px;border-radius:10px;font-size:13px;font-weight:600;border:none;cursor:pointer">
                            <i class="fas fa-save mr-1.5"></i> Simpan Template
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Card Variabel Tersedia --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center gap-2">
            <i class="fas fa-tags text-teal-500"></i>
            <h3 class="font-semibold text-gray-800">Variabel Tersedia untuk Parameter Template</h3>
            <span class="text-xs text-gray-400 ml-1">— klik untuk salin</span>
        </div>
        <div class="p-5 space-y-5">

            {{-- Data Pelanggan --}}
            <div>
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fas fa-user text-blue-400"></i> Data Pelanggan
                </p>
                <div class="flex flex-wrap gap-2">
                    @foreach([
                        'nama_pelanggan'  => 'Nama pelanggan',
                        'id_pelanggan'    => 'ID pelanggan',
                        'alamat'          => 'Alamat instalasi',
                        'no_hp'           => 'Nomor WhatsApp',
                        'email'           => 'Email',
                        'paket'           => 'Nama paket internet',
                        'status'          => 'Status pelanggan (active/suspended)',
                        'tanggal_bergabung' => 'Tanggal bergabung',
                        'tanggal_tagihan' => 'Tanggal tagihan bulanan',
                        'zona'            => 'Zona / area',
                        'pppoe_username'  => 'Username PPPoE',
                    ] as $var => $desc)
                    <button type="button" onclick="copyVar('{{ $var }}')"
                        class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-lg text-xs font-mono transition-colors"
                        title="{{ $desc }}">
                        {{ $var }}
                    </button>
                    @endforeach
                </div>
            </div>

            {{-- Data Invoice --}}
            <div>
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fas fa-receipt text-green-400"></i> Data Invoice / Tagihan
                </p>
                <div class="flex flex-wrap gap-2">
                    @foreach([
                        'nomor_invoice'  => 'Nomor invoice',
                        'periode'        => 'Periode tagihan (D MMM - D MMM YYYY)',
                        'total'          => 'Total tagihan (format Rp)',
                        'jatuh_tempo'    => 'Tanggal jatuh tempo',
                        'link_bayar'     => 'Link langsung ke halaman pembayaran DOKU',
                        'link_invoice'   => 'Link halaman detail invoice (view only)',
                    ] as $var => $desc)
                    <button type="button" onclick="copyVar('{{ $var }}')"
                        class="inline-flex items-center gap-1 px-2.5 py-1 bg-green-50 hover:bg-green-100 text-green-700 rounded-lg text-xs font-mono transition-colors"
                        title="{{ $desc }}">
                        {{ $var }}
                    </button>
                    @endforeach
                </div>
            </div>

            {{-- Data Pembayaran --}}
            <div>
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fas fa-money-bill-wave text-purple-400"></i> Data Pembayaran
                </p>
                <div class="flex flex-wrap gap-2">
                    @foreach([
                        'tanggal_bayar'  => 'Tanggal pembayaran',
                        'metode_bayar'   => 'Metode pembayaran (Cash, Transfer, DOKU, dll)',
                    ] as $var => $desc)
                    <button type="button" onclick="copyVar('{{ $var }}')"
                        class="inline-flex items-center gap-1 px-2.5 py-1 bg-purple-50 hover:bg-purple-100 text-purple-700 rounded-lg text-xs font-mono transition-colors"
                        title="{{ $desc }}">
                        {{ $var }}
                    </button>
                    @endforeach
                </div>
            </div>

            {{-- Data ISP --}}
            <div>
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                    <i class="fas fa-building text-orange-400"></i> Data ISP / Sistem
                </p>
                <div class="flex flex-wrap gap-2">
                    @foreach([
                        'nama_isp'  => 'Nama perusahaan ISP',
                    ] as $var => $desc)
                    <button type="button" onclick="copyVar('{{ $var }}')"
                        class="inline-flex items-center gap-1 px-2.5 py-1 bg-orange-50 hover:bg-orange-100 text-orange-700 rounded-lg text-xs font-mono transition-colors"
                        title="{{ $desc }}">
                        {{ $var }}
                    </button>
                    @endforeach
                </div>
            </div>

            <p class="text-xs text-gray-400 pt-1">
                <i class="fas fa-info-circle mr-1"></i>
                Isi kolom <strong>Urutan Parameter</strong> dengan nama variabel di atas, pisah koma sesuai urutan <code class="bg-gray-100 px-1 rounded">&#123;&#123;1&#125;&#125;</code>, <code class="bg-gray-100 px-1 rounded">&#123;&#123;2&#125;&#125;</code>, dst di template WhatsApp Business Manager.
                Contoh: <code class="bg-gray-100 px-1 rounded text-gray-600">nama_pelanggan, nomor_invoice, total, jatuh_tempo, link_bayar</code>
            </p>
        </div>
    </div>

</div>

{{-- Toast --}}
<div id="test-toast" class="fixed bottom-6 right-6 z-50 hidden max-w-sm">
    <div id="test-toast-inner" class="px-4 py-3 rounded-xl shadow-lg text-sm font-medium flex items-start gap-2"></div>
</div>

@push('scripts')
<script>
function testConnection() {
    const btn = event.currentTarget;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

    fetch('{{ route('qiscus.test') }}', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/json',
        },
    })
    .then(r => r.json())
    .then(d => showToast(d.success, d.message))
    .catch(() => showToast(false, 'Gagal menghubungi server'))
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-plug"></i>';
    });
}

function copyVar(name) {
    navigator.clipboard.writeText(name).then(() => {
        showToast(true, '"' + name + '" disalin ke clipboard');
    }).catch(() => {
        showToast(false, 'Gagal menyalin');
    });
}

function showToast(success, msg) {
    const toast = document.getElementById('test-toast');
    const inner = document.getElementById('test-toast-inner');
    inner.className = `px-4 py-3 rounded-xl shadow-lg text-sm font-medium flex items-start gap-2 ${success ? 'bg-green-600 text-white' : 'bg-red-600 text-white'}`;
    inner.innerHTML = `<i class="fas fa-${success ? 'check-circle' : 'exclamation-circle'} mt-0.5 shrink-0"></i><span>${msg}</span>`;
    toast.classList.remove('hidden');
    setTimeout(() => toast.classList.add('hidden'), 5000);
}
</script>
@endpush
@endsection
