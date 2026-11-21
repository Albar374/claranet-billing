@php
    $fieldLabels = [
        'name'           => 'Nama',
        'whatsapp'       => 'WhatsApp',
        'email'          => 'Email',
        'id_card'        => 'No. KTP',
        'address'        => 'Alamat',
        'zone_id'        => 'Zona',
        'package_id'     => 'Paket',
        'addon_ids'      => 'Addon',
        'billing_date'   => 'Tgl Tagihan',
        'join_date'      => 'Tgl Bergabung',
        'notes'          => 'Catatan',
        'latitude'       => 'Latitude',
        'longitude'      => 'Longitude',
        'ktp_photo'      => 'Foto KTP',
        'photo_house'    => 'Foto Rumah',
        'photo_modem'    => 'Foto Modem',
        'photo_odp'      => 'Foto ODP',
        'photo_fo_power' => 'Foto FO Power',
        'photo_speedtest'=> 'Foto Speedtest',
        'status'         => 'Status',
        'service_status' => 'Status Layanan',
    ];

    $photoFields = ['ktp_photo', 'photo_house', 'photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest'];

    $fmtValue = function($key, $val) use ($photoFields) {
        if ($val === null || $val === '' || $val === []) return '<span class="text-gray-300">—</span>';
        if (in_array($key, $photoFields)) {
            return '<a href="'.asset('storage/'.$val).'" target="_blank" class="inline-flex items-center gap-1 text-blue-600 hover:underline"><img src="'.asset('storage/'.$val).'" class="w-12 h-12 object-cover rounded border border-gray-200"> <span class="text-xs">Lihat</span></a>';
        }
        if ($key === 'package_id') {
            $p = \App\Models\Package::find($val);
            return $p ? e($p->name) . ' <span class="text-gray-400">(Rp '.number_format($p->price, 0, ',', '.').')</span>' : (string) $val;
        }
        if ($key === 'zone_id') {
            $z = \App\Models\Zone::find($val);
            return $z ? e($z->name) : (string) $val;
        }
        if ($key === 'addon_ids' && is_array($val)) {
            if (empty($val)) return '<span class="text-gray-300">—</span>';
            return e(\App\Models\Addon::whereIn('id', $val)->pluck('name')->join(', '));
        }
        if (is_array($val)) return e(json_encode($val));
        return nl2br(e((string) $val));
    };
@endphp

<div class="space-y-5">

    {{-- Action bar (badge + edit/hapus) --}}
    <div class="flex items-center justify-end flex-wrap gap-2">
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium {{ $req->type_color }}">{{ $req->type_label }}</span>
        @if($req->status === 'approved')
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700"><i class="fas fa-check text-[10px]"></i> Disetujui</span>
        @elseif($req->status === 'rejected')
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700"><i class="fas fa-times text-[10px]"></i> Ditolak</span>
        @else
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-700"><i class="fas fa-clock text-[10px]"></i> Menunggu</span>
        @endif
        <button type="button"
                onclick="document.getElementById('modal-edit-request').classList.remove('hidden')"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100">
            <i class="fas fa-edit"></i> Edit
        </button>
        <form method="POST" action="{{ route('kemitraan.request-update.destroy', $req) }}"
              onsubmit="return confirm('Hapus request ini? Tindakan tidak bisa dibatalkan.')" class="inline">
            @csrf @method('DELETE')
            <input type="hidden" name="redirect_to" class="js-redirect-to">
            <button type="submit"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium rounded-lg bg-red-50 text-red-700 border border-red-200 hover:bg-red-100">
                <i class="fas fa-trash"></i> Hapus
            </button>
        </form>
    </div>

    {{-- Info meta --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-sm">
            <div>
                <p class="text-xs text-gray-400 mb-1">Reseller</p>
                <p class="font-medium text-gray-800">{{ $req->reseller?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-1">Pelanggan</p>
                @if($req->customer)
                <p class="font-medium text-gray-800">{{ $req->customer->name }}</p>
                <p class="text-xs text-gray-500 font-mono">{{ $req->customer->customer_id }}</p>
                @else
                <p class="text-gray-400 italic">— Pelanggan baru —</p>
                @endif
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-1">Diajukan</p>
                <p class="font-medium text-gray-800">{{ $req->created_at->format('d M Y H:i') }}</p>
                <p class="text-xs text-gray-500">{{ $req->created_at->diffForHumans() }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-400 mb-1">Direview</p>
                @if($req->reviewed_at)
                <p class="font-medium text-gray-800">{{ $req->reviewed_at->format('d M Y H:i') }}</p>
                <p class="text-xs text-gray-500">oleh {{ $req->reviewer?->name ?? '—' }}</p>
                @else
                <p class="text-gray-300">—</p>
                @endif
            </div>
        </div>

        @if($req->notes)
        <div class="mt-4 pt-4 border-t border-gray-100">
            <p class="text-xs text-gray-400 mb-1">Catatan dari Reseller</p>
            <p class="text-sm text-gray-700 italic">"{{ $req->notes }}"</p>
        </div>
        @endif
        @if($req->admin_notes)
        <div class="mt-4 pt-4 border-t border-gray-100">
            <p class="text-xs text-gray-400 mb-1">Catatan Admin</p>
            <p class="text-sm text-gray-700 italic">"{{ $req->admin_notes }}"</p>
        </div>
        @endif
    </div>

    {{-- Detail permintaan pending invoice --}}
    @if($req->request_type === 'invoice_set_pending')
    @php
        $nd      = $req->new_data ?? [];
        $od      = $req->old_data ?? [];
        $invoice = !empty($nd['invoice_id']) ? \App\Models\Invoice::with('customer')->find($nd['invoice_id']) : null;
        $newDate = $nd['pending_due_date'] ?? null;
        $oldDate = $od['pending_due_date'] ?? null;
        $dueDate = $nd['due_date'] ?? ($od['due_date'] ?? null);
    @endphp
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-clock mr-2 text-orange-500"></i>Detail Pending Jatuh Tempo Invoice</h3>
        </div>
        <div class="px-5 py-4 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-3 text-sm">
            <div>
                <span class="text-gray-500">Invoice</span><br>
                <span class="font-mono font-semibold text-gray-800">{{ $nd['invoice_number'] ?? '—' }}</span>
            </div>
            <div>
                <span class="text-gray-500">Pelanggan</span><br>
                <span class="font-medium text-gray-800">{{ $invoice?->customer?->name ?? '—' }}</span>
            </div>
            <div>
                <span class="text-gray-500">Jatuh Tempo Asli</span><br>
                <span class="text-gray-800">{{ $dueDate ? \Carbon\Carbon::parse($dueDate)->format('d M Y') : '—' }}</span>
            </div>
            <div>
                <span class="text-gray-500">Pending Sebelumnya</span><br>
                <span class="text-gray-800">{{ $oldDate ? \Carbon\Carbon::parse($oldDate)->format('d M Y') : '—' }}</span>
            </div>
            <div class="md:col-span-2 pt-3 mt-1 border-t border-gray-100">
                <span class="text-gray-500 text-xs">Pending Diajukan ke Tanggal</span><br>
                <span class="text-lg font-bold text-orange-600">
                    <i class="fas fa-calendar-day mr-1"></i>
                    {{ $newDate ? \Carbon\Carbon::parse($newDate)->format('d F Y') : '—' }}
                </span>
            </div>
            @if($invoice)
            <div class="md:col-span-2 pt-2 text-xs text-gray-500">
                Status invoice saat ini: <span class="font-medium text-gray-700">{{ ucfirst($invoice->status) }}</span> ·
                Total: <span class="font-medium text-gray-700">Rp {{ number_format($invoice->total_amount, 0, ',', '.') }}</span>
            </div>
            @endif
        </div>
    </div>
    @elseif($req->request_type === 'install_ticket')
    @php
        $nd = $req->new_data ?? [];
        $tekIds = $nd['teknisi_ids'] ?? [];
        $tekNames = empty($tekIds) ? [] : \App\Models\User::whereIn('id', $tekIds)->pluck('name')->all();
        $prospect = !empty($nd['prospect_id']) ? \App\Models\ProspectCustomer::find($nd['prospect_id']) : null;
    @endphp
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-ticket-alt mr-2 text-indigo-500"></i>Detail Permintaan Tiket Pemasangan</h3>
        </div>
        <div class="px-5 py-4 grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-3 text-sm">
            <div><span class="text-gray-500">Calon Pelanggan</span><br><span class="font-medium text-gray-800">{{ $nd['prospect_name'] ?? '—' }}</span></div>
            <div><span class="text-gray-500">Prioritas</span><br><span class="font-medium text-gray-800">{{ ucfirst($nd['priority'] ?? '—') }}</span></div>
            <div class="md:col-span-2"><span class="text-gray-500">Judul Tiket</span><br><span class="font-medium text-gray-800">{{ $nd['title'] ?? '—' }}</span></div>
            <div class="md:col-span-2"><span class="text-gray-500">Deskripsi</span><br><span class="text-gray-700">{{ $nd['description'] ?: '—' }}</span></div>
            <div class="md:col-span-2">
                <span class="text-gray-500">Teknisi Diusulkan</span><br>
                @if(empty($tekNames))
                    <span class="text-gray-400 italic">Tidak ada teknisi dipilih</span>
                @else
                    @foreach($tekNames as $name)
                    <span class="inline-block px-2 py-0.5 bg-indigo-50 text-indigo-700 rounded text-xs mr-1 mt-1">{{ $name }}</span>
                    @endforeach
                @endif
            </div>
            @if($prospect)
            <div class="md:col-span-2 pt-3 mt-3 border-t border-gray-100">
                <p class="text-xs text-gray-400 mb-2">Info Calon Pelanggan</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-2 text-xs">
                    <div><span class="text-gray-500">Alamat:</span> <span class="text-gray-800">{{ $prospect->address ?: '—' }}</span></div>
                    <div><span class="text-gray-500">WhatsApp:</span> <span class="text-gray-800 font-mono">{{ $prospect->whatsapp ?: '—' }}</span></div>
                    <div><span class="text-gray-500">Paket:</span> <span class="text-gray-800">{{ $prospect->package?->name ?: '—' }}</span></div>
                    <div><span class="text-gray-500">Status Prospect:</span> <span class="text-gray-800">{{ ucfirst($prospect->status) }}</span></div>
                </div>
            </div>
            @endif
        </div>
    </div>
    @elseif(in_array($req->request_type, ['create', 'update', 'field_photos', 'technical']))
    @php
        $keys = array_unique(array_merge(
            array_keys($req->old_data ?? []),
            array_keys($req->new_data ?? [])
        ));
        $keys = array_values(array_diff($keys, ['customer_id_suggest']));
        $normVal = function ($v) {
            if (is_null($v))  return '';
            if (is_bool($v))  return $v ? '1' : '0';
            if (is_array($v)) return json_encode($v);
            $s = trim((string) $v);
            if ($s !== '' && is_numeric($s) && strpos($s, '.') !== false) {
                $s = rtrim(rtrim($s, '0'), '.');
            }
            return $s;
        };
        $changedKeys = [];
        foreach ($keys as $k) {
            if ($normVal(data_get($req->old_data, $k)) !== $normVal(data_get($req->new_data, $k))) {
                $changedKeys[] = $k;
            }
        }
        $totalChanged = count($changedKeys);
        $totalFields  = count($keys);
    @endphp
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <div>
                <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-code-compare mr-2 text-blue-500"></i>Perubahan Data</h3>
                <p class="text-xs text-gray-500 mt-0.5">Field yang berubah ditandai dengan badge oranye.</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-100 text-amber-700 text-xs font-semibold">
                    <i class="fas fa-pen-to-square text-[10px]"></i> {{ $totalChanged }} berubah
                </span>
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-gray-100 text-gray-600 text-xs font-medium">
                    dari {{ $totalFields }} field
                </span>
                <label class="inline-flex items-center gap-1.5 ml-1 text-xs text-gray-600 cursor-pointer select-none">
                    <input type="checkbox" onchange="toggleChangedOnly(this)" class="w-3.5 h-3.5 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    Hanya yang berubah
                </label>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm diff-table">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="text-left px-4 py-2 font-medium text-gray-500 text-xs uppercase w-1/4">Field</th>
                        <th class="text-left px-4 py-2 font-medium text-gray-500 text-xs uppercase">Data Lama</th>
                        <th class="text-left px-4 py-2 font-medium text-gray-500 text-xs uppercase">Data Baru</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($keys as $key)
                    @php
                        $old = data_get($req->old_data, $key);
                        $new = data_get($req->new_data, $key);
                        $changed = in_array($key, $changedKeys, true);
                    @endphp
                    <tr data-changed="{{ $changed ? '1' : '0' }}" class="{{ $changed ? 'bg-amber-50' : '' }} transition-colors">
                        <td class="px-4 py-2.5 align-top font-medium text-gray-700 {{ $changed ? 'border-l-4 border-amber-500' : '' }}">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span>{{ $fieldLabels[$key] ?? $key }}</span>
                                @if($changed)
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-500 text-white uppercase tracking-wide">
                                    <i class="fas fa-pen-to-square text-[8px] mr-0.5"></i> Berubah
                                </span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-2.5 align-top text-sm">
                            @if($changed)
                            <div class="inline-block bg-rose-50 text-rose-700 line-through px-2 py-1 rounded text-xs border border-rose-100">
                                {!! $fmtValue($key,$old) !!}
                            </div>
                            @else
                            <span class="text-gray-500">{!! $fmtValue($key,$old) !!}</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 align-top text-sm">
                            @if($changed)
                            <div class="inline-block bg-emerald-50 text-emerald-700 font-semibold px-2 py-1 rounded text-xs border border-emerald-200">
                                {!! $fmtValue($key,$new) !!}
                            </div>
                            @else
                            <span class="text-gray-700">{!! $fmtValue($key,$new) !!}</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @else
    {{-- Status change request --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <h3 class="text-sm font-semibold text-gray-800 mb-3"><i class="fas fa-arrow-right mr-2 text-blue-500"></i>Perubahan Status</h3>
        <div class="flex items-center gap-3">
            <div class="flex-1 text-center p-3 rounded-lg bg-gray-50 border border-gray-200">
                <p class="text-xs text-gray-400 mb-1">Status Lama</p>
                <p class="text-sm font-semibold text-gray-700">{{ ucfirst(str_replace('_',' ', $req->old_data['status'] ?? '—')) }}</p>
            </div>
            <i class="fas fa-arrow-right text-gray-400"></i>
            <div class="flex-1 text-center p-3 rounded-lg bg-blue-50 border border-blue-200">
                <p class="text-xs text-blue-500 mb-1">Status Baru</p>
                <p class="text-sm font-semibold text-blue-700">{{ ucfirst(str_replace('_',' ', $req->new_data['status'] ?? '—')) }}</p>
            </div>
        </div>
    </div>
    @endif

    {{-- Action: Approve/Reject --}}
    @if($req->status === 'pending')
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100">
            <h3 class="text-sm font-semibold text-gray-800"><i class="fas fa-gavel mr-2 text-purple-500"></i>Tindakan Admin</h3>
        </div>
        <div class="p-5 space-y-3">
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Catatan Admin <span class="text-gray-400">(opsional, gunakan textarea ini untuk approve atau reject)</span></label>
                <textarea id="adminNotes" rows="2" maxlength="500" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <form method="POST" action="{{ route('kemitraan.request-update.reject', $req) }}" onsubmit="return prepareSubmit(this)">
                    @csrf
                    <input type="hidden" name="admin_notes" class="admin-notes-hidden">
                    <input type="hidden" name="redirect_to" class="js-redirect-to">
                    <button type="submit" class="px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700">
                        <i class="fas fa-times mr-1"></i> Tolak
                    </button>
                </form>
                <form method="POST" action="{{ route('kemitraan.request-update.approve', $req) }}" onsubmit="return prepareSubmit(this)">
                    @csrf
                    <input type="hidden" name="admin_notes" class="admin-notes-hidden">
                    <input type="hidden" name="redirect_to" class="js-redirect-to">
                    <button type="submit" class="px-4 py-2 bg-emerald-600 text-white text-sm font-medium rounded-lg hover:bg-emerald-700">
                        <i class="fas fa-check mr-1"></i> Setujui &amp; Terapkan
                    </button>
                </form>
            </div>
        </div>
    </div>
    @endif

</div>

{{-- Modal Edit Request (nested; z-index di atas modal detail) --}}
@php
    $nd            = (array) ($req->new_data ?? []);
    $editInitConn  = $nd['connection_type'] ?? ($nd['pppoe_username'] ?? null ? 'pppoe' : ($nd['ip_address'] ?? null ? 'static' : 'pppoe'));
@endphp
<div id="modal-edit-request" class="hidden fixed inset-0 flex items-center justify-center p-4 bg-black/40" style="z-index:2147483646"
     onclick="if(event.target===this) document.getElementById('modal-edit-request').classList.add('hidden')">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[92vh] overflow-y-auto">
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-gray-100 sticky top-0 bg-white z-10">
            <h3 class="font-semibold text-gray-800 text-sm flex items-center gap-2">
                <i class="fas fa-edit text-blue-500"></i> Edit Request #{{ $req->id }} <span class="text-xs text-gray-400 font-normal">— {{ $req->type_label }}</span>
            </h3>
            <button type="button" onclick="document.getElementById('modal-edit-request').classList.add('hidden')" class="text-gray-400 hover:text-gray-700"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST" action="{{ route('kemitraan.request-update.edit', $req) }}" class="p-5 space-y-4" x-data="{ connType: '{{ $editInitConn }}' }">
            @csrf
            @method('PUT')
            <input type="hidden" name="redirect_to" class="js-redirect-to">
            <p class="text-xs text-gray-500 -mt-1">
                <i class="fas fa-info-circle text-blue-500 mr-1"></i>
                Field yang dikosongkan akan dianggap "tidak diubah" (kecuali dipilih dropdown kosong / checkbox dimatikan).
            </p>

            {{-- Data Pribadi --}}
            <fieldset class="border border-gray-200 rounded-lg p-3">
                <legend class="px-2 text-xs font-semibold text-gray-600">Data Pribadi</legend>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Pelanggan</label>
                        <input type="text" name="name" value="{{ $nd['name'] ?? '' }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">WhatsApp</label>
                        <input type="text" name="whatsapp" value="{{ $nd['whatsapp'] ?? '' }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Email</label>
                        <input type="email" name="email" value="{{ $nd['email'] ?? '' }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">NIK</label>
                        <input type="text" name="id_card" value="{{ $nd['id_card'] ?? '' }}" maxlength="30"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Alamat</label>
                        <textarea name="address" rows="2"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ $nd['address'] ?? '' }}</textarea>
                    </div>
                </div>
            </fieldset>

            {{-- Paket & Tagihan --}}
            <fieldset class="border border-gray-200 rounded-lg p-3">
                <legend class="px-2 text-xs font-semibold text-gray-600">Paket & Tagihan</legend>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Paket Internet</label>
                        <select name="package_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Tidak diubah —</option>
                            @foreach($packages as $p)
                            <option value="{{ $p->id }}" @selected(($nd['package_id'] ?? null) == $p->id)>{{ $p->name }} (Rp {{ number_format($p->price, 0, ',', '.') }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Zona</label>
                        <select name="zone_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Tidak diubah —</option>
                            @foreach($zones as $z)
                            <option value="{{ $z->id }}" @selected(($nd['zone_id'] ?? null) == $z->id)>{{ $z->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">ODP</label>
                        <select name="odp_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Tidak diubah —</option>
                            @foreach($odps as $o)
                            <option value="{{ $o->id }}" @selected(($nd['odp_id'] ?? null) == $o->id)>{{ $o->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Bergabung</label>
                        <input type="date" name="join_date" value="{{ $nd['join_date'] ?? '' }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Tanggal Tagihan (1-28)</label>
                        <input type="number" name="billing_date" value="{{ $nd['billing_date'] ?? '' }}" min="1" max="28"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Hari Jatuh Tempo</label>
                        <input type="number" name="invoice_due_days" value="{{ $nd['invoice_due_days'] ?? '' }}" min="1" max="60"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="hidden" name="tax_enabled" value="0">
                            <input type="checkbox" name="tax_enabled" value="1" @checked(!empty($nd['tax_enabled']))
                                   class="w-4 h-4 text-blue-600 rounded border-gray-300 focus:ring-blue-500">
                            <span class="text-xs text-gray-700">Aktifkan PPN</span>
                        </label>
                    </div>
                </div>
            </fieldset>

            {{-- Data Teknis --}}
            <fieldset class="border border-gray-200 rounded-lg p-3">
                <legend class="px-2 text-xs font-semibold text-gray-600">Data Teknis</legend>
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Jenis Koneksi</label>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition-colors"
                                   :class="connType === 'pppoe' ? 'border-blue-500 bg-blue-50' : 'border-gray-200 hover:bg-gray-50'">
                                <input type="radio" name="connection_type" value="pppoe" x-model="connType" class="text-blue-600">
                                <span class="text-xs font-semibold text-gray-800">PPPoE</span>
                            </label>
                            <label class="flex items-center gap-2 px-3 py-2 border rounded-lg cursor-pointer transition-colors"
                                   :class="connType === 'static' ? 'border-purple-500 bg-purple-50' : 'border-gray-200 hover:bg-gray-50'">
                                <input type="radio" name="connection_type" value="static" x-model="connType" class="text-purple-600">
                                <span class="text-xs font-semibold text-gray-800">Static IP</span>
                            </label>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Perangkat MikroTik</label>
                        <select name="mikrotik_device_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Tidak diubah —</option>
                            @foreach($mikrotikDevices as $mt)
                            <option value="{{ $mt->id }}" @selected(($nd['mikrotik_device_id'] ?? null) == $mt->id)>{{ $mt->name }} @if($mt->host)({{ $mt->host }})@endif</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- PPPoE --}}
                    <div x-show="connType === 'pppoe'" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">PPPoE Username</label>
                            <input type="text" name="pppoe_username" value="{{ $nd['pppoe_username'] ?? '' }}" placeholder="user@domain.net"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">PPPoE Password</label>
                            <input type="text" name="pppoe_password" value="{{ $nd['pppoe_password'] ?? '' }}" placeholder="password"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>
                    </div>

                    {{-- Static IP --}}
                    <div x-show="connType === 'static'" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">IP Address</label>
                            <input type="text" name="ip_address" value="{{ $nd['ip_address'] ?? '' }}" placeholder="192.168.1.10"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Netmask</label>
                            <input type="text" name="netmask" value="{{ $nd['netmask'] ?? '' }}" placeholder="255.255.255.0"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Gateway</label>
                            <input type="text" name="gateway" value="{{ $nd['gateway'] ?? '' }}" placeholder="192.168.1.1"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">DNS</label>
                            <input type="text" name="dns" value="{{ $nd['dns'] ?? '' }}" placeholder="8.8.8.8, 1.1.1.1"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-purple-500">
                        </div>
                    </div>
                </div>
            </fieldset>

            {{-- OLT --}}
            <fieldset class="border border-gray-200 rounded-lg p-3">
                <legend class="px-2 text-xs font-semibold text-gray-600">OLT / Modem (opsional)</legend>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">OLT Device</label>
                        <select name="olt_device_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Tidak diubah —</option>
                            @foreach($oltDevices as $olt)
                            <option value="{{ $olt->id }}" @selected(($nd['olt_device_id'] ?? null) == $olt->id)>{{ $olt->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Tipe OLT</label>
                        <select name="olt_type" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                            <option value="">— Tidak diubah —</option>
                            <option value="gpon" @selected(($nd['olt_type'] ?? null) === 'gpon')>GPON</option>
                            <option value="epon" @selected(($nd['olt_type'] ?? null) === 'epon')>EPON</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">OLT Port</label>
                        <input type="text" name="olt_port" value="{{ $nd['olt_port'] ?? '' }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">ONT ID</label>
                        <input type="text" name="olt_ont_id" value="{{ $nd['olt_ont_id'] ?? '' }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">OLT SN</label>
                        <input type="text" name="olt_sn" value="{{ $nd['olt_sn'] ?? '' }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Modem SN</label>
                        <input type="text" name="modem_sn" value="{{ $nd['modem_sn'] ?? '' }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">VLAN</label>
                        <input type="number" name="vlan" value="{{ $nd['vlan'] ?? '' }}"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
            </fieldset>

            {{-- Lokasi --}}
            <fieldset class="border border-gray-200 rounded-lg p-3">
                <legend class="px-2 text-xs font-semibold text-gray-600">Lokasi Instalasi</legend>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Latitude</label>
                        <input type="text" name="latitude" value="{{ $nd['latitude'] ?? '' }}" placeholder="-6.200000"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Longitude</label>
                        <input type="text" name="longitude" value="{{ $nd['longitude'] ?? '' }}" placeholder="106.816666"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                </div>
            </fieldset>

            {{-- Catatan --}}
            <fieldset class="border border-gray-200 rounded-lg p-3">
                <legend class="px-2 text-xs font-semibold text-gray-600">Catatan</legend>
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan Pelanggan</label>
                        <textarea name="notes_customer" rows="2"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ $nd['notes'] ?? '' }}</textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan Reseller (di request)</label>
                        <textarea name="notes" rows="2" maxlength="500"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ $req->notes }}</textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">Catatan Admin</label>
                        <textarea name="admin_notes" rows="2" maxlength="500"
                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ $req->admin_notes }}</textarea>
                    </div>
                </div>
            </fieldset>

            <div class="flex justify-end gap-2 pt-2 border-t border-gray-100 sticky bottom-0 bg-white -mx-5 px-5 -mb-5 pb-5">
                <button type="button" onclick="document.getElementById('modal-edit-request').classList.add('hidden')"
                        class="px-4 py-2 border border-gray-200 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-50">Batal</button>
                <button type="submit" class="px-4 py-2 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700">
                    <i class="fas fa-save mr-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
