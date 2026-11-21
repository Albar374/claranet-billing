@extends('layouts.reseller-portal')
@section('title', 'Invoice / Tagihan')
@section('header', 'Invoice / Tagihan')

@section('content')
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Invoice / Tagihan</h1>
        <p class="text-gray-500 text-sm mt-1">Tagihan pelanggan {{ $r->name }}</p>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-2.5 rounded-xl text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-2.5 rounded-xl text-sm">{{ session('error') }}</div>
    @endif

    {{-- Stats --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Total Invoice</p>
            <p class="text-xl font-bold text-gray-800">{{ number_format($stats['total']) }}</p>
            <p class="text-xs font-medium text-gray-400 mt-0.5 font-mono">Rp {{ number_format($stats['total_amount'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Lunas Bulan Ini</p>
            <p class="text-xl font-bold text-green-600">{{ number_format($stats['paid']) }}</p>
            <p class="text-xs font-medium text-green-500 mt-0.5 font-mono">Rp {{ number_format($stats['paid_amount'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Belum Bayar</p>
            <p class="text-xl font-bold text-yellow-600">{{ number_format($stats['unpaid']) }}</p>
            <p class="text-xs font-medium text-yellow-500 mt-0.5 font-mono">Rp {{ number_format($stats['unpaid_amount'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Jatuh Tempo</p>
            <p class="text-xl font-bold text-red-600">{{ number_format($stats['overdue']) }}</p>
            <p class="text-xs font-medium text-red-500 mt-0.5 font-mono">Rp {{ number_format($stats['overdue_amount'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Dipending</p>
            <p class="text-xl font-bold text-blue-600">{{ number_format($stats['pending_due']) }}</p>
            <p class="text-xs font-medium text-blue-500 mt-0.5 font-mono">Rp {{ number_format($stats['pending_due_amount'], 0, ',', '.') }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4">
            <p class="text-xs text-gray-500 mb-1">Temporarily Off</p>
            <p class="text-xl font-bold text-purple-600">{{ number_format($stats['temporarily_off']) }}</p>
            <p class="text-xs font-medium text-purple-500 mt-0.5 font-mono">Rp {{ number_format($stats['temporarily_off_amount'], 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Filter --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3">
        <form method="GET" action="{{ route('reseller.invoices') }}" class="flex flex-wrap items-center gap-2">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari no. invoice / pelanggan..."
                   class="flex-1 min-w-[160px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
            <select name="status" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Status</option>
                @foreach(['paid'=>'Paid','unpaid'=>'Unpaid','partial'=>'Partial','overdue'=>'Overdue','cancelled'=>'Cancelled','temporarily_off'=>'Temporarily Off','belum_lunas'=>'Belum Lunas (Unpaid/Partial/Overdue)','jatuh_tempo'=>'Lewat Jatuh Tempo'] as $val=>$label)
                <option value="{{ $val }}" @selected(request('status')===$val)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="month" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Bulan</option>
                @foreach(['1'=>'Januari','2'=>'Februari','3'=>'Maret','4'=>'April','5'=>'Mei','6'=>'Juni','7'=>'Juli','8'=>'Agustus','9'=>'September','10'=>'Oktober','11'=>'November','12'=>'Desember'] as $m=>$mLabel)
                <option value="{{ $m }}" @selected(request('month') == $m)>{{ $mLabel }}</option>
                @endforeach
            </select>
            <select name="year" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Tahun</option>
                @foreach(array_reverse($years) as $yr)
                <option value="{{ $yr }}" @selected(request('year') == $yr)>{{ $yr }}</option>
                @endforeach
            </select>
            @if(($zones ?? collect())->isNotEmpty())
            <select name="zone_id" class="shrink-0 px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white">
                <option value="">Semua Zona</option>
                @foreach($zones as $z)
                <option value="{{ $z->id }}" @selected(request('zone_id') == $z->id)>{{ $z->name }}</option>
                @endforeach
            </select>
            @endif
            @php $__v = (string) request('period', ''); @endphp
            @if(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $__v))
            <input type="hidden" name="period" value="{{ $__v }}">
            <a href="{{ request()->fullUrlWithoutQuery(['period', 'page']) }}" title="Hapus filter periode"
               class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 border border-blue-200 text-blue-700 text-sm font-medium rounded-lg hover:bg-blue-100">
                Periode: {{ \Carbon\Carbon::parse($__v . '-01')->locale('id')->isoFormat('MMMM YYYY') }} <i class="fas fa-times text-xs"></i>
            </a>
            @endif
            <button class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-800 text-white text-sm font-medium rounded-lg hover:bg-gray-700">
                <i class="fas fa-search text-xs"></i> Filter
            </button>
            @if(request()->hasAny(['search','status','month','year','zone_id','period']))
            <a href="{{ route('reseller.invoices') }}" class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 bg-gray-100 text-gray-600 text-sm font-medium rounded-lg hover:bg-gray-200">Reset</a>
            @endif
        </form>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50">
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase w-10">No</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No. Invoice</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pelanggan</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Paket</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Periode</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Total</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Jatuh Tempo</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Pembayaran</th>
                        <th class="px-4 py-2 text-center text-xs font-semibold text-gray-500 uppercase w-10">WA</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase w-12">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($invoices as $i => $inv)
                    @php $isPending = $inv->pending_due_date && \Carbon\Carbon::parse($inv->pending_due_date)->isFuture(); @endphp
                    <tr class="hover:bg-gray-50 transition-colors">
                        <td class="px-4 py-2 text-sm text-gray-400">{{ $invoices->firstItem() + $i }}</td>
                        <td class="px-4 py-2">
                            <div class="text-sm font-mono font-medium text-blue-600">{{ $inv->invoice_number }}</div>
                            <div class="text-[11px] text-gray-400">{{ \Carbon\Carbon::parse($inv->invoice_date)->format('d M Y') }}</div>
                        </td>
                        <td class="px-4 py-2">
                            <div class="text-sm font-medium text-gray-800">{{ $inv->customer?->name ?? '—' }}</div>
                            <div class="text-xs text-gray-400">{{ $inv->customer?->customer_id }}</div>
                        </td>
                        <td class="px-4 py-2">
                            @if($inv->package)
                                <div class="text-xs font-medium text-gray-700">{{ $inv->package->name }}</div>
                            @else <span class="text-xs text-gray-300">—</span> @endif
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-500 whitespace-nowrap">
                            {{ \Carbon\Carbon::parse($inv->period_start)->format('d M') }} – {{ \Carbon\Carbon::parse($inv->period_end)->format('d M Y') }}
                        </td>
                        <td class="px-4 py-2 text-right text-sm font-mono whitespace-nowrap">
                            @if($inv->discount_amount > 0)
                                @php $beforeDisc = (float) $inv->total_amount + (float) $inv->discount_amount; @endphp
                                <div class="text-[11px] text-gray-400 line-through leading-tight" title="Sebelum diskon">Rp {{ number_format($beforeDisc, 0, ',', '.') }}</div>
                                <div class="text-[11px] text-pink-600 leading-tight" title="{{ $inv->discount_note ?: 'Diskon' }}">- Rp {{ number_format($inv->discount_amount, 0, ',', '.') }}</div>
                                <div class="font-semibold">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</div>
                            @else
                                <span class="font-semibold">Rp {{ number_format($inv->total_amount, 0, ',', '.') }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-xs whitespace-nowrap">
                            @if($isPending)
                                <span class="text-blue-600 font-medium">{{ \Carbon\Carbon::parse($inv->pending_due_date)->format('d M Y') }}</span>
                                <div class="text-[10px] text-blue-400">dipending</div>
                            @else
                                <span class="{{ $inv->due_date < now() && !in_array($inv->status, ['paid','cancelled','temporarily_off']) ? 'text-red-600 font-medium' : 'text-gray-500' }}">
                                    {{ \Carbon\Carbon::parse($inv->due_date)->format('d M Y') }}
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            @if($inv->status === 'temporarily_off')
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-purple-100 text-purple-700">Temporarily Off</span>
                            @else
                                <span class="badge-{{ $inv->status }}">{{ ucfirst($inv->status) }}</span>
                            @endif
                        </td>
                        {{-- Metode Pembayaran --}}
                        <td class="px-4 py-2">
                            @if($inv->payment_method)
                            @php
                                $pmLabel = match($inv->payment_method) {
                                    'cash'     => 'Cash',
                                    'transfer' => 'Transfer',
                                    'doku'     => 'DOKU',
                                    'qris'     => 'QRIS',
                                    'va'       => 'Virtual Account',
                                    'ewallet'  => 'E-Wallet',
                                    default    => ucfirst($inv->payment_method),
                                };
                            @endphp
                            <div class="text-xs font-medium text-gray-700">{{ $pmLabel }}</div>
                            @if($inv->payment_gateway)
                            <div class="text-[11px] text-gray-400">{{ $inv->payment_gateway }}</div>
                            @endif
                            @if($inv->paid_at)
                            <div class="text-[11px] text-gray-400">{{ $inv->paid_at->format('d M Y H:i') }}</div>
                            @endif
                            @else
                            <span class="text-xs text-gray-300">—</span>
                            @endif
                        </td>
                        {{-- WA Button --}}
                        <td class="px-4 py-2 text-center">
                            @php
                                $isPaid   = $inv->status === 'paid';
                                $waUrl    = route('reseller.invoices.send-wa', $inv);
                                $waNum    = $inv->invoice_number;
                                $waSentAt = $inv->wa_notified_at?->format('d M Y H:i');
                            @endphp
                            @if($inv->customer?->whatsapp_number)
                                @if($isPaid)
                                {{-- Invoice lunas: kirim konfirmasi pembayaran --}}
                                <button type="button"
                                    onclick="rsInvSendWa('{{ $waUrl }}', '{{ $waNum }}', {{ $waSentAt ? "'{$waSentAt}'" : 'null' }}, true)"
                                    title="{{ $waSentAt ? 'WA terkirim '.$waSentAt.' — klik kirim ulang konfirmasi pembayaran' : 'Kirim konfirmasi pembayaran via WA' }}"
                                    class="relative inline-flex items-center justify-center {{ $inv->wa_notified_at ? 'text-blue-500 hover:text-blue-700' : 'text-gray-300 hover:text-blue-500' }} transition-colors">
                                    <i class="fab fa-whatsapp text-base"></i>
                                    @if($inv->wa_notified_at)
                                    <span class="absolute -top-0.5 -right-0.5 w-2 h-2 bg-blue-400 rounded-full"></span>
                                    @endif
                                </button>
                                @else
                                {{-- Invoice belum lunas: kirim notifikasi tagihan --}}
                                <button type="button"
                                    onclick="rsInvSendWa('{{ $waUrl }}', '{{ $waNum }}', {{ $waSentAt ? "'{$waSentAt}'" : 'null' }}, false)"
                                    title="{{ $waSentAt ? 'WA terkirim '.$waSentAt.' — klik untuk kirim ulang tagihan' : 'Kirim notifikasi tagihan via WA' }}"
                                    class="relative inline-flex items-center justify-center {{ $inv->wa_notified_at ? 'text-green-500 hover:text-green-700' : 'text-gray-300 hover:text-green-500' }} transition-colors">
                                    <i class="fab fa-whatsapp text-base"></i>
                                    @if($inv->wa_notified_at)
                                    <span class="absolute -top-0.5 -right-0.5 w-2 h-2 bg-green-400 rounded-full"></span>
                                    @endif
                                </button>
                                @endif
                            @else
                            <span class="text-gray-200" title="Tidak ada nomor WA"><i class="fab fa-whatsapp text-sm"></i></span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right">
                            @php
                                $hasPendingRequest = isset(($pendingRequestInvoiceIds ?? [])[$inv->id]);
                                $canSetPending     = in_array($inv->status, ['unpaid','overdue']) && !$hasPendingRequest;
                                $pendingMin        = \Carbon\Carbon::parse($inv->due_date)->isFuture()
                                    ? \Carbon\Carbon::parse($inv->due_date)->toDateString()
                                    : now()->addDay()->toDateString();
                                $pendingMax        = \Carbon\Carbon::parse($inv->due_date)->endOfMonth()->toDateString();
                            @endphp
                            <div class="inline-flex items-center gap-2 justify-end">
                                @if($hasPendingRequest)
                                <span title="Permintaan pending menunggu persetujuan admin"
                                      class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-medium rounded-full bg-amber-50 text-amber-700 border border-amber-200">
                                    <i class="fas fa-hourglass-half text-[9px]"></i> Menunggu admin
                                </span>
                                @endif
                                <button type="button"
                                        class="rs-inv-btn w-8 h-8 inline-flex items-center justify-center rounded-full bg-blue-50 text-blue-600 hover:bg-blue-100"
                                        data-number="{{ $inv->invoice_number }}"
                                        data-detail="{{ route('reseller.invoices.show', $inv) }}"
                                        data-print="{{ $inv->status !== 'temporarily_off' ? route('reseller.invoices.print', $inv) : '' }}"
                                        data-pdf="{{ $inv->status !== 'temporarily_off' ? route('reseller.invoices.pdf', $inv) : '' }}"
                                        data-pending-url="{{ $canSetPending ? route('reseller.invoices.set-pending-due', $inv) : '' }}"
                                        data-pending-current="{{ $inv->pending_due_date ? \Carbon\Carbon::parse($inv->pending_due_date)->toDateString() : '' }}"
                                        data-pending-min="{{ $pendingMin }}"
                                        data-pending-max="{{ $pendingMax }}"
                                        data-pending-label="{{ $inv->pending_due_date ? 'Ajukan Ubah Pending' : 'Ajukan Pending' }}">
                                    <i class="fas fa-ellipsis-v text-sm"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="11" class="px-4 py-12 text-center text-gray-400">
                        <i class="fas fa-file-invoice text-4xl mb-2 block"></i>Belum ada tagihan.
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4 border-t border-gray-100">{{ $invoices->links() }}</div>
    </div>

</div>

{{-- Hidden form untuk kirim WA --}}
<form id="rs-inv-wa-form" method="POST" style="display:none">
    @csrf
</form>

{{-- Modal Set Pending Jatuh Tempo --}}
<div id="rs-pending-modal" style="display:none;position:fixed;inset:0;z-index:10000;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:16px"
     onclick="if(event.target===this) closeRsPendingModal()">
    <div style="background:#fff;border-radius:16px;width:100%;max-width:420px;box-shadow:0 20px 60px rgba(0,0,0,.3)">
        <form id="rs-pending-form" method="POST" style="padding:20px">
            @csrf
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px">
                <div style="width:36px;height:36px;border-radius:50%;background:#fef3c7;display:flex;align-items:center;justify-content:center">
                    <i class="fas fa-clock" style="color:#d97706;font-size:14px"></i>
                </div>
                <div>
                    <p style="font-size:15px;font-weight:700;color:#111827;margin:0 0 2px">Ajukan Pending Jatuh Tempo</p>
                    <p style="font-size:11px;color:#6b7280;margin:0">Bulan yang sama · butuh persetujuan admin</p>
                </div>
            </div>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:6px">Tanggal jatuh tempo baru</label>
                <input type="date" name="pending_due_date" id="rs-pending-input" required
                       style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:14px">
                <p id="rs-pending-help" style="font-size:11px;color:#9ca3af;margin:6px 0 0"></p>
            </div>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:6px">Catatan untuk Admin <span style="color:#9ca3af;font-weight:400">(opsional)</span></label>
                <textarea name="notes" rows="2" placeholder="Alasan pending..."
                          style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;resize:none"></textarea>
            </div>
            <div style="background:#fef3c7;border:1px solid #fde68a;border-radius:8px;padding:8px 12px;margin-bottom:14px;display:flex;align-items:flex-start;gap:8px">
                <i class="fas fa-info-circle" style="color:#d97706;margin-top:2px"></i>
                <p style="font-size:11px;color:#92400e;margin:0;line-height:1.4">Permintaan akan dikirim ke admin. Pending baru aktif setelah admin menyetujui.</p>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:8px">
                <button type="button" onclick="closeRsPendingModal()"
                        style="padding:8px 14px;border:1px solid #d1d5db;background:#fff;color:#374151;border-radius:8px;font-size:13px;cursor:pointer">Batal</button>
                <button type="submit"
                        style="padding:8px 14px;background:#d97706;color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer">
                    <i class="fas fa-paper-plane" style="margin-right:4px"></i> Ajukan ke Admin
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Dropdown --}}
<div id="rs-inv-dropdown"
     style="position:fixed;display:none;z-index:9999;background:#1f2937;border:1px solid #374151;border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,.35);min-width:180px;padding:4px 0"></div>

@push('scripts')
<script>
(function () {
    window.rsInvSendWa = function(url, number, sentAt, isPaid) {
        var type = isPaid ? 'konfirmasi pembayaran' : 'notifikasi tagihan';
        var msg;
        if (sentAt) {
            msg = 'WA sudah dikirim pada ' + sentAt + '.\nKirim ulang ' + type + ' untuk invoice ' + number + '?';
        } else {
            msg = 'Kirim ' + type + ' via WhatsApp untuk invoice ' + number + '?';
        }
        if (!confirm(msg)) return;
        var form = document.getElementById('rs-inv-wa-form');
        form.action = url;
        form.submit();
    };

    const dropdown = document.getElementById('rs-inv-dropdown');
    let activeBtn = null;

    function closeMenu() { dropdown.style.display = 'none'; activeBtn = null; }

    function openMenu(btn) {
        const d = btn.dataset;
        let html = '';

        html += `<a href="${d.detail}" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-100 hover:bg-gray-700 rounded-lg mx-1">
                    <i class="fas fa-eye w-4 text-blue-400"></i> Detail</a>`;

        if (d.print) {
            html += `<a href="${d.print}" target="_blank" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-100 hover:bg-gray-700 rounded-lg mx-1">
                        <i class="fas fa-print w-4 text-green-400"></i> Cetak</a>`;
        }
        if (d.pdf) {
            html += `<a href="${d.pdf}" class="flex items-center gap-2.5 px-4 py-2 text-sm text-gray-100 hover:bg-gray-700 rounded-lg mx-1">
                        <i class="fas fa-file-pdf w-4 text-red-400"></i> Export PDF</a>`;
        }
        if (d.pendingUrl) {
            html += `<button type="button" onclick="event.stopPropagation();openRsPendingModal('${d.pendingUrl}','${d.pendingCurrent}','${d.pendingMin}','${d.pendingMax}');closeMenu();"
                        class="w-full text-left flex items-center gap-2.5 px-4 py-2 text-sm text-gray-100 hover:bg-gray-700 rounded-lg mx-1">
                        <i class="fas fa-clock w-4 text-amber-400"></i> ${d.pendingLabel}</button>`;
        }

        dropdown.innerHTML = html;
        dropdown.style.visibility = 'hidden';
        dropdown.style.display = 'block';
        const dh = dropdown.offsetHeight;
        dropdown.style.visibility = '';

        const r  = btn.getBoundingClientRect();
        const dw = 192;
        const spaceBelow = window.innerHeight - r.bottom;
        const top  = spaceBelow >= dh + 8 ? r.bottom + 4 : r.top - dh - 4;
        const left = Math.max(8, Math.min(r.right - dw, window.innerWidth - dw - 8));
        dropdown.style.top  = top + 'px';
        dropdown.style.left = left + 'px';
    }

    document.querySelectorAll('.rs-inv-btn').forEach(btn => {
        btn.addEventListener('click', e => {
            e.stopPropagation();
            if (activeBtn === btn) { closeMenu(); return; }
            activeBtn = btn; openMenu(btn);
        });
    });

    document.addEventListener('click', closeMenu);
    window.addEventListener('scroll', closeMenu, true);
    window.closeRsMenu = closeMenu;
}());

// Set Pending Modal handlers (scope global agar bisa dipanggil dari onclick)
window.openRsPendingModal = function (url, currentDate, minDate, maxDate) {
    const m   = document.getElementById('rs-pending-modal');
    const f   = document.getElementById('rs-pending-form');
    const inp = document.getElementById('rs-pending-input');
    const hlp = document.getElementById('rs-pending-help');
    f.action = url;
    inp.value = currentDate || '';
    inp.min   = minDate || '';
    inp.max   = maxDate || '';
    const fmt = (s) => {
        if (!s) return '';
        const [y,mo,d] = s.split('-');
        const months = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
        return `${parseInt(d,10)} ${months[parseInt(mo,10)-1]} ${y}`;
    };
    hlp.textContent = (minDate && maxDate) ? `Rentang: ${fmt(minDate)} – ${fmt(maxDate)}` : '';
    m.style.display = 'flex';
};
window.closeRsPendingModal = function () {
    document.getElementById('rs-pending-modal').style.display = 'none';
};
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') window.closeRsPendingModal();
});
</script>
@endpush
@endsection
