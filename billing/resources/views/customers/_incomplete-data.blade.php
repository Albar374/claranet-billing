{{-- Reusable partial: tombol & modal "Data Belum Lengkap" untuk customer detail.
     Param: $customer (App\Models\Customer). Optional: $installationTicket (untuk fallback foto rumah dari prospect).
     Pakai: @include('customers._incomplete-data', ['customer' => $customer])
--}}
@php
    $__cust = $customer;
    $__instTicket = $installationTicket ?? null;

    $__isStaticConn = ($__cust->connection_type ?? null) === 'static'
                    || (empty($__cust->pppoe_username) && !empty($__cust->ip_address));
    $__isPppoeConn  = !$__isStaticConn && (($__cust->connection_type ?? null) === 'pppoe' || !empty($__cust->pppoe_username));
    $__hasOlt       = !empty($__cust->olt_device_id);

    $__missing = [];

    // Data Pribadi
    if (empty($__cust->id_card))   $__missing[] = ['group' => 'Data Pribadi', 'label' => 'NIK / Nomor KTP',         'icon' => 'fa-id-card'];
    if (empty($__cust->email))     $__missing[] = ['group' => 'Data Pribadi', 'label' => 'Email',                   'icon' => 'fa-envelope'];
    if (empty($__cust->whatsapp))  $__missing[] = ['group' => 'Data Pribadi', 'label' => 'Nomor WhatsApp',          'icon' => 'fa-phone'];
    if (empty($__cust->ktp_photo)) $__missing[] = ['group' => 'Data Pribadi', 'label' => 'Foto KTP',                'icon' => 'fa-camera'];

    $__hasHousePhoto = !empty($__cust->photo_house) || !empty(optional(optional($__instTicket)->prospect)->house_photo);
    if (!$__hasHousePhoto) $__missing[] = ['group' => 'Data Pribadi', 'label' => 'Foto Rumah', 'icon' => 'fa-house'];

    // Alamat & Lokasi
    if (empty($__cust->address))   $__missing[] = ['group' => 'Alamat & Lokasi', 'label' => 'Alamat',                       'icon' => 'fa-location-dot'];
    if (empty($__cust->latitude) || empty($__cust->longitude))
                                    $__missing[] = ['group' => 'Alamat & Lokasi', 'label' => 'Titik Koordinat (Latitude/Longitude)', 'icon' => 'fa-map-pin'];

    // Layanan
    if (empty($__cust->package_id)) $__missing[] = ['group' => 'Layanan', 'label' => 'Paket Internet', 'icon' => 'fa-wifi'];

    // Data Teknis - Koneksi
    if ($__isPppoeConn) {
        if (empty($__cust->mikrotik_device_id)) $__missing[] = ['group' => 'Data Teknis', 'label' => 'Mikrotik (Router)',  'icon' => 'fa-server'];
        if (empty($__cust->pppoe_username))     $__missing[] = ['group' => 'Data Teknis', 'label' => 'PPPoE Username',     'icon' => 'fa-user-tag'];
        if (empty($__cust->pppoe_password))     $__missing[] = ['group' => 'Data Teknis', 'label' => 'PPPoE Password',     'icon' => 'fa-key'];
    } elseif ($__isStaticConn) {
        if (empty($__cust->mikrotik_device_id)) $__missing[] = ['group' => 'Data Teknis', 'label' => 'Mikrotik (Router)',  'icon' => 'fa-server'];
        if (empty($__cust->ip_address)) $__missing[] = ['group' => 'Data Teknis', 'label' => 'IP Address', 'icon' => 'fa-network-wired'];
        if (empty($__cust->netmask))    $__missing[] = ['group' => 'Data Teknis', 'label' => 'Netmask',    'icon' => 'fa-network-wired'];
        if (empty($__cust->gateway))    $__missing[] = ['group' => 'Data Teknis', 'label' => 'Gateway',    'icon' => 'fa-network-wired'];
        if (empty($__cust->dns))        $__missing[] = ['group' => 'Data Teknis', 'label' => 'DNS',        'icon' => 'fa-network-wired'];
    } else {
        $__missing[] = ['group' => 'Data Teknis', 'label' => 'Tipe Koneksi (PPPoE / Static)', 'icon' => 'fa-circle-question'];
    }

    if (empty($__cust->vlan)) $__missing[] = ['group' => 'Data Teknis', 'label' => 'VLAN', 'icon' => 'fa-diagram-project'];

    // Infrastruktur
    if (empty($__cust->odp_id)) $__missing[] = ['group' => 'Infrastruktur', 'label' => 'ODP', 'icon' => 'fa-sitemap'];
    if ($__hasOlt) {
        if (empty($__cust->olt_port))   $__missing[] = ['group' => 'Infrastruktur', 'label' => 'OLT Port',         'icon' => 'fa-plug'];
        if (empty($__cust->olt_ont_id)) $__missing[] = ['group' => 'Infrastruktur', 'label' => 'ONT ID',           'icon' => 'fa-hashtag'];
        if (empty($__cust->olt_sn))     $__missing[] = ['group' => 'Infrastruktur', 'label' => 'Serial Number ONU/ONT', 'icon' => 'fa-barcode'];
    }

    // Inventaris
    if (empty($__cust->modem_sn)) $__missing[] = ['group' => 'Inventaris', 'label' => 'Serial Number Modem', 'icon' => 'fa-router'];

    // Data Lapangan (foto-foto)
    if (empty($__cust->photo_modem))     $__missing[] = ['group' => 'Data Lapangan', 'label' => 'Foto Modem',     'icon' => 'fa-camera'];
    if (empty($__cust->photo_odp))       $__missing[] = ['group' => 'Data Lapangan', 'label' => 'Foto ODP',       'icon' => 'fa-camera'];
    if (empty($__cust->photo_fo_power))  $__missing[] = ['group' => 'Data Lapangan', 'label' => 'Foto FO Power',  'icon' => 'fa-camera'];
    if (empty($__cust->photo_speedtest)) $__missing[] = ['group' => 'Data Lapangan', 'label' => 'Foto Speedtest', 'icon' => 'fa-camera'];

    $__missingCount = count($__missing);
    $__grouped      = collect($__missing)->groupBy('group');
@endphp

@if($__missingCount > 0)
<button type="button" onclick="document.getElementById('modal-incomplete-data').classList.remove('hidden')"
        class="inline-flex items-center gap-2 px-4 py-2 bg-amber-50 text-amber-700 text-sm font-medium rounded-xl border border-amber-200 hover:bg-amber-100 transition-colors"
        title="Lihat data yang belum lengkap">
    <i class="fas fa-triangle-exclamation"></i>
    <span class="hidden sm:inline">Data Belum Lengkap</span>
    <span class="ml-0.5 px-1.5 py-0.5 rounded-full bg-amber-500 text-white text-[10px] font-bold leading-none">{{ $__missingCount }}</span>
</button>
@else
<span class="inline-flex items-center gap-2 px-4 py-2 bg-green-50 text-green-700 text-sm font-medium rounded-xl border border-green-200"
      title="Semua data pelanggan sudah terisi">
    <i class="fas fa-circle-check"></i>
    <span class="hidden sm:inline">Data Lengkap</span>
</span>
@endif

{{-- Modal Data Belum Lengkap — z-index dinaikkan ke 100000 agar selalu di paling
     depan (di atas lightbox foto z=99999, mobile bottom-nav z=9990, dst). --}}
<div id="modal-incomplete-data" class="hidden fixed inset-0 bg-black/50 flex items-start justify-center pt-12 sm:pt-16 px-4"
     style="z-index:100000"
     onclick="if(event.target===this) this.classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl max-h-[85vh] overflow-hidden flex flex-col">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 bg-amber-50">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center">
                    <i class="fas fa-triangle-exclamation text-amber-600"></i>
                </div>
                <div>
                    <h3 class="text-base font-semibold text-gray-800">Data Pelanggan Belum Lengkap</h3>
                    <p class="text-xs text-gray-500">
                        @if($__missingCount > 0)
                            {{ $__missingCount }} data masih perlu dilengkapi.
                        @else
                            Semua data sudah terisi.
                        @endif
                    </p>
                </div>
            </div>
            <button type="button" onclick="document.getElementById('modal-incomplete-data').classList.add('hidden')"
                    class="w-8 h-8 rounded-lg hover:bg-amber-100 text-gray-400 hover:text-gray-600 flex items-center justify-center">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div class="px-5 py-4 overflow-y-auto space-y-4">
            @if($__missingCount === 0)
            <div class="text-center py-8 text-gray-500">
                <i class="fas fa-circle-check text-4xl text-green-500 mb-3"></i>
                <p class="text-sm">Tidak ada data yang kurang.</p>
            </div>
            @else
                @foreach($__grouped as $__groupName => $__items)
                <div>
                    <h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-2 flex items-center gap-2">
                        <span class="inline-block w-1.5 h-1.5 bg-amber-500 rounded-full"></span>
                        {{ $__groupName }}
                        <span class="text-gray-400 font-medium normal-case">({{ count($__items) }})</span>
                    </h4>
                    <ul class="space-y-1.5">
                        @foreach($__items as $__item)
                        <li class="flex items-center gap-3 text-sm text-gray-700 bg-gray-50 hover:bg-amber-50 px-3 py-2 rounded-lg transition-colors">
                            <i class="fas {{ $__item['icon'] }} text-amber-500 w-4 text-center"></i>
                            <span class="flex-1">{{ $__item['label'] }}</span>
                            <i class="fas fa-circle-xmark text-red-400 text-xs"></i>
                        </li>
                        @endforeach
                    </ul>
                </div>
                @endforeach
            @endif
        </div>

        <div class="px-5 py-3 border-t border-gray-200 bg-gray-50 flex items-center justify-between gap-2">
            <p class="text-xs text-gray-500 hidden sm:block">Lengkapi data pelanggan agar layanan & laporan akurat.</p>
            <button type="button" onclick="document.getElementById('modal-incomplete-data').classList.add('hidden')"
                    class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 text-sm font-medium rounded-lg ml-auto">
                Tutup
            </button>
        </div>
    </div>
</div>
