{{-- Partial body untuk halaman Sales List Pelanggan (shared admin & teknisi).
     $scr = prefix route customers (mis: 'sales.customers' atau 'teknisi.sales.customers')
--}}
@php $publicLink = route('public.sales.form', auth()->user()->sales_token); @endphp

<div class="space-y-4">

    {{-- Card Shareable Link & QR --}}
    <div class="bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-xl p-4">
        <div class="flex items-start gap-4 flex-wrap">
            <div class="flex items-start gap-3 flex-1 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-white text-blue-600 flex items-center justify-center shrink-0 shadow-sm">
                    <i class="fas fa-share-nodes"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <h3 class="text-sm font-semibold text-gray-800">Link Public Sales — Bagikan ke Calon Pelanggan</h3>
                    <p class="text-xs text-gray-600 mt-0.5">Form publik ini akan otomatis mencatat request atas nama Anda.</p>
                    <div class="flex gap-2 mt-2 flex-wrap">
                        <input type="text" id="public-link" value="{{ $publicLink }}" readonly
                               class="flex-1 min-w-[200px] px-3 py-1.5 bg-white border border-blue-200 rounded-lg text-xs font-mono text-gray-700"
                               onclick="this.select()">
                        <button type="button" onclick="copySalesLink()"
                                class="inline-flex items-center gap-1 px-3 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700">
                            <i class="fas fa-copy"></i> Salin
                        </button>
                        <a href="https://api.whatsapp.com/send?text={{ urlencode('Halo, silakan isi form pendaftaran calon pelanggan di sini: ' . $publicLink) }}"
                           target="_blank"
                           class="inline-flex items-center gap-1 px-3 py-1.5 bg-green-600 text-white text-xs font-medium rounded-lg hover:bg-green-700">
                            <i class="fab fa-whatsapp"></i> Share WA
                        </a>
                        <a href="{{ $publicLink }}" target="_blank"
                           class="inline-flex items-center gap-1 px-3 py-1.5 bg-gray-700 text-white text-xs font-medium rounded-lg hover:bg-gray-800">
                            <i class="fas fa-external-link-alt"></i> Buka Form
                        </a>
                        <button type="button" onclick="downloadSalesQr()"
                                class="inline-flex items-center gap-1 px-3 py-1.5 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700">
                            <i class="fas fa-download"></i> QR
                        </button>
                    </div>
                </div>
            </div>
            <div class="flex flex-col items-center gap-1 shrink-0">
                <div class="bg-white rounded-xl p-2.5 shadow-sm border border-blue-100">
                    <div id="sales-qr-container"></div>
                </div>
                <p class="text-[10px] text-gray-500 font-medium">Scan QR untuk buka form</p>
            </div>
        </div>
    </div>

    {{-- Stats --}}
    @php
        $totalCustomers    = $customers->total();
        $pendingProspects  = $prospects->where('status', 'pending')->count();
        $approvedProspects = $prospects->whereIn('status', ['approved', 'ticketed'])->count();
        $activatedCount    = $prospects->where('status', 'activated')->count();
    @endphp
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 px-4 py-3 shadow-sm">
            <p class="text-[10px] text-gray-400 uppercase tracking-wide">Pelanggan Aktif</p>
            <p class="text-2xl font-bold text-blue-600 mt-1">{{ $totalCustomers }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 px-4 py-3 shadow-sm">
            <p class="text-[10px] text-gray-400 uppercase tracking-wide">Calon Pelanggan (Pending)</p>
            <p class="text-2xl font-bold text-amber-600 mt-1">{{ $pendingProspects }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 px-4 py-3 shadow-sm">
            <p class="text-[10px] text-gray-400 uppercase tracking-wide">Approved / Ticketed</p>
            <p class="text-2xl font-bold text-purple-600 mt-1">{{ $approvedProspects }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 px-4 py-3 shadow-sm">
            <p class="text-[10px] text-gray-400 uppercase tracking-wide">Sudah Aktivasi</p>
            <p class="text-2xl font-bold text-green-600 mt-1">{{ $activatedCount }}</p>
        </div>
    </div>

    {{-- Calon Pelanggan (Prospect aktif) --}}
    @if($prospects->isNotEmpty())
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100">
            <h2 class="font-semibold text-sm text-gray-800">
                <i class="fas fa-clock text-amber-500 mr-1.5"></i>Calon Pelanggan dari Sales Anda
            </h2>
            <p class="text-xs text-gray-500 mt-0.5">Belum di-aktivasi sebagai pelanggan resmi.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-2">Tgl Daftar</th>
                        <th class="text-left px-4 py-2">Nama</th>
                        <th class="text-left px-4 py-2">WhatsApp</th>
                        <th class="text-left px-4 py-2">Paket</th>
                        <th class="text-left px-4 py-2">Zona</th>
                        <th class="text-center px-4 py-2">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($prospects as $p)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-xs text-gray-500 whitespace-nowrap">{{ $p->created_at->format('d M Y') }}</td>
                        <td class="px-4 py-2">
                            <div class="text-sm font-medium text-gray-800">{{ $p->name }}</div>
                            @if($p->suggested_customer_id)
                            <div class="text-[11px] text-gray-400 font-mono">ID: {{ $p->suggested_customer_id }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-xs font-mono text-gray-700">{{ $p->whatsapp }}</td>
                        <td class="px-4 py-2 text-xs text-gray-700">{{ $p->package?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-700">{{ $p->zone?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-center">
                            @php
                                [$lbl, $cls] = match($p->status) {
                                    'pending'   => ['Pending',    'bg-yellow-100 text-yellow-700'],
                                    'approved'  => ['Disetujui',  'bg-blue-100 text-blue-700'],
                                    'ticketed'  => ['Tiketed',    'bg-purple-100 text-purple-700'],
                                    'activated' => ['Aktif',      'bg-green-100 text-green-700'],
                                    default     => [$p->status,    'bg-gray-100 text-gray-700'],
                                };
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {{ $cls }}">{{ $lbl }}</span>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    {{-- Pelanggan Aktif --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
            <div>
                <h2 class="font-semibold text-sm text-gray-800">
                    <i class="fas fa-users text-green-500 mr-1.5"></i>Pelanggan Aktif dari Sales Anda
                </h2>
                <p class="text-xs text-gray-500 mt-0.5">{{ $totalCustomers }} pelanggan sudah aktivasi.</p>
            </div>
            <form method="GET" class="flex gap-2 flex-wrap">
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / ID / WA…"
                       class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
                <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-search"></i></button>
                @if(request('q'))
                <a href="{{ route($scr . '.index') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
                @endif
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="text-left px-4 py-2">ID</th>
                        <th class="text-left px-4 py-2">Nama</th>
                        <th class="text-left px-4 py-2">WhatsApp</th>
                        <th class="text-left px-4 py-2">Paket</th>
                        <th class="text-left px-4 py-2">Zona</th>
                        <th class="text-center px-4 py-2">Status</th>
                        <th class="text-left px-4 py-2">Bergabung</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($customers as $c)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2 text-xs font-mono text-blue-600">{{ $c->customer_id }}</td>
                        <td class="px-4 py-2">
                            <div class="text-sm font-medium text-gray-800">{{ $c->name }}</div>
                        </td>
                        <td class="px-4 py-2 text-xs font-mono text-gray-700">
                            @if($c->whatsapp)
                            <a href="https://wa.me/{{ preg_replace('/\D/','',$c->whatsapp) }}" target="_blank"
                               class="text-green-600 hover:underline">
                                <i class="fab fa-whatsapp mr-0.5"></i>{{ $c->whatsapp }}
                            </a>
                            @else — @endif
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-700">{{ $c->package?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-700">{{ $c->zone?->name ?? '—' }}</td>
                        <td class="px-4 py-2 text-center">
                            @php
                                [$lbl, $cls] = match($c->status) {
                                    'active'        => ['Aktif',         'bg-green-100 text-green-700'],
                                    'inactive'      => ['Off Permanen',  'bg-gray-200 text-gray-700'],
                                    'off_sementara' => ['Off Sementara', 'bg-purple-100 text-purple-700'],
                                    default         => [$c->status,       'bg-gray-100 text-gray-700'],
                                };
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {{ $cls }}">{{ $lbl }}</span>
                            @if($c->service_status === 'isolir')
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-red-100 text-red-700 ml-1">Isolir</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-500 whitespace-nowrap">
                            {{ $c->join_date ? \Carbon\Carbon::parse($c->join_date)->format('d M Y') : '—' }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-12 text-center text-gray-400">
                            <i class="fas fa-users text-3xl text-gray-300 block mb-2"></i>
                            <p class="text-sm">Belum ada pelanggan aktif dari sales Anda.</p>
                            <p class="text-xs mt-1">Bagikan link publik di atas untuk mulai mendaftarkan calon pelanggan.</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($customers->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $customers->links() }}</div>
        @endif
    </div>

</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
function copySalesLink() {
    const inp = document.getElementById('public-link');
    inp.select();
    document.execCommand('copy');
    const btn = event.currentTarget;
    const orig = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-check"></i> Tersalin!';
    setTimeout(() => btn.innerHTML = orig, 2000);
}
function downloadSalesQr() {
    const canvas = document.querySelector('#sales-qr-container canvas');
    if (!canvas) return;
    const a = document.createElement('a');
    a.href = canvas.toDataURL('image/png');
    a.download = 'sales-link-qr.png';
    a.click();
}
document.addEventListener('DOMContentLoaded', function() {
    const url = document.getElementById('public-link').value;
    new QRCode(document.getElementById('sales-qr-container'), {
        text: url, width: 84, height: 84, correctLevel: QRCode.CorrectLevel.M,
    });
});
</script>
@endpush
