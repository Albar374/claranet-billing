{{-- Partial body untuk halaman Sales Request Pemasangan (shared admin & teknisi) --}}
@php $publicLink = route('public.sales.form', auth()->user()->sales_token); @endphp

{{-- Card Shareable Link --}}
<div class="bg-gradient-to-r from-blue-50 to-indigo-50 border border-blue-200 rounded-xl p-4 mb-4">
    <div class="flex items-start gap-4 flex-wrap">
        <div class="flex items-start gap-3 flex-1 min-w-0">
            <div class="w-10 h-10 rounded-xl bg-white text-blue-600 flex items-center justify-center shrink-0 shadow-sm">
                <i class="fas fa-share-nodes"></i>
            </div>
            <div class="flex-1 min-w-0">
                <h3 class="text-sm font-semibold text-gray-800">Link Public Sales — Bagikan ke Calon Pelanggan</h3>
                <p class="text-xs text-gray-600 mt-0.5">Setiap request yang masuk lewat link ini otomatis tercatat atas nama Anda.</p>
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

<div class="bg-white rounded-xl border border-gray-200 shadow-sm">
    <div class="px-5 py-3 flex items-center justify-between flex-wrap gap-2">
        <div>
            <h2 class="font-semibold">Request Calon Pelanggan Saya</h2>
            <p class="text-xs text-gray-500 mt-0.5">{{ $requests->total() }} request. Semua request akan muncul di menu Request Pemasangan admin.</p>
        </div>
        <a href="{{ route($sr . '.create') }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg hover:bg-blue-700 transition-colors">
            <i class="fas fa-plus"></i> Buat Request Baru
        </a>
    </div>

    <form method="GET" class="p-4 flex flex-wrap gap-2 border-t border-gray-100">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / WA / alamat…"
               class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm flex-1 min-w-[240px]">
        <select name="status" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <option value="">— Semua Status —</option>
            <option value="pending"   @selected(request('status')==='pending')>Pending</option>
            <option value="processed" @selected(request('status')==='processed')>Diproses</option>
            <option value="rejected"  @selected(request('status')==='rejected')>Ditolak</option>
        </select>
        <button class="px-3 py-1.5 rounded-lg bg-gray-700 text-white text-sm hover:bg-gray-800"><i class="fas fa-filter"></i></button>
        @if (request()->hasAny(['q','status']))
            <a href="{{ route($sr . '.index') }}" class="px-3 py-1.5 rounded-lg border border-gray-300 text-sm hover:bg-gray-50">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th class="text-left px-4 py-1">Tanggal</th>
                    <th class="text-left px-4 py-1">Nama</th>
                    <th class="text-left px-4 py-1">WhatsApp</th>
                    <th class="text-left px-4 py-1">Alamat</th>
                    <th class="text-left px-4 py-1">Paket</th>
                    <th class="text-center px-4 py-1">Status</th>
                    <th class="px-4 py-1"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($requests as $r)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-1 text-xs text-gray-500 whitespace-nowrap">{{ $r->created_at->format('d M Y H:i') }}</td>
                        <td class="px-4 py-1">
                            <div class="text-xs font-medium text-gray-800">{{ $r->name }}</div>
                            @if ($r->email)
                            <div class="text-[11px] text-gray-500">{{ $r->email }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-1 text-xs">
                            <a href="https://wa.me/{{ preg_replace('/\D/','',$r->whatsapp) }}" target="_blank"
                               class="inline-flex items-center gap-1 text-green-600 hover:underline">
                                <i class="fab fa-whatsapp"></i> {{ $r->whatsapp }}
                            </a>
                        </td>
                        <td class="px-4 py-1 text-xs text-gray-600 max-w-xs">
                            <span class="block truncate max-w-[240px]" title="{{ $r->address }}">{{ $r->address }}</span>
                        </td>
                        <td class="px-4 py-1 text-xs text-gray-600">{{ $r->package?->name ?? '—' }}</td>
                        <td class="px-4 py-1 text-center">
                            @php
                                [$lbl, $cls] = match($r->status) {
                                    'processed' => ['Diproses', 'bg-green-100 text-green-700'],
                                    'rejected'  => ['Ditolak',  'bg-red-100 text-red-700'],
                                    default     => ['Pending',  'bg-yellow-100 text-yellow-700'],
                                };
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-medium rounded-full {{ $cls }}">{{ $lbl }}</span>
                        </td>
                        <td class="px-4 py-1 text-center">
                            <a href="{{ route($sr . '.show', $r) }}"
                               class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 text-blue-600 text-[11px] font-medium rounded-lg hover:bg-blue-100 transition-colors">
                                <i class="fas fa-eye text-[10px]"></i> Detail
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center py-10 text-gray-400">
                        <i class="fas fa-user-plus text-3xl mb-2 block"></i>
                        Belum ada request pelanggan.
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="p-4 border-t border-gray-200">{{ $requests->links() }}</div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
const salesQrCode = new QRCode(document.getElementById('sales-qr-container'), {
    text: '{{ $publicLink }}',
    width: 120,
    height: 120,
    colorDark: '#1e3a8a',
    colorLight: '#ffffff',
    correctLevel: QRCode.CorrectLevel.M
});

function copySalesLink() {
    const el = document.getElementById('public-link');
    el.select();
    navigator.clipboard.writeText(el.value).then(() => {
        const btn = event.currentTarget;
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-check"></i> Tersalin!';
        setTimeout(() => btn.innerHTML = orig, 2000);
    });
}

function downloadSalesQr() {
    const canvas = document.querySelector('#sales-qr-container canvas');
    if (!canvas) return;
    const a = document.createElement('a');
    a.download = 'sales-qr.png';
    a.href = canvas.toDataURL('image/png');
    a.click();
}
</script>
@endpush
