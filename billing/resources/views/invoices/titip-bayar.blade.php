@extends('layouts.app')
@section('title', 'Titip Bayar')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-receipt mr-1"></i> Invoice</span>
<span class="mx-1 text-gray-300">/</span>
<span class="text-gray-700">Titip Bayar</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Titip Bayar</h1>
            <p class="text-gray-500 text-sm mt-1">Daftar invoice yang dibayar lewat titipan pihak ketiga</p>
        </div>
    </div>

    @if(session('success'))
    <div class="px-4 py-2.5 bg-green-50 border border-green-200 text-green-700 text-sm rounded-xl">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="px-4 py-2.5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">{{ session('error') }}</div>
    @endif

    {{-- Statistik --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center gap-2 text-gray-500 text-xs font-medium"><i class="fas fa-hand-holding-dollar text-amber-500"></i> Total Titip Bayar</div>
            <div class="mt-1.5 text-xl font-bold text-gray-800">{{ number_format($stats['total']) }}</div>
            <div class="text-xs text-gray-400">Rp {{ number_format($stats['total_amount'], 0, ',', '.') }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center gap-2 text-gray-500 text-xs font-medium"><i class="fas fa-clock text-amber-500"></i> Belum Disetor</div>
            <div class="mt-1.5 text-xl font-bold text-amber-600">{{ number_format($stats['unsettled']) }}</div>
            <div class="text-xs text-gray-400">Rp {{ number_format($stats['unsettled_amount'], 0, ',', '.') }}</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 p-4">
            <div class="flex items-center gap-2 text-gray-500 text-xs font-medium"><i class="fas fa-check-circle text-emerald-500"></i> Sudah Disetor</div>
            <div class="mt-1.5 text-xl font-bold text-emerald-600">{{ number_format($stats['settled']) }}</div>
            <div class="text-xs text-gray-400">Rp {{ number_format($stats['settled_amount'], 0, ',', '.') }}</div>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ route('invoices.titip-bayar') }}" class="flex items-center gap-2 flex-wrap">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari invoice / pelanggan / penitip..."
               class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-64">
        <select name="month" onchange="this.form.submit()" title="Filter bulan (tanggal titip)"
                class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="" @selected(request('month')==='')>Semua Bulan</option>
            @foreach($months as $mo)
            <option value="{{ $mo['value'] }}" @selected(request('month')===$mo['value'])>{{ $mo['label'] }}</option>
            @endforeach
        </select>
        <select name="settle" onchange="this.form.submit()"
                class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="" @selected(request('settle')==='')>Semua Status</option>
            <option value="unsettled" @selected(request('settle')==='unsettled')>Belum Disetor</option>
            <option value="settled" @selected(request('settle')==='settled')>Sudah Disetor</option>
        </select>
        <select name="owner" onchange="this.form.submit()"
                class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="" @selected(request('owner')==='')>Semua Pemilik</option>
            <option value="isp" @selected(request('owner')==='isp')>ISP</option>
            <option value="reseller" @selected(request('owner')==='reseller')>Reseller</option>
        </select>
        @if(request('owner') === 'reseller')
        <select name="reseller_id" onchange="this.form.submit()" title="Filter per reseller"
                class="px-3 py-2 border border-gray-200 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="" @selected((string) request('reseller_id')==='')>Semua Reseller</option>
            @foreach($resellers as $rs)
            <option value="{{ $rs->id }}" @selected((string) request('reseller_id')===(string) $rs->id)>{{ $rs->name }}</option>
            @endforeach
        </select>
        @endif
        <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
            <i class="fas fa-search mr-1"></i> Cari
        </button>
        {{-- Export ke Excel mengikuti filter aktif (search/month/settle/owner/reseller). --}}
        <a href="{{ route('invoices.titip-bayar.export', request()->only(['search', 'month', 'settle', 'owner', 'reseller_id'])) }}"
           class="px-4 py-2 bg-emerald-600 text-white text-sm font-medium rounded-lg hover:bg-emerald-700">
            <i class="fas fa-file-excel mr-1"></i> Export Excel
        </a>
        @if(request('search') || request('settle') || request('owner') || request('month') || request('reseller_id'))
        <a href="{{ route('invoices.titip-bayar') }}" class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700">Reset</a>
        @endif
    </form>

    {{-- Tabel --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-2.5 text-left font-semibold">Invoice</th>
                        <th class="px-4 py-2.5 text-left font-semibold">Pelanggan</th>
                        <th class="px-4 py-2.5 text-left font-semibold">Dititipkan Oleh</th>
                        <th class="px-4 py-2.5 text-right font-semibold">Nominal</th>
                        <th class="px-4 py-2.5 text-left font-semibold">Tgl Bayar</th>
                        <th class="px-4 py-2.5 text-left font-semibold">Status Setoran</th>
                        <th class="px-4 py-2.5 text-center font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($invoices as $inv)
                        @php
                            $titipUnsettled = $inv->unsettled_titip_payment;
                            $titipSettled   = $inv->settled_titip_payment;
                            $titip          = $titipUnsettled ?? $titipSettled;
                        @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5">
                                <a href="{{ route('invoices.show', $inv) }}" class="font-medium text-blue-600 hover:underline">{{ $inv->invoice_number }}</a>
                            </td>
                            <td class="px-4 py-2.5">
                                <div class="font-medium text-gray-800 flex items-center gap-1.5">
                                    <span>{{ $inv->customer?->name ?? '—' }}</span>
                                    @if($inv->customer?->reseller_id)
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-purple-100 text-purple-700"
                                          @if($inv->customer->reseller) title="Reseller: {{ $inv->customer->reseller->name }}" @endif>
                                        <i class="fas fa-handshake text-[9px]"></i> Reseller
                                    </span>
                                    @else
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-semibold bg-sky-100 text-sky-700">
                                        <i class="fas fa-building text-[9px]"></i> ISP
                                    </span>
                                    @endif
                                </div>
                                <div class="text-xs text-gray-400">
                                    {{ $inv->customer?->customer_id }}
                                    @if($inv->customer?->reseller_id && $inv->customer->reseller)
                                    <span class="text-purple-500">&bull; {{ $inv->customer->reseller->name }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-2.5 text-gray-700">{{ $titip?->titip_by ?: '—' }}</td>
                            <td class="px-4 py-2.5 text-right font-semibold text-gray-800">Rp {{ number_format($titip?->amount ?? 0, 0, ',', '.') }}</td>
                            <td class="px-4 py-2.5 text-gray-600">{{ $titip?->paid_at?->format('d M Y H:i') ?? '—' }}</td>
                            <td class="px-4 py-2.5">
                                @if($titipUnsettled)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-700">
                                    <i class="fas fa-clock text-[9px]"></i> Belum Disetor
                                </span>
                                @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700"
                                      @if($titipSettled?->titip_settled_at) title="Disetor {{ $titipSettled->titip_settled_at->format('d M Y H:i') }}" @endif>
                                    <i class="fas fa-check text-[9px]"></i> Sudah Disetor
                                </span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-center">
                                @if($titipUnsettled)
                                <button type="button"
                                        onclick="openTerimaTitip('{{ route('payments.terima-titip', $titipUnsettled) }}', @js($titipUnsettled->titip_by), @js($inv->invoice_number), @js((float) $titipUnsettled->amount))"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition-colors">
                                    <i class="fas fa-hand-holding-dollar text-[9px]"></i> Terima Uang
                                </button>
                                @elseif($titipSettled)
                                <button type="button"
                                        onclick="openBatalkanTitip('{{ route('payments.batalkan-titip', $titipSettled) }}', @js($titipSettled->titip_by), @js($inv->invoice_number), @js((float) $titipSettled->amount))"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold bg-amber-600 text-white rounded-lg hover:bg-amber-700 transition-colors">
                                    <i class="fas fa-rotate-left text-[9px]"></i> Batalkan
                                </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-gray-400">
                                <i class="fas fa-hand-holding-dollar text-2xl mb-2 block"></i>
                                Belum ada invoice dengan status titip bayar.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>{{ $invoices->links() }}</div>
</div>

{{-- Modal Terima Uang Titip --}}
<div id="modal-terima-titip" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeTitipModal('terima')">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden;animation:dialogIn .2s ease">
        <form id="form-terima-titip" method="POST">
            @csrf
            <div style="padding:28px 24px 20px;text-align:center">
                <div style="width:54px;height:54px;background:#ecfdf5;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                    <i class="fas fa-hand-holding-dollar" style="color:#059669;font-size:22px"></i>
                </div>
                <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 4px">Terima Uang Titipan</p>
                <p style="font-size:13px;color:#6b7280;margin:0;line-height:1.5">Konfirmasi uang titipan untuk <span id="terima-titip-inv" style="font-weight:600;color:#111827"></span><span id="terima-titip-by"></span> sebesar <span id="terima-titip-amount" style="font-weight:600;color:#111827"></span> sudah <b>diterima/disetor ke kantor</b>.</p>
            </div>
            <div style="padding:0 24px 4px;text-align:left">
                <label class="block text-sm font-semibold text-gray-700 mb-1.5">Metode Terima</label>
                <select name="settle_method" id="settle-method" onchange="onSettleMethodChange()"
                        class="w-full px-4 py-2.5 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 bg-white">
                    <option value="cash">Cash / Tunai</option>
                    @foreach($bankAccounts as $ba)
                    <option value="transfer" data-bank="{{ $ba->bank_type }} — {{ $ba->account_number }} a/n {{ $ba->account_name }}">
                        Transfer: {{ $ba->bank_type }} — {{ $ba->account_number }} ({{ $ba->account_name }})
                    </option>
                    @endforeach
                </select>
                <input type="hidden" name="settle_bank_info" id="settle-bank-info">
            </div>
            <div style="display:flex;gap:10px;padding:16px 24px 24px">
                <button type="button" onclick="closeTitipModal('terima')"
                        style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500">Batal</button>
                <button type="submit"
                        style="flex:1;background:#059669;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">
                    <i class="fas fa-check" style="margin-right:6px"></i>Terima Uang
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Batalkan Terima Uang Titip --}}
<div id="modal-batalkan-titip" class="hidden fixed inset-0 flex items-center justify-center p-4" style="z-index:99998;background:rgba(0,0,0,0.45)"
     onclick="if(event.target===this) closeTitipModal('batalkan')">
    <div style="background:#fff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.2);width:100%;max-width:380px;overflow:hidden;animation:dialogIn .2s ease">
        <form id="form-batalkan-titip" method="POST">
            @csrf
            <div style="padding:28px 24px 20px;text-align:center">
                <div style="width:54px;height:54px;background:#fffbeb;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px">
                    <i class="fas fa-rotate-left" style="color:#d97706;font-size:22px"></i>
                </div>
                <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 4px">Batalkan Terima Uang</p>
                <p style="font-size:13px;color:#6b7280;margin:0;line-height:1.5">Batalkan setoran titipan untuk <span id="batalkan-titip-inv" style="font-weight:600;color:#111827"></span><span id="batalkan-titip-by"></span> sebesar <span id="batalkan-titip-amount" style="font-weight:600;color:#111827"></span>. Status akan kembali ke <b>belum disetor</b>.</p>
            </div>
            <div style="display:flex;gap:10px;padding:0 24px 24px">
                <button type="button" onclick="closeTitipModal('batalkan')"
                        style="flex:1;background:#f3f4f6;color:#374151;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:500">Batal</button>
                <button type="submit"
                        style="flex:1;background:#d97706;color:#fff;padding:10px 16px;border-radius:10px;border:none;cursor:pointer;font-size:13px;font-weight:600">
                    <i class="fas fa-rotate-left" style="margin-right:6px"></i>Ya, Batalkan
                </button>
            </div>
        </form>
    </div>
</div>

<style>@keyframes dialogIn{from{opacity:0;transform:translateY(8px) scale(.98)}to{opacity:1;transform:none}}</style>
<script>
function fmtTitipRupiah(n) { return 'Rp ' + (Number(n) || 0).toLocaleString('id-ID'); }
function onSettleMethodChange() {
    const sel  = document.getElementById('settle-method');
    const info = document.getElementById('settle-bank-info');
    if (!sel || !info) return;
    const opt = sel.options[sel.selectedIndex];
    info.value = (sel.value === 'transfer') ? (opt.getAttribute('data-bank') ?? '') : '';
}
function openTerimaTitip(url, by, invNumber, amount) {
    document.getElementById('form-terima-titip').action = url;
    document.getElementById('terima-titip-inv').textContent = invNumber || '';
    document.getElementById('terima-titip-by').textContent = by ? ' (dititipkan oleh ' + by + ')' : '';
    document.getElementById('terima-titip-amount').textContent = fmtTitipRupiah(amount);
    const sel = document.getElementById('settle-method');
    if (sel) { sel.selectedIndex = 0; onSettleMethodChange(); }
    document.getElementById('modal-terima-titip').classList.remove('hidden');
}
function openBatalkanTitip(url, by, invNumber, amount) {
    document.getElementById('form-batalkan-titip').action = url;
    document.getElementById('batalkan-titip-inv').textContent = invNumber || '';
    document.getElementById('batalkan-titip-by').textContent = by ? ' (dititipkan oleh ' + by + ')' : '';
    document.getElementById('batalkan-titip-amount').textContent = fmtTitipRupiah(amount);
    document.getElementById('modal-batalkan-titip').classList.remove('hidden');
}
function closeTitipModal(which) {
    document.getElementById(which === 'terima' ? 'modal-terima-titip' : 'modal-batalkan-titip').classList.add('hidden');
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeTitipModal('terima'); closeTitipModal('batalkan'); } });
</script>
@endsection
