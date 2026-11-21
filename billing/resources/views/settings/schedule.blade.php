@extends('layouts.app')
@section('title', 'Pengaturan Schedule')
@section('breadcrumb')
<span class="text-gray-400">Pengaturan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Schedule</span>
@endsection

@section('content')
<div class="space-y-5">

    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800"><i class="fas fa-clock mr-2 text-indigo-500"></i>Pengaturan Schedule</h1>
            <p class="text-gray-500 text-sm mt-1">Atur jadwal otomatis untuk kirim invoice, jatuh tempo, isolir, reminder WhatsApp, dan task background lainnya.</p>
        </div>
        <a href="{{ route('settings.index') }}" class="inline-flex items-center gap-2 px-3 py-2 text-sm text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50">
            <i class="fas fa-arrow-left"></i> Pengaturan Umum
        </a>
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
        <i class="fas fa-exclamation-triangle mr-1"></i>
        <ul class="list-disc list-inside mt-1">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
    @endif

    <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-sm text-amber-800 flex items-start gap-2">
        <i class="fas fa-info-circle mt-0.5 flex-shrink-0"></i>
        <span>
            Schedule dieksekusi oleh Laravel Scheduler. Pastikan cron <span class="font-mono bg-amber-100 px-1.5 py-0.5 rounded text-xs">* * * * * php artisan schedule:run</span> aktif di server. Perubahan berlaku saat tick berikutnya.
        </span>
    </div>

    <form method="POST" action="{{ route('settings.schedule.update') }}" class="space-y-5">
        @csrf

        {{-- ═══ Auto Generate Invoice ═══ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-file-invoice-dollar text-blue-500"></i>
                    <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">Auto Generate Invoice Bulanan</span>
                </div>
                <label class="inline-flex items-center cursor-pointer gap-2">
                    <input type="checkbox" name="sched_invoice_generate_enabled" value="1"
                           class="rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                           @checked($s['sched_invoice_generate_enabled'] == '1')>
                    <span class="text-xs text-gray-600">Aktif</span>
                </label>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Tanggal Eksekusi (1-28)</label>
                    <input type="number" min="1" max="28" name="sched_invoice_generate_day" value="{{ $s['sched_invoice_generate_day'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Tanggal di bulan ini saat generate invoice bulan depan.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Jam Eksekusi</label>
                    <input type="time" name="sched_invoice_generate_time" value="{{ $s['sched_invoice_generate_time'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Tanggal Invoice Default (1-28)</label>
                    <input type="number" min="1" max="28" name="default_billing_date" value="{{ $s['default_billing_date'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Tanggal invoice di bulan depan saat auto-generate.</p>
                </div>
            </div>
        </div>

        {{-- ═══ Jatuh Tempo & Isolir Otomatis ═══ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-user-clock text-red-500"></i>
                    <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">Jatuh Tempo &amp; Isolir Otomatis</span>
                </div>
                <label class="inline-flex items-center cursor-pointer gap-2">
                    <input type="checkbox" name="sched_overdue_enabled" value="1"
                           class="rounded border-gray-300 text-red-600 focus:ring-red-500"
                           @checked($s['sched_overdue_enabled'] == '1')>
                    <span class="text-xs text-gray-600">Aktif</span>
                </label>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Hari Jatuh Tempo Invoice</label>
                    <input type="number" min="0" max="60" name="invoice_due_days" value="{{ $s['invoice_due_days'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Hari setelah invoice_date → status overdue.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Hari Toleransi Sebelum Isolir</label>
                    <input type="number" min="0" max="60" name="auto_suspend_days" value="{{ $s['auto_suspend_days'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Hari setelah jatuh tempo → pelanggan diisolir.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Interval Cek (detik)</label>
                    <input type="number" min="10" max="3600" name="sched_overdue_interval_seconds" value="{{ $s['sched_overdue_interval_seconds'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Default 30 detik. Min 10, max 3600.</p>
                </div>
            </div>
        </div>

        {{-- ═══ Pelanggan Baru — Isolir per Jam ═══ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-user-plus text-orange-500"></i>
                    <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">Isolir Pelanggan Baru (per Jam)</span>
                </div>
                <label class="inline-flex items-center cursor-pointer gap-2">
                    <input type="checkbox" name="sched_new_customer_overdue_enabled" value="1"
                           class="rounded border-gray-300 text-orange-600 focus:ring-orange-500"
                           @checked($s['sched_new_customer_overdue_enabled'] == '1')>
                    <span class="text-xs text-gray-600">Aktif</span>
                </label>
            </div>
            <div class="p-5">
                <div class="max-w-xs">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Jam Toleransi Setelah Invoice Terbit</label>
                    <input type="number" min="1" max="168" name="new_customer_due_hours" value="{{ $s['new_customer_due_hours'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Jika tagihan pemasangan tidak lunas dalam X jam → otomatis isolir.</p>
                </div>
            </div>
        </div>

        {{-- ═══ WhatsApp Reminder (Sebelum Jatuh Tempo) ═══ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fab fa-whatsapp text-green-500"></i>
                    <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">WA Reminder (Sebelum Jatuh Tempo)</span>
                </div>
                <label class="inline-flex items-center cursor-pointer gap-2">
                    <input type="checkbox" name="sched_wa_reminder_enabled" value="1"
                           class="rounded border-gray-300 text-green-600 focus:ring-green-500"
                           @checked($s['sched_wa_reminder_enabled'] == '1')>
                    <span class="text-xs text-gray-600">Aktif</span>
                </label>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Jam Kirim Reminder</label>
                    <input type="time" name="sched_wa_reminder_time" value="{{ $s['sched_wa_reminder_time'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">H- Sebelum Jatuh Tempo (hari)</label>
                    <input type="number" min="0" max="30" name="whatsapp_reminder_days" value="{{ $s['whatsapp_reminder_days'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Kirim WA H-{{ $s['whatsapp_reminder_days'] }} dari tanggal jatuh tempo.</p>
                </div>
            </div>
        </div>

        {{-- ═══ WhatsApp Reminder Overdue ═══ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fab fa-whatsapp text-red-500"></i>
                    <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">WA Reminder Overdue (Setelah Jatuh Tempo)</span>
                </div>
                <label class="inline-flex items-center cursor-pointer gap-2">
                    <input type="checkbox" name="sched_wa_overdue_enabled" value="1"
                           class="rounded border-gray-300 text-red-600 focus:ring-red-500"
                           @checked($s['sched_wa_overdue_enabled'] == '1')>
                    <span class="text-xs text-gray-600">Aktif</span>
                </label>
            </div>
            <div class="p-5">
                <div class="max-w-xs">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Jam Kirim Reminder</label>
                    <input type="time" name="sched_wa_overdue_time" value="{{ $s['sched_wa_overdue_time'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Setiap hari pada jam ini, semua invoice overdue dikirimi pengingat.</p>
                </div>
            </div>
        </div>

        {{-- ═══ FCM Push Notification — Tagihan Belum Dibayar ═══ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-bell text-purple-500"></i>
                    <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">FCM Push — Tagihan Belum Dibayar</span>
                </div>
                <label class="inline-flex items-center cursor-pointer gap-2">
                    <input type="checkbox" name="sched_fcm_unpaid_enabled" value="1"
                           class="rounded border-gray-300 text-purple-600 focus:ring-purple-500"
                           @checked($s['sched_fcm_unpaid_enabled'] == '1')>
                    <span class="text-xs text-gray-600">Aktif</span>
                </label>
            </div>
            <div class="p-5">
                <div class="max-w-xs">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Jam Kirim Notifikasi</label>
                    <input type="time" name="sched_fcm_unpaid_time" value="{{ $s['sched_fcm_unpaid_time'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
            </div>
        </div>

        {{-- ═══ DOKU Auto-Sync Status ═══ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-arrows-rotate text-teal-500"></i>
                    <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">DOKU — Sync Status Pembayaran</span>
                </div>
                <label class="inline-flex items-center cursor-pointer gap-2">
                    <input type="checkbox" name="sched_doku_sync_enabled" value="1"
                           class="rounded border-gray-300 text-teal-600 focus:ring-teal-500"
                           @checked($s['sched_doku_sync_enabled'] == '1')>
                    <span class="text-xs text-gray-600">Aktif</span>
                </label>
            </div>
            <div class="p-5 grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Interval (detik)</label>
                    <input type="number" min="10" max="3600" name="sched_doku_sync_seconds" value="{{ $s['sched_doku_sync_seconds'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Default 30 detik. Mengecek invoice DOKU yang belum lunas.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Window Recovery (hari)</label>
                    <input type="number" min="1" max="14" name="doku_sync_recovery_days" value="{{ $s['doku_sync_recovery_days'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Saat server up lagi, scan invoice yang pernah dibuat order dalam X hari terakhir.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Anti-Replay Webhook (detik)</label>
                    <input type="number" min="60" max="3600" name="doku_webhook_max_skew_seconds" value="{{ $s['doku_webhook_max_skew_seconds'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Toleransi selisih jam webhook DOKU. Default 600 (10 menit).</p>
                </div>
            </div>
        </div>

        {{-- ═══ Fetch ONU Data ═══ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-satellite-dish text-cyan-500"></i>
                    <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">Fetch ONU Data dari OLT</span>
                </div>
                <label class="inline-flex items-center cursor-pointer gap-2">
                    <input type="checkbox" name="sched_onu_fetch_enabled" value="1"
                           class="rounded border-gray-300 text-cyan-600 focus:ring-cyan-500"
                           @checked($s['sched_onu_fetch_enabled'] == '1')>
                    <span class="text-xs text-gray-600">Aktif</span>
                </label>
            </div>
            <div class="p-5">
                <div class="max-w-xs">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Interval (menit)</label>
                    <input type="number" min="1" max="1440" name="sched_onu_fetch_minutes" value="{{ $s['sched_onu_fetch_minutes'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Default 5 menit. Sinkron ONU dari semua OLT aktif.</p>
                </div>
            </div>
        </div>

        {{-- ═══ Proses Pelanggan Inactive Terjadwal ═══ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-user-slash text-gray-500"></i>
                    <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">Proses Pelanggan Inactive Terjadwal</span>
                </div>
                <label class="inline-flex items-center cursor-pointer gap-2">
                    <input type="checkbox" name="sched_inactive_enabled" value="1"
                           class="rounded border-gray-300 text-gray-700 focus:ring-gray-500"
                           @checked($s['sched_inactive_enabled'] == '1')>
                    <span class="text-xs text-gray-600">Aktif</span>
                </label>
            </div>
            <div class="p-5">
                <div class="max-w-xs">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Jam Eksekusi</label>
                    <input type="time" name="sched_inactive_time" value="{{ $s['sched_inactive_time'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Pelanggan dengan jadwal inactive aktif → ubah jadi inactive.</p>
                </div>
            </div>
        </div>

        {{-- ═══ Proses Pelanggan Off Sementara → ISOLIR ═══ --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-3.5 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i class="fas fa-power-off text-amber-500"></i>
                    <span class="font-semibold text-gray-700 text-sm uppercase tracking-wide">Off Sementara → Isolir Otomatis</span>
                </div>
                <label class="inline-flex items-center cursor-pointer gap-2">
                    <input type="checkbox" name="sched_temp_off_enabled" value="1"
                           class="rounded border-gray-300 text-amber-600 focus:ring-amber-500"
                           @checked($s['sched_temp_off_enabled'] == '1')>
                    <span class="text-xs text-gray-600">Aktif</span>
                </label>
            </div>
            <div class="p-5">
                <div class="max-w-xs">
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">Jam Eksekusi</label>
                    <input type="time" name="sched_temp_off_time" value="{{ $s['sched_temp_off_time'] }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <p class="text-xs text-gray-400 mt-1">Pelanggan off sementara yang waktunya tiba → jadi isolir.</p>
                </div>
            </div>
        </div>

        {{-- Sembunyikan: flag global auto_generate_invoice ikut tombol di seksi paling atas --}}
        <input type="hidden" name="auto_generate_invoice" value="{{ $s['sched_invoice_generate_enabled'] }}">

        <div class="flex justify-end gap-2 sticky bottom-3">
            <button type="submit" style="background-color:#4f46e5;color:#fff;"
                    class="inline-flex items-center gap-2 px-6 py-2.5 text-sm font-semibold rounded-xl hover:opacity-90 transition-opacity shadow-lg">
                <i class="fas fa-save"></i> Simpan Pengaturan Schedule
            </button>
        </div>
    </form>
</div>
@endsection
