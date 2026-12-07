@extends('layouts.app')
@section('title', 'Template WhatsApp')
@section('breadcrumb')
<a href="{{ route('whatsapp.index') }}" class="text-gray-400 hover:text-gray-600">WhatsApp</a>
<span class="mx-2 text-gray-300">/</span>
<span class="text-gray-600">Template Pesan</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Template Pesan WhatsApp</h1>
            <p class="text-gray-500 text-sm mt-1">Template otomatis untuk notifikasi pelanggan</p>
        </div>
        <button type="button" onclick="openAdd()"
                class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Tambah Template
        </button>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">
        <i class="fas fa-check-circle mr-1"></i>{{ session('success') }}
    </div>
    @endif

    {{-- Variabel yang tersedia --}}
    <div class="bg-blue-50 border border-blue-100 rounded-xl p-4">
        <p class="text-xs font-semibold text-blue-700 mb-3">
            <i class="fas fa-info-circle mr-1"></i>Variabel yang tersedia — klik untuk menyalin ke clipboard
        </p>
        @php
        $varGroups = [
            'Pelanggan' => [
                '{nama_pelanggan}'    => 'Nama lengkap pelanggan',
                '{id_pelanggan}'      => 'ID pelanggan',
                '{alamat}'            => 'Alamat pelanggan',
                '{no_hp}'             => 'Nomor WhatsApp',
                '{email}'             => 'Email pelanggan',
                '{paket}'             => 'Nama paket internet',
                '{status}'            => 'Status pelanggan',
                '{tanggal_bergabung}' => 'Tanggal mulai berlangganan',
                '{tanggal_tagihan}'   => 'Tanggal tagihan bulanan',
                '{zona}'              => 'Zona / area pelanggan',
                '{pppoe_username}'    => 'Username PPPoE',
                '{pppoe_password}'    => 'Password PPPoE',
                '{vlan}'              => 'VLAN pelanggan',
                '{nama_isp}'          => 'Nama perusahaan ISP',
            ],
            'Invoice' => [
                '{nomor_invoice}'     => 'Nomor invoice',
                '{periode}'           => 'Periode tagihan (tgl awal – akhir)',
                '{total}'             => 'Total tagihan (tanpa Rp)',
                '{jatuh_tempo}'       => 'Tanggal jatuh tempo',
                '{sisa_hari}'         => 'Sisa hari sebelum jatuh tempo',
                '{link_invoice}'      => 'Link detail invoice publik',
                '{link_bayar}'        => 'Link pembayaran online',
            ],
            'Pembayaran' => [
                '{tanggal_bayar}'     => 'Tanggal & jam pembayaran',
                '{metode_bayar}'      => 'Metode pembayaran',
            ],
            'Tiket Gangguan' => [
                '{nama_teknisi}'      => 'Nama teknisi penerima',
                '{teknisi}'           => 'Semua teknisi ditugaskan (dipisah koma)',
                '{nomor_tiket}'       => 'Nomor tiket',
                '{judul_gangguan}'    => 'Judul / keluhan tiket',
                '{jenis_gangguan}'    => 'Jenis / kategori gangguan',
                '{prioritas}'         => 'Prioritas tiket',
                '{deskripsi}'         => 'Deskripsi detail gangguan',
                '{waktu_lapor}'       => 'Waktu tiket dibuat',
                '{no_hp_pelanggan}'   => 'Nomor HP pelanggan',
                '{alamat_pasang}'     => 'Alamat instalasi pelanggan',
                '{ip_address}'        => 'IP Address pelanggan',
                '{mac_address}'       => 'MAC Address perangkat',
                '{olt_device}'        => 'Nama perangkat OLT',
                '{olt_port}'          => 'Port OLT',
                '{olt_sn}'            => 'Serial Number OLT',
                '{odp}'               => 'Nama ODP',
                '{koordinat}'         => 'Koordinat lokasi (lat,lng)',
                '{link_maps}'         => 'Link Google Maps lokasi',
            ],
            'Tiket Project' => [
                '{nama_teknisi}'      => 'Nama teknisi penerima',
                '{teknisi}'           => 'Semua teknisi project (dipisah koma)',
                '{nomor_project}'     => 'Nomor project (PRJ-…)',
                '{nama_project}'      => 'Nama project',
                '{jenis_project}'     => 'Jenis project (ODP/ODC/FO CUT/Umum)',
                '{prioritas}'         => 'Prioritas project',
                '{status_project}'    => 'Status project',
                '{lokasi}'            => 'Lokasi project',
                '{deskripsi}'         => 'Deskripsi project',
                '{catatan}'           => 'Catatan project',
                '{waktu_mulai}'       => 'Waktu mulai project',
                '{waktu_selesai}'     => 'Target/waktu selesai project',
                '{koordinat}'         => 'Koordinat lokasi (lat,lng)',
                '{link_maps}'         => 'Link Google Maps lokasi',
            ],
            'Tiket Relokasi' => [
                '{nama_teknisi}'      => 'Nama teknisi penerima',
                '{teknisi}'           => 'Semua teknisi ditugaskan (dipisah koma)',
                '{nomor_tiket}'       => 'Nomor tiket relokasi (RLK-…)',
                '{status_tiket}'      => 'Status tiket relokasi',
                '{nama_pelanggan}'    => 'Nama pelanggan',
                '{id_pelanggan}'      => 'ID pelanggan',
                '{no_hp_pelanggan}'   => 'Nomor HP pelanggan',
                '{paket}'             => 'Paket pelanggan',
                '{alamat_lama}'       => 'Alamat lokasi lama',
                '{koordinat_lama}'    => 'Koordinat lokasi lama',
                '{link_maps_lama}'    => 'Link Google Maps lokasi lama',
                '{alamat_baru}'       => 'Alamat lokasi baru',
                '{koordinat}'         => 'Koordinat lokasi baru',
                '{link_maps}'         => 'Link Google Maps lokasi baru',
                '{perubahan}'         => 'Perubahan teknis (Pindah OLT/ODP/Zona/MikroTik)',
                '{olt_device}'        => 'OLT saat ini',
                '{odp}'               => 'ODP saat ini',
                '{catatan}'           => 'Catatan tiket',
                '{waktu_lapor}'       => 'Waktu tiket dibuat',
            ],
            'Request Pemasangan' => [
                '{nomor_request}'     => 'Nomor request pemasangan (#ID)',
                '{tanggal_request}'   => 'Tanggal request dikirim',
                '{nama_sales}'        => 'Nama sales pengirim (publik: Customer Service)',
                '{link_status}'       => 'Link lacak status pendaftaran online',
            ],
        ];
        if (\App\Support\Features\Branch\BranchProfile::enabled()) $varGroups['Cabang'] = ['{cabang}' => 'Nama cabang pelanggan', '{cabang_alamat}' => 'Alamat cabang', '{cabang_wa}' => 'Nomor WA cabang (62xxx)', '{cabang_rekening}' => 'Rekening cabang (satu per baris)']; // MULTI CABANG
        @endphp
        <div class="space-y-3">
            @foreach($varGroups as $group => $vars)
            <div>
                <p class="text-xs font-semibold text-blue-600 mb-1.5">{{ $group }}</p>
                <div class="flex flex-wrap gap-1.5">
                    @foreach($vars as $var => $desc)
                    <button type="button" onclick="copyVar('{{ $var }}')" title="{{ $desc }}"
                            class="var-chip inline-flex items-center gap-1.5 px-2.5 py-1 bg-white border border-blue-200 rounded-lg text-xs hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-colors group">
                        <code class="font-mono font-semibold text-blue-600 group-hover:text-white">{{ $var }}</code>
                        <span class="text-gray-400 group-hover:text-blue-100">{{ $desc }}</span>
                    </button>
                    @endforeach
                </div>
            </div>
            @endforeach
        </div>
        <p class="text-xs text-blue-400 mt-3"><i class="fas fa-mouse-pointer mr-1"></i>Klik variabel untuk menyalin, lalu paste ke body pesan. Saat modal edit terbuka, klik variabel langsung menyisipkan ke kursor.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @forelse($templates as $template)
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 flex flex-col gap-3">
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="font-semibold text-gray-800">{{ $template->name }}</h3>
                    <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                        <span class="text-xs px-2 py-0.5 bg-gray-100 text-gray-600 rounded-full capitalize">{{ $template->type }}</span>
                        @if(($template->message_type ?? 'text') === 'button')
                        <span class="text-xs px-2 py-0.5 bg-purple-100 text-purple-700 rounded-full font-medium">
                            <i class="fas fa-hand-pointer text-[10px] mr-0.5"></i>Tombol
                        </span>
                        @else
                        <span class="text-xs px-2 py-0.5 bg-blue-50 text-blue-600 rounded-full font-medium">
                            <i class="fas fa-comment text-[10px] mr-0.5"></i>Teks
                        </span>
                        @endif
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    @if($template->is_active)
                    <span class="badge-active">Aktif</span>
                    @else
                    <span class="badge-suspended">Nonaktif</span>
                    @endif
                    <button onclick="openEdit({{ $template->id }})"
                            class="p-1.5 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" title="Edit">
                        <i class="fas fa-edit text-sm"></i>
                    </button>
                    <form method="POST" action="{{ route('whatsapp.templates.destroy', $template) }}"
                          onsubmit="return confirm('Hapus template \"{{ addslashes($template->name) }}\"?\nTindakan ini tidak dapat dibatalkan.')">
                        @csrf @method('DELETE')
                        <button type="submit" class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors" title="Hapus">
                            <i class="fas fa-trash text-sm"></i>
                        </button>
                    </form>
                </div>
            </div>
            <div class="bg-gray-50 rounded-xl p-3 text-xs text-gray-700 whitespace-pre-wrap font-mono flex-1">{{ $template->body }}</div>
        </div>
        @empty
        <div class="col-span-2 bg-white rounded-xl shadow-sm border border-gray-100 p-12 text-center">
            <i class="fas fa-file-alt text-gray-300 text-4xl mb-3 block"></i>
            <p class="text-gray-500 text-sm">Belum ada template</p>
            <code class="mt-2 block text-xs text-gray-400">php artisan db:seed</code>
        </div>
        @endforelse
    </div>

</div>

{{-- Modal Tambah Template --}}
<div id="modal-add-tpl" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this)closeAdd()">
    <div class="bg-white rounded-2xl shadow-2xl w-full flex flex-col" style="max-width:680px;max-height:90vh">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 bg-green-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-plus text-green-600"></i>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800 text-sm">Tambah Template Baru</h3>
                    <p class="text-xs text-gray-400">Buat template pesan WhatsApp baru</p>
                </div>
            </div>
            <button type="button" onclick="closeAdd()" class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('whatsapp.templates.store') }}" class="flex-1 overflow-y-auto p-6 space-y-4">
            @csrf

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5 uppercase tracking-wide">Nama Template</label>
                    <input type="text" name="name" required
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5 uppercase tracking-wide">Tipe Notifikasi</label>
                    <select name="type" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-green-500 bg-white">
                        <option value="invoice">invoice — Tagihan</option>
                        <option value="payment_reminder">payment_reminder — Pengingat</option>
                        <option value="payment_confirm">payment_confirm — Konfirmasi Bayar</option>
                        <option value="suspension">suspension — Penangguhan</option>
                        <option value="activation">activation — Aktivasi</option>
                        <option value="ticket_assigned">ticket_assigned — Tiket Teknisi</option>
                        <option value="ticket_install_tech">ticket_install_tech — Pemasangan Teknisi</option>
                        <option value="ticket_complaint_customer">ticket_complaint_customer — Tiket Pelanggan</option>
                        <option value="ticket_install_customer">ticket_install_customer — Pemasangan Pelanggan</option>
                        <option value="ticket_project_tech">ticket_project_tech — Tiket Project Teknisi</option>
                        <option value="ticket_relocation_tech">ticket_relocation_tech — Tiket Relokasi Teknisi</option>
                        <option value="ticket_relocation_customer">ticket_relocation_customer — Tiket Relokasi Pelanggan</option>
                        <option value="otp_login">otp_login — OTP Login Portal</option>
                        <option value="installation_request_received">installation_request_received — Konfirmasi Form Sales</option>
                        <option value="custom">custom — Lainnya</option>
                    </select>
                </div>
            </div>

            {{-- Tipe Pesan --}}
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-2 uppercase tracking-wide">Tipe Pesan</label>
                <div class="grid grid-cols-2 gap-2">
                    <label id="add_msgtype_text_wrap"
                           class="flex items-center gap-3 px-4 py-3 border-2 rounded-xl cursor-pointer transition-all border-blue-500 bg-blue-50">
                        <input type="radio" name="message_type" value="text" checked
                               class="w-4 h-4 text-blue-600" onchange="onAddMsgTypeChange()">
                        <div>
                            <p class="text-sm font-semibold text-gray-800">Pesan Teks</p>
                            <p class="text-xs text-gray-400">Endpoint <code class="font-mono">/send-message</code></p>
                        </div>
                        <i class="fas fa-comment text-blue-500 ml-auto text-lg"></i>
                    </label>
                    <label id="add_msgtype_button_wrap"
                           class="flex items-center gap-3 px-4 py-3 border-2 rounded-xl cursor-pointer transition-all border-gray-200 bg-white">
                        <input type="radio" name="message_type" value="button"
                               class="w-4 h-4 text-purple-600" onchange="onAddMsgTypeChange()">
                        <div>
                            <p class="text-sm font-semibold text-gray-800">Pesan Tombol</p>
                            <p class="text-xs text-gray-400">Endpoint <code class="font-mono">/send-button</code></p>
                        </div>
                        <i class="fas fa-hand-pointer text-purple-500 ml-auto text-lg"></i>
                    </label>
                </div>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Body Pesan</label>
                    <span class="text-xs text-gray-400"><span id="add_char_count">0</span> karakter</span>
                </div>
                <textarea name="body" id="add_body" rows="8" required
                          class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-green-500 resize-none"
                          placeholder="Tulis isi pesan... Gunakan {variabel} untuk data dinamis"
                          oninput="document.getElementById('add_char_count').textContent=this.value.length"></textarea>
            </div>

            {{-- Bagian button (opsional) --}}
            <div id="add_button_section" class="hidden space-y-3 border border-purple-100 bg-purple-50 rounded-xl p-4">
                <p class="text-xs font-bold text-purple-700 uppercase tracking-wider">
                    <i class="fas fa-hand-pointer mr-1"></i> Konfigurasi Pesan Tombol
                </p>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">URL Gambar <span class="text-red-500">*</span></label>
                    <input type="text" name="image_url"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white"
                           placeholder="https://example.com/banner.jpg">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Footer <span class="text-gray-400 font-normal">(opsional)</span></label>
                    <input type="text" name="footer" maxlength="200"
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white"
                           placeholder="Teks footer...">
                </div>
                <p class="text-xs text-purple-500 italic">Tombol dapat ditambahkan setelah template disimpan via tombol Edit.</p>
            </div>

            <div class="flex items-center gap-3 py-2 px-3 bg-gray-50 rounded-xl border border-gray-100">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" checked id="add_active"
                       class="w-4 h-4 text-green-600 rounded border-gray-300 cursor-pointer">
                <label for="add_active" class="text-sm text-gray-700 cursor-pointer flex-1">
                    Template Aktif
                    <span class="text-xs text-gray-400 block">Jika tidak aktif, notifikasi jenis ini tidak akan dikirim</span>
                </label>
            </div>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeAdd()"
                        class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors">Batal</button>
                <button type="submit"
                        class="px-5 py-2 text-sm bg-green-600 text-white rounded-xl hover:bg-green-700 font-semibold transition-colors">
                    <i class="fas fa-plus mr-1.5"></i>Simpan Template
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit Template --}}
<div id="modal-edit-tpl" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:9999;background:rgba(0,0,0,0.5)"
     onclick="if(event.target===this)closeEdit()">
    <div class="bg-white rounded-2xl shadow-2xl w-full flex flex-col" style="max-width:860px;max-height:90vh">

        {{-- Header --}}
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 bg-blue-100 rounded-xl flex items-center justify-center">
                    <i class="fas fa-edit text-blue-600"></i>
                </div>
                <div>
                    <h3 class="font-bold text-gray-800 text-sm">Edit Template</h3>
                    <p class="text-xs text-gray-400" id="tpl_type_label"></p>
                </div>
            </div>
            <button type="button" onclick="closeEdit()" class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors">
                <i class="fas fa-times"></i>
            </button>
        </div>

        {{-- Body: 2 kolom --}}
        <div class="flex flex-1 overflow-hidden">

            {{-- Kiri: form --}}
            <form id="form-edit-tpl" method="POST" action="" class="flex-1 flex flex-col overflow-y-auto p-6 gap-4 border-r border-gray-100" style="min-width:0">
                @csrf
                @method('PUT')

                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5 uppercase tracking-wide">Nama Template</label>
                    <input type="text" name="name" id="tpl_name" required
                           class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                </div>

                {{-- Tipe Pesan --}}
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-2 uppercase tracking-wide">
                        <i class="fas fa-layer-group text-gray-400 mr-1"></i>Tipe Pesan
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        <label id="tpl_msgtype_text_wrap"
                               class="flex items-center gap-3 px-4 py-3 border-2 rounded-xl cursor-pointer transition-all border-blue-500 bg-blue-50">
                            <input type="radio" name="message_type" id="tpl_msgtype_text" value="text" checked
                                   class="w-4 h-4 text-blue-600 border-gray-300 focus:ring-blue-500"
                                   onchange="onMsgTypeChange()">
                            <div>
                                <p class="text-sm font-semibold text-gray-800">Pesan Teks</p>
                                <p class="text-xs text-gray-400 mt-0.5">Endpoint <code class="font-mono">/send-message</code></p>
                            </div>
                            <i class="fas fa-comment text-blue-500 ml-auto text-lg"></i>
                        </label>
                        <label id="tpl_msgtype_button_wrap"
                               class="flex items-center gap-3 px-4 py-3 border-2 rounded-xl cursor-pointer transition-all border-gray-200 bg-white">
                            <input type="radio" name="message_type" id="tpl_msgtype_button" value="button"
                                   class="w-4 h-4 text-purple-600 border-gray-300 focus:ring-purple-500"
                                   onchange="onMsgTypeChange()">
                            <div>
                                <p class="text-sm font-semibold text-gray-800">Pesan Tombol</p>
                                <p class="text-xs text-gray-400 mt-0.5">Endpoint <code class="font-mono">/send-button</code></p>
                            </div>
                            <i class="fas fa-hand-pointer text-purple-500 ml-auto text-lg"></i>
                        </label>
                    </div>
                </div>

                <div class="flex-1 flex flex-col">
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-xs font-semibold text-gray-600 uppercase tracking-wide">Body Pesan</label>
                        <span class="text-xs text-gray-400"><span id="tpl_char_count">0</span> karakter</span>
                    </div>
                    <textarea name="body" id="tpl_body" rows="10" required
                              class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent resize-none flex-1"
                              style="min-height:180px"></textarea>
                </div>

                {{-- Bagian Pesan Tombol (hanya muncul jika tipe = button) --}}
                <div id="tpl_button_section" class="hidden space-y-4 border border-purple-100 bg-purple-50 rounded-xl p-4">
                    <p class="text-xs font-bold text-purple-700 uppercase tracking-wider flex items-center gap-1.5">
                        <i class="fas fa-hand-pointer"></i> Konfigurasi Pesan Tombol
                        <span class="text-purple-400 font-normal normal-case">— hanya untuk gateway PGTWA</span>
                    </p>

                    {{-- Image URL --}}
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5 uppercase tracking-wide">
                            <i class="fas fa-image text-gray-400 mr-1"></i>URL Gambar <span class="text-red-500">*</span>
                            <span class="text-gray-400 font-normal normal-case ml-1">(wajib untuk pesan tombol)</span>
                        </label>
                        <input type="text" name="image_url" id="tpl_image_url"
                               class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white"
                               placeholder="https://example.com/banner.jpg atau {link_gambar}">
                    </div>

                    {{-- Footer --}}
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1.5 uppercase tracking-wide">
                            <i class="fas fa-align-left text-gray-400 mr-1"></i>Footer
                            <span class="text-gray-400 font-normal normal-case ml-1">(opsional)</span>
                        </label>
                        <input type="text" name="footer" id="tpl_footer" maxlength="200"
                               class="w-full px-3 py-2.5 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 bg-white"
                               placeholder="Teks footer...">
                    </div>

                    {{-- Tombol --}}
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-semibold text-gray-600 uppercase tracking-wide">
                                <i class="fas fa-hand-pointer text-gray-400 mr-1"></i>Daftar Tombol
                                <span class="text-gray-400 font-normal normal-case ml-1">(maks 5)</span>
                            </label>
                            <button type="button" onclick="addButton()"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors">
                                <i class="fas fa-plus"></i> Tambah Tombol
                            </button>
                        </div>
                        <div id="btn-list" class="space-y-2"></div>
                        <input type="hidden" name="buttons" id="tpl_buttons_json">
                    </div>
                </div>

                {{-- Status toggle --}}
                <div class="flex items-center gap-3 py-2 px-3 bg-gray-50 rounded-xl border border-gray-100">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" id="tpl_active" value="1"
                           class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500 cursor-pointer">
                    <label for="tpl_active" class="text-sm text-gray-700 cursor-pointer select-none flex-1">
                        Template Aktif
                        <span class="text-xs text-gray-400 block">Jika tidak aktif, notifikasi jenis ini tidak akan dikirim</span>
                    </label>
                    <span id="tpl_active_badge" class="text-xs font-semibold px-2 py-0.5 rounded-full"></span>
                </div>

                {{-- Preview --}}
                <div>
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Preview Pesan</p>
                    <div id="tpl_preview" class="bg-green-50 border border-green-100 rounded-xl p-3 text-xs text-gray-700 whitespace-pre-wrap font-mono" style="min-height:80px;max-height:160px;overflow-y:auto"></div>
                </div>

                <div class="flex justify-end gap-2 pt-1 shrink-0">
                    <button type="button" onclick="closeEdit()"
                            class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors">Batal</button>
                    <button type="submit"
                            class="px-5 py-2 text-sm bg-blue-600 text-white rounded-xl hover:bg-blue-700 font-semibold transition-colors">
                        <i class="fas fa-save mr-1.5"></i>Simpan
                    </button>
                </div>
            </form>

            {{-- Kanan: variabel --}}
            <div class="w-72 shrink-0 overflow-y-auto p-4 bg-gray-50" style="min-width:220px">
                <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">
                    <i class="fas fa-code mr-1"></i>Variabel — klik untuk sisipkan
                </p>
                @foreach($varGroups as $group => $vars)
                <div class="mb-4">
                    <p class="text-xs font-semibold text-blue-600 mb-1.5">{{ $group }}</p>
                    <div class="flex flex-col gap-1">
                        @foreach($vars as $var => $desc)
                        <button type="button" onclick="copyVar('{{ $var }}')" title="{{ $desc }}"
                                class="var-chip text-left flex items-start gap-2 px-2.5 py-1.5 bg-white border border-gray-200 rounded-lg hover:bg-blue-600 hover:border-blue-600 hover:text-white transition-colors group">
                            <code class="font-mono font-semibold text-blue-600 group-hover:text-white text-xs shrink-0">{{ $var }}</code>
                            <span class="text-gray-400 group-hover:text-blue-100 text-xs leading-tight">{{ $desc }}</span>
                        </button>
                        @endforeach
                    </div>
                </div>
                @endforeach
            </div>

        </div>
    </div>
</div>

@push('scripts')
<script>
const TEMPLATES = @json($templates->keyBy('id'));
const ROUTES    = {};
@foreach($templates as $t)
ROUTES[{{ $t->id }}] = '{{ route('whatsapp.templates.update', $t) }}';
@endforeach

const PREVIEW_VARS = {
    '{nama_pelanggan}'   : 'Budi Santoso',
    '{id_pelanggan}'     : '0012345678',
    '{alamat}'           : 'Jl. Melati No. 10 RT 01',
    '{no_hp}'            : '08123456789',
    '{email}'            : 'budi@email.com',
    '{paket}'            : 'Paket 20 Mbps',
    '{status}'           : 'active',
    '{tanggal_bergabung}': '1 Januari 2025',
    '{tanggal_tagihan}'  : '1',
    '{zona}'             : 'Zona A',
    '{pppoe_username}'   : 'budi@isp.net',
    '{pppoe_password}'   : 'rahasia123',
    '{vlan}'             : '100',
    '{nama_isp}'         : 'ISP Pandawa Net',
    '{nomor_invoice}'    : 'INV-202604-00001',
    '{periode}'          : '1 Apr - 30 Apr 2026',
    '{total}'            : '155.000',
    '{jatuh_tempo}'      : '10 April 2026',
    '{sisa_hari}'        : '3',
    '{link_invoice}'     : 'https://isp.net/inv/abc123',
    '{link_bayar}'       : 'https://isp.net/pay/abc123',
    '{tanggal_bayar}'    : '7 April 2026, 14:30',
    '{metode_bayar}'     : 'Transfer Bank',
    // Tiket
    '{nama_teknisi}'     : 'Ahmad Fauzi',
    '{teknisi}'          : 'Ahmad Fauzi, Budi Santoso',
    '{nomor_tiket}'      : 'TKT-20260408-0001',
    '{judul_gangguan}'   : 'Internet mati total',
    '{jenis_gangguan}'   : 'Gangguan Jaringan',
    '{prioritas}'        : 'Tinggi',
    '{deskripsi}'        : 'Pelanggan melaporkan internet tidak bisa konek sejak pagi',
    '{waktu_lapor}'      : '8 Apr 2026, 09:30',
    '{no_hp_pelanggan}'  : '08123456789',
    '{alamat_pasang}'    : 'Jl. Melati No. 10 RT 01',
    '{ip_address}'       : '192.168.10.45',
    '{mac_address}'      : 'AA:BB:CC:DD:EE:FF',
    '{olt_device}'       : 'OLT-ZTE-01',
    '{olt_port}'         : '1/1/3',
    '{olt_sn}'           : 'ZTEG1234ABCD',
    '{odp}'              : 'ODP-MLT-01',
    '{koordinat}'        : '-7.123456,110.654321',
    '{link_maps}'        : 'https://maps.google.com/?q=-7.123456,110.654321',
    // Tiket Project
    '{nomor_project}'    : 'PRJ-20260801-0001',
    '{nama_project}'     : 'Pemasangan ODC Perumahan Melati',
    '{jenis_project}'    : 'ODC',
    '{status_project}'   : 'Dikerjakan',
    '{lokasi}'           : 'Jl. Melati Raya, Sukabumi',
    '{catatan}'          : 'Bawa alat fusion splicer',
    '{waktu_mulai}'      : '1 Agu 2026, 08:00',
    '{waktu_selesai}'    : '1 Agu 2026, 17:00',
    // Tiket Relokasi
    '{status_tiket}'     : 'Pending',
    // Request Pemasangan / Daftar Online
    '{nomor_request}'    : '#123',
    '{tanggal_request}'  : '23 November 2026, 10:15',
    '{nama_sales}'       : 'Customer Service',
    '{link_status}'      : 'https://isp.net/daftar/status/AbC123xYz',
    '{alamat_lama}'      : 'Jl. Melati No. 10 RT 01',
    '{koordinat_lama}'   : '-7.123456,110.654321',
    '{link_maps_lama}'   : 'https://maps.google.com/?q=-7.123456,110.654321',
    '{alamat_baru}'      : 'Jl. Kenanga No. 5 RT 03',
    '{perubahan}'        : 'Pindah ODP (ODP-KNG-02)',
@if(\App\Support\Features\Branch\BranchProfile::enabled())
    '{cabang}': 'Cabang Sukabumi', '{cabang_alamat}': 'Jl. Raya No. 1, Sukabumi', '{cabang_wa}': '6281234567890', '{cabang_rekening}': 'BCA 1234567890 a.n. PT Contoh',
@endif
};

let modalOpen = false;

function copyVar(varName) {
    const textarea = document.getElementById('tpl_body');
    if (modalOpen && textarea) {
        // Sisipkan di posisi kursor textarea
        const start = textarea.selectionStart;
        const end   = textarea.selectionEnd;
        const val   = textarea.value;
        textarea.value = val.substring(0, start) + varName + val.substring(end);
        textarea.selectionStart = textarea.selectionEnd = start + varName.length;
        textarea.focus();
        updatePreview();
        updateCount();
        flashChip(varName);
    } else {
        // Salin ke clipboard
        navigator.clipboard.writeText(varName).then(() => flashChip(varName)).catch(() => {});
    }
}

function flashChip(varName) {
    document.querySelectorAll('.var-chip code').forEach(el => {
        if (el.textContent === varName) {
            el.closest('.var-chip').style.background = '#1d4ed8';
            el.closest('.var-chip').style.color = '#fff';
            setTimeout(() => {
                el.closest('.var-chip').style.background = '';
                el.closest('.var-chip').style.color = '';
            }, 600);
        }
    });
}

function openAdd() {
    document.getElementById('modal-add-tpl').classList.remove('hidden');
}
function closeAdd() {
    document.getElementById('modal-add-tpl').classList.add('hidden');
}
function onAddMsgTypeChange() {
    const val = document.querySelector('#modal-add-tpl input[name="message_type"]:checked')?.value || 'text';
    const section = document.getElementById('add_button_section');
    const textWrap = document.getElementById('add_msgtype_text_wrap');
    const btnWrap  = document.getElementById('add_msgtype_button_wrap');
    const isButton = val === 'button';
    section.classList.toggle('hidden', !isButton);
    textWrap.className = textWrap.className.replace(/border-\S+|bg-\S+/g, '').trim();
    btnWrap.className  = btnWrap.className.replace(/border-\S+|bg-\S+/g, '').trim();
    textWrap.classList.add('border-2', 'rounded-xl', 'cursor-pointer', 'transition-all', 'flex', 'items-center', 'gap-3', 'px-4', 'py-3',
        ...(isButton ? ['border-gray-200','bg-white'] : ['border-blue-500','bg-blue-50']));
    btnWrap.classList.add('border-2', 'rounded-xl', 'cursor-pointer', 'transition-all', 'flex', 'items-center', 'gap-3', 'px-4', 'py-3',
        ...(isButton ? ['border-purple-500','bg-purple-50'] : ['border-gray-200','bg-white']));
}

function openEdit(id) {
    const t = TEMPLATES[id];
    if (!t) return;
    document.getElementById('tpl_name').value       = t.name;
    document.getElementById('tpl_body').value       = t.body;
    document.getElementById('tpl_active').checked   = !!+t.is_active;
    document.getElementById('tpl_type_label').textContent = 'Tipe: ' + t.type;
    document.getElementById('tpl_image_url').value  = t.image_url || '';
    document.getElementById('tpl_footer').value     = t.footer || '';
    document.getElementById('form-edit-tpl').action = ROUTES[id];
    // Tipe pesan
    const msgType = t.message_type || 'text';
    document.getElementById('tpl_msgtype_text').checked   = msgType === 'text';
    document.getElementById('tpl_msgtype_button').checked = msgType === 'button';
    applyMsgType(msgType);
    // Load existing buttons
    loadButtons(t.buttons || []);
    updateActiveBadge();
    updatePreview();
    updateCount();
    document.getElementById('modal-edit-tpl').classList.remove('hidden');
    modalOpen = true;
}

function onMsgTypeChange() {
    const val = document.querySelector('input[name="message_type"]:checked')?.value || 'text';
    applyMsgType(val);
    if (val === 'text') {
        // Reset button fields when switching to text
        loadButtons([]);
        document.getElementById('tpl_image_url').value = '';
        document.getElementById('tpl_footer').value    = '';
    }
}

function applyMsgType(val) {
    const section   = document.getElementById('tpl_button_section');
    const textWrap  = document.getElementById('tpl_msgtype_text_wrap');
    const btnWrap   = document.getElementById('tpl_msgtype_button_wrap');
    const isButton  = val === 'button';
    section.classList.toggle('hidden', !isButton);
    // Style active card
    textWrap.className = textWrap.className.replace(/border-\w+-\d+|bg-\w+-\d+/g, '');
    btnWrap.className  = btnWrap.className.replace(/border-\w+-\d+|bg-\w+-\d+/g, '');
    if (isButton) {
        textWrap.classList.add('border-gray-200', 'bg-white');
        btnWrap.classList.add('border-purple-500', 'bg-purple-50');
    } else {
        textWrap.classList.add('border-blue-500', 'bg-blue-50');
        btnWrap.classList.add('border-gray-200', 'bg-white');
    }
}

function closeEdit() {
    document.getElementById('modal-edit-tpl').classList.add('hidden');
    modalOpen = false;
    // Reset tipe pesan ke default
    document.getElementById('tpl_msgtype_text').checked = true;
    applyMsgType('text');
    loadButtons([]);
}

function updateActiveBadge() {
    const badge   = document.getElementById('tpl_active_badge');
    const checked = document.getElementById('tpl_active').checked;
    badge.textContent = checked ? 'Aktif' : 'Nonaktif';
    badge.className   = checked
        ? 'text-xs font-semibold px-2 py-0.5 rounded-full bg-green-100 text-green-700'
        : 'text-xs font-semibold px-2 py-0.5 rounded-full bg-gray-200 text-gray-500';
}

document.getElementById('tpl_active').addEventListener('change', updateActiveBadge);

function updatePreview() {
    let body = document.getElementById('tpl_body').value;
    for (const [k, v] of Object.entries(PREVIEW_VARS)) {
        body = body.split(k).join(v);
    }
    document.getElementById('tpl_preview').textContent = body;
}

function updateCount() {
    document.getElementById('tpl_char_count').textContent =
        document.getElementById('tpl_body').value.length;
}

document.getElementById('tpl_body').addEventListener('input', () => { updatePreview(); updateCount(); });

// ── Button Builder ────────────────────────────────────────────────────────
const BTN_TYPES = {
    reply: { label: 'Reply',    fields: [] },
    url:   { label: 'URL',      fields: ['url'] },
    call:  { label: 'Telepon',  fields: ['phoneNumber'] },
    copy:  { label: 'Salin',    fields: ['copyCode'] },
};
const BTN_FIELD_LABELS = {
    url:         'URL',
    phoneNumber: 'Nomor Telepon',
    copyCode:    'Teks yang Disalin',
};
const BTN_FIELD_PLACEHOLDERS = {
    url:         '{link_bayar} atau https://...',
    phoneNumber: '{no_hp} atau 62812...',
    copyCode:    '{nomor_invoice} atau teks lain',
};

let buttons = [];

function loadButtons(data) {
    buttons = Array.isArray(data) ? data.map(b => ({ ...b })) : [];
    renderButtons();
}

function addButton() {
    if (buttons.length >= 5) { alert('Maksimal 5 tombol.'); return; }
    buttons.push({ type: 'reply', displayText: '' });
    renderButtons();
}

function removeButton(i) {
    buttons.splice(i, 1);
    renderButtons();
}

function onTypeChange(i, val) {
    buttons[i].type = val;
    // Remove old extra fields
    ['url','phoneNumber','copyCode'].forEach(f => delete buttons[i][f]);
    renderButtons();
}

function onFieldChange(i, field, val) {
    buttons[i][field] = val;
    syncButtonsJson();
}

function onDisplayChange(i, val) {
    buttons[i].displayText = val;
    syncButtonsJson();
}

function syncButtonsJson() {
    document.getElementById('tpl_buttons_json').value = buttons.length ? JSON.stringify(buttons) : '';
}

function renderButtons() {
    syncButtonsJson();
    const list = document.getElementById('btn-list');
    if (!buttons.length) {
        list.innerHTML = '<p class="text-xs text-gray-400 py-2 text-center">Belum ada tombol. Klik "+ Tambah Tombol" untuk menambah.</p>';
        return;
    }
    list.innerHTML = buttons.map((btn, i) => `
        <div class="border border-gray-200 rounded-xl p-3 bg-gray-50 space-y-2">
            <div class="flex items-center gap-2">
                <span class="text-xs text-gray-500 font-semibold w-5 text-center">${i+1}</span>
                <select onchange="onTypeChange(${i}, this.value)"
                        class="px-2 py-1.5 border border-gray-200 rounded-lg text-xs bg-white focus:outline-none focus:ring-1 focus:ring-blue-500 flex-shrink-0">
                    ${Object.entries(BTN_TYPES).map(([val,{label}]) => `<option value="${val}" ${btn.type===val?'selected':''}>${label}</option>`).join('')}
                </select>
                <input type="text" placeholder="Label tombol *" value="${escHtml(btn.displayText||'')}"
                       oninput="onDisplayChange(${i}, this.value)"
                       class="flex-1 px-2 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-1 focus:ring-blue-500">
                <button type="button" onclick="removeButton(${i})"
                        class="p-1 text-gray-400 hover:text-red-500 transition-colors flex-shrink-0" title="Hapus">
                    <i class="fas fa-times text-xs"></i>
                </button>
            </div>
            ${(BTN_TYPES[btn.type]?.fields || []).map(field => `
            <div class="flex items-center gap-2 ml-7">
                <label class="text-xs text-gray-500 w-20 flex-shrink-0">${BTN_FIELD_LABELS[field]}</label>
                <input type="text" placeholder="${BTN_FIELD_PLACEHOLDERS[field]}" value="${escHtml(btn[field]||'')}"
                       oninput="onFieldChange(${i}, '${field}', this.value)"
                       class="flex-1 px-2 py-1.5 border border-gray-200 rounded-lg text-xs focus:outline-none focus:ring-1 focus:ring-blue-500">
            </div>`).join('')}
        </div>
    `).join('');
}

function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// Init empty state
renderButtons();

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') { closeEdit(); closeAdd(); }
});
</script>
@endpush
@endsection
