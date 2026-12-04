@extends('layouts.app')
@section('title', 'Laporan Owner')
@section('breadcrumb')
<span class="text-gray-400"><i class="fas fa-file-pdf mr-1"></i> Laporan Owner</span>
@endsection

@section('content')
@php
    $settings = $settings ?? [];
    $waReady = (bool) ($waReady ?? false);
    $mailReady = (bool) ($mailReady ?? false);
    $inp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $days = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    $enabled        = (bool) old('enabled', $settings['enabled'] ?? false);
    $weeklyEnabled  = (bool) old('weekly_enabled', $settings['weekly_enabled'] ?? true);
    $weeklyDay      = (int) old('weekly_day', $settings['weekly_day'] ?? 1);
    $monthlyEnabled = (bool) old('monthly_enabled', $settings['monthly_enabled'] ?? true);
    $monthlyDay     = (int) old('monthly_day', $settings['monthly_day'] ?? 1);
    $sendTime       = (string) old('send_time', $settings['send_time'] ?? '07:00');
    $waNumbers      = (string) old('wa_numbers', $settings['wa_numbers'] ?? '');
    $emails         = (string) old('emails', $settings['emails'] ?? '');
    $sendWa         = (bool) old('send_wa', $settings['send_wa'] ?? true);
    $sendEmail      = (bool) old('send_email', $settings['send_email'] ?? false);

    $weeklyDay  = ($weeklyDay >= 1 && $weeklyDay <= 7) ? $weeklyDay : 1;
    $monthlyDay = ($monthlyDay >= 1 && $monthlyDay <= 28) ? $monthlyDay : 1;
    $sendTime = substr($sendTime, 0, 5);
    if (!preg_match('/^\d{2}:\d{2}$/', $sendTime)) { $sendTime = '07:00'; }

    $waList    = array_values(array_filter(array_map('trim', explode(',', (string) ($settings['wa_numbers'] ?? '')))));
    $emailList = array_values(array_filter(array_map('trim', explode(',', (string) ($settings['emails'] ?? '')))));

    // Jadwal berikutnya (perkiraan, waktu server).
    $nextRuns = [];
    if (!empty($settings['enabled'])) {
        [$hh, $mm] = array_map('intval', explode(':', (string) ($settings['send_time'] ?? '07:00') . ':0'));
        $now = now();
        if (!empty($settings['weekly_enabled'])) {
            $wd = (int) ($settings['weekly_day'] ?? 1);
            $wd = ($wd >= 1 && $wd <= 7) ? $wd : 1;
            $c = $now->copy()->setTime($hh, $mm, 0);
            $diff = ($wd - $c->dayOfWeekIso + 7) % 7;
            $c->addDays($diff);
            if ($c->lessThanOrEqualTo($now)) { $c->addDays(7); }
            $nextRuns[] = ['label' => 'Laporan mingguan', 'at' => $c];
        }
        if (!empty($settings['monthly_enabled'])) {
            $md = (int) ($settings['monthly_day'] ?? 1);
            $md = ($md >= 1 && $md <= 28) ? $md : 1;
            $c = $now->copy()->startOfMonth()->setDay($md)->setTime($hh, $mm, 0);
            if ($c->lessThanOrEqualTo($now)) { $c = $now->copy()->startOfMonth()->addMonthNoOverflow()->setDay($md)->setTime($hh, $mm, 0); }
            $nextRuns[] = ['label' => 'Laporan bulanan', 'at' => $c];
        }
        usort($nextRuns, fn ($a, $b) => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());
    }

    $badge = [
        'generated' => ['bg-blue-100 text-blue-700', 'Dibuat'],
        'sent'      => ['bg-green-100 text-green-700', 'Terkirim'],
        'partial'   => ['bg-yellow-100 text-yellow-700', 'Sebagian'],
        'failed'    => ['bg-red-100 text-red-700', 'Gagal'],
    ];
    $periodName = ['weekly' => 'Mingguan', 'monthly' => 'Bulanan'];
    $fmtDate = function ($v, $f = 'd/m/Y') {
        try { $c = \Carbon\Carbon::make($v); return $c ? $c->format($f) : '-'; } catch (\Throwable $e) { return '-'; }
    };
    $hasReports = isset($reports) && $reports !== null && count($reports) > 0;
@endphp
<div class="space-y-5">

    <div>
        <h1 class="text-2xl font-bold text-gray-800">Laporan Owner Otomatis</h1>
        <p class="text-gray-500 text-sm mt-1">Ringkasan bisnis (pendapatan, tagihan, tunggakan, pelanggan, tiket, insiden) dalam PDF yang dikirim otomatis ke owner lewat WhatsApp dan/atau email.</p>
    </div>

    @if($errors->any())
    <div class="px-4 py-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl">
        <p class="font-semibold mb-1"><i class="fas fa-circle-exclamation mr-1"></i> Periksa kembali isian:</p>
        <ul class="list-disc pl-5 space-y-0.5">
            @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    {{-- Kartu status --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-4">
            <p class="text-xs text-gray-500">Status pengiriman otomatis</p>
            @if(!empty($settings['enabled']))
            <p class="text-lg font-bold text-green-600"><i class="fas fa-circle-check mr-1"></i> Aktif</p>
            @if(count($nextRuns))
            <p class="text-sm text-gray-600 mt-1">
                Berikutnya: <b>{{ $nextRuns[0]['label'] }}</b> pada
                <b>{{ $days[$nextRuns[0]['at']->dayOfWeekIso] ?? '' }}, {{ $nextRuns[0]['at']->format('d/m/Y') }}</b>
                pukul <b>{{ $nextRuns[0]['at']->format('H:i') }}</b>.
            </p>
            @if(count($nextRuns) > 1)
            <p class="text-xs text-gray-400 mt-0.5">Lalu {{ strtolower($nextRuns[1]['label']) }}: {{ $nextRuns[1]['at']->format('d/m/Y H:i') }}.</p>
            @endif
            @else
            <p class="text-sm text-yellow-700 mt-1">Aktif, tetapi jadwal mingguan &amp; bulanan sama-sama dimatikan — tidak ada laporan yang dikirim.</p>
            @endif
            @else
            <p class="text-lg font-bold text-gray-500"><i class="fas fa-circle-pause mr-1"></i> Nonaktif</p>
            <p class="text-sm text-gray-500 mt-1">Laporan tidak dikirim otomatis. Anda tetap bisa membuat laporan manual di bawah.</p>
            @endif
        </div>

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-4">
            <p class="text-xs text-gray-500">WhatsApp</p>
            @if($waReady)
            <p class="text-lg font-bold text-green-600"><i class="fab fa-whatsapp mr-1"></i> Siap</p>
            @else
            <p class="text-lg font-bold text-red-600"><i class="fab fa-whatsapp mr-1"></i> Belum siap</p>
            <p class="text-xs text-red-600 mt-1">Gateway WhatsApp belum terhubung/dikonfigurasi. Laporan via WA akan gagal terkirim.</p>
            @endif
            <p class="text-xs text-gray-500 mt-1">
                {{ !empty($settings['send_wa']) ? 'Kanal WA aktif' : 'Kanal WA tidak dipakai' }}
                · {{ count($waList) }} nomor tujuan
            </p>
            @if(!empty($settings['send_wa']) && !count($waList))
            <p class="text-xs text-yellow-700 mt-1"><i class="fas fa-triangle-exclamation mr-1"></i> Nomor WA owner belum diisi.</p>
            @endif
        </div>

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-4">
            <p class="text-xs text-gray-500">Email</p>
            @if($mailReady)
            <p class="text-lg font-bold text-green-600"><i class="fas fa-envelope mr-1"></i> Siap</p>
            @else
            <p class="text-lg font-bold text-red-600"><i class="fas fa-envelope mr-1"></i> Belum siap</p>
            <p class="text-xs text-red-600 mt-1">Pengaturan SMTP/mail belum lengkap. Laporan via email akan gagal terkirim.</p>
            @endif
            <p class="text-xs text-gray-500 mt-1">
                {{ !empty($settings['send_email']) ? 'Kanal email aktif' : 'Kanal email tidak dipakai' }}
                · {{ count($emailList) }} alamat tujuan
            </p>
            @if(!empty($settings['send_email']) && !count($emailList))
            <p class="text-xs text-yellow-700 mt-1"><i class="fas fa-triangle-exclamation mr-1"></i> Email owner belum diisi.</p>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        {{-- Pengaturan --}}
        <form method="POST" action="{{ route('owner-report.settings') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-4"
              x-data="{ enabled: {{ $enabled ? 'true' : 'false' }}, weekly: {{ $weeklyEnabled ? 'true' : 'false' }}, monthly: {{ $monthlyEnabled ? 'true' : 'false' }} }">
            @csrf
            <h2 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h2>

            <input type="hidden" name="enabled" value="0">
            <label class="flex items-start gap-2 text-sm text-gray-700 font-medium">
                <input type="checkbox" name="enabled" value="1" x-model="enabled" @checked($enabled) class="rounded mt-0.5">
                Aktifkan pengiriman laporan otomatis
            </label>

            <div class="space-y-4" :class="enabled ? '' : 'opacity-50'">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="border border-gray-100 rounded-lg p-3 space-y-2">
                        <input type="hidden" name="weekly_enabled" value="0">
                        <label class="flex items-start gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="weekly_enabled" value="1" x-model="weekly" @checked($weeklyEnabled) class="rounded mt-0.5">
                            Laporan mingguan
                        </label>
                        <div :class="weekly ? '' : 'opacity-50'">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Dikirim setiap hari</label>
                            <select name="weekly_day" class="{{ $inp }} bg-white">
                                @foreach($days as $num => $name)
                                <option value="{{ $num }}" @selected($weeklyDay === $num)>{{ $name }}</option>
                                @endforeach
                            </select>
                            <p class="text-xs text-gray-400 mt-1">Berisi data 7 hari sebelumnya (Senin–Minggu).</p>
                        </div>
                    </div>
                    <div class="border border-gray-100 rounded-lg p-3 space-y-2">
                        <input type="hidden" name="monthly_enabled" value="0">
                        <label class="flex items-start gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="monthly_enabled" value="1" x-model="monthly" @checked($monthlyEnabled) class="rounded mt-0.5">
                            Laporan bulanan
                        </label>
                        <div :class="monthly ? '' : 'opacity-50'">
                            <label class="block text-xs font-medium text-gray-600 mb-1">Dikirim setiap tanggal</label>
                            <select name="monthly_day" class="{{ $inp }} bg-white">
                                @for($d = 1; $d <= 28; $d++)
                                <option value="{{ $d }}" @selected($monthlyDay === $d)>{{ $d }}</option>
                                @endfor
                            </select>
                            <p class="text-xs text-gray-400 mt-1">Berisi data bulan sebelumnya.</p>
                        </div>
                    </div>
                </div>

                <div class="sm:w-1/2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Jam kirim</label>
                    <input type="time" name="send_time" value="{{ $sendTime }}" class="{{ $inp }}">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nomor WhatsApp owner</label>
                    <input type="text" name="wa_numbers" value="{{ $waNumbers }}" placeholder="08123456789, 08987654321" class="{{ $inp }}" autocomplete="off">
                    <p class="text-xs text-gray-400 mt-1">Bisa lebih dari satu, pisahkan dengan koma.</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email owner</label>
                    <input type="text" name="emails" value="{{ $emails }}" placeholder="owner@contoh.com, direktur@contoh.com" class="{{ $inp }}" autocomplete="off">
                    <p class="text-xs text-gray-400 mt-1">Bisa lebih dari satu, pisahkan dengan koma.</p>
                </div>

                <div>
                    <p class="block text-sm font-medium text-gray-700 mb-1">Kirim lewat</p>
                    <div class="flex flex-wrap gap-x-6 gap-y-2">
                        <input type="hidden" name="send_wa" value="0">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="send_wa" value="1" @checked($sendWa) class="rounded"> <i class="fab fa-whatsapp text-green-600"></i> WhatsApp
                        </label>
                        <input type="hidden" name="send_email" value="0">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="send_email" value="1" @checked($sendEmail) class="rounded"> <i class="fas fa-envelope text-blue-600"></i> Email
                        </label>
                    </div>
                    @if(!$waReady && $sendWa)
                    <p class="text-xs text-red-600 mt-1"><i class="fas fa-triangle-exclamation mr-1"></i> WhatsApp dipilih tetapi gateway belum siap.</p>
                    @endif
                    @if(!$mailReady && $sendEmail)
                    <p class="text-xs text-red-600 mt-1"><i class="fas fa-triangle-exclamation mr-1"></i> Email dipilih tetapi pengaturan mail belum siap.</p>
                    @endif
                </div>
            </div>

            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
                <i class="fas fa-save"></i> Simpan Pengaturan
            </button>
        </form>

        {{-- Aksi manual --}}
        <div class="space-y-5">
            <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
                <h2 class="font-semibold text-gray-800"><i class="fas fa-eye text-blue-500 mr-1"></i> Pratinjau</h2>
                <p class="text-sm text-gray-500">Lihat isi laporan periode terakhir tanpa menyimpan atau mengirim.</p>
                <div class="flex flex-col sm:flex-row gap-2">
                    <a href="{{ route('owner-report.preview', ['period' => 'weekly']) }}" target="_blank" rel="noopener"
                       class="inline-flex items-center justify-center gap-2 px-4 py-2 border border-blue-200 text-blue-700 bg-blue-50 text-sm font-medium rounded-xl hover:bg-blue-100">
                        <i class="fas fa-calendar-week"></i> Pratinjau Mingguan
                    </a>
                    <a href="{{ route('owner-report.preview', ['period' => 'monthly']) }}" target="_blank" rel="noopener"
                       class="inline-flex items-center justify-center gap-2 px-4 py-2 border border-blue-200 text-blue-700 bg-blue-50 text-sm font-medium rounded-xl hover:bg-blue-100">
                        <i class="fas fa-calendar-days"></i> Pratinjau Bulanan
                    </a>
                </div>
            </div>

            <form method="POST" action="{{ route('owner-report.generate') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3"
                  x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <h2 class="font-semibold text-gray-800"><i class="fas fa-bolt text-blue-500 mr-1"></i> Buat Laporan Sekarang</h2>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Periode</label>
                    <select name="period" class="{{ $inp }} bg-white">
                        <option value="weekly" @selected(old('period') !== 'monthly')>Mingguan (minggu lalu)</option>
                        <option value="monthly" @selected(old('period') === 'monthly')>Bulanan (bulan lalu)</option>
                    </select>
                </div>
                <p class="text-xs text-gray-400">"Buat sekarang" hanya menyimpan PDF ke riwayat. "Buat &amp; kirim" juga mengirimkannya ke nomor WA / email owner sesuai pengaturan yang tersimpan.</p>
                <div class="flex flex-col sm:flex-row gap-2">
                    <button type="submit" name="send" value="0"
                            class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-medium rounded-xl hover:bg-gray-50 disabled:opacity-50">
                        <i class="fas fa-file-circle-plus"></i> Buat sekarang
                    </button>
                    <button type="submit" name="send" value="1"
                            onclick="return confirm('Buat laporan dan kirim ke owner sekarang?')"
                            class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-xl hover:bg-blue-700 disabled:opacity-50">
                        <i class="fas fa-paper-plane"></i> Buat &amp; kirim sekarang
                    </button>
                </div>
                <p x-show="busy" x-cloak class="text-xs text-gray-500"><i class="fas fa-spinner fa-spin mr-1"></i> Sedang membuat laporan, mohon tunggu...</p>
            </form>
        </div>
    </div>

    {{-- Riwayat --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between">
            <h2 class="font-semibold text-gray-800"><i class="fas fa-clock-rotate-left text-blue-500 mr-1"></i> Riwayat Laporan</h2>
            <div class="flex items-center gap-3">
                @if(isset($reports) && method_exists($reports, 'total'))
                <span class="text-sm text-gray-500">{{ $reports->total() }} laporan</span>
                @endif
                <a href="{{ route('owner-report.export') }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-gray-300 text-gray-700 text-sm rounded-lg hover:bg-gray-50" title="Ekspor KPI riwayat laporan ke Excel">
                    <i class="fas fa-file-excel text-green-600"></i> Ekspor Excel
                </a>
            </div>
        </div>

        @if(!$hasReports)
        <div class="px-5 py-10 text-center text-sm text-gray-400">
            <i class="fas fa-inbox text-2xl mb-2 block"></i> Belum ada laporan yang dibuat.
        </div>
        @else
        {{-- Tampilan HP: kartu --}}
        <div class="divide-y divide-gray-100 md:hidden">
            @foreach($reports as $r)
            @php
                [$bCls, $bLabel] = $badge[$r->status] ?? ['bg-gray-100 text-gray-600', ucfirst((string) $r->status)];
                $sentTo = is_array($r->sent_to) ? $r->sent_to : [];
                $canDownload = $r->status !== 'failed' || !empty($r->file_path);
            @endphp
            <div class="px-4 py-3 space-y-1.5">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-800">{{ $r->period_label ?: ($periodName[$r->period] ?? $r->period) }}</p>
                        <p class="text-xs text-gray-500">{{ $periodName[$r->period] ?? $r->period }} · {{ $fmtDate($r->period_start) }} – {{ $fmtDate($r->period_end) }}</p>
                    </div>
                    <span class="shrink-0 px-2 py-0.5 rounded-full text-xs font-medium {{ $bCls }}">{{ $bLabel }}</span>
                </div>
                @if(count($sentTo))
                <div class="flex flex-wrap gap-1">
                    @foreach($sentTo as $s)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs {{ !empty($s['ok']) ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700' }}">
                        <i class="{{ ($s['channel'] ?? '') === 'email' ? 'fas fa-envelope' : 'fab fa-whatsapp' }}"></i>
                        {{ $s['to'] ?? '-' }} {{ !empty($s['ok']) ? '✓' : '✗' }}
                    </span>
                    @endforeach
                </div>
                @endif
                @if($r->error)
                <p class="text-xs text-red-600 break-words" title="{{ $r->error }}">{{ \Illuminate\Support\Str::limit((string) $r->error, 120) }}</p>
                @endif
                <div class="flex items-center justify-between">
                    <span class="text-xs text-gray-400">Dibuat {{ $fmtDate($r->created_at, 'd/m/Y H:i') }}</span>
                    @if($canDownload)
                    <a href="{{ route('owner-report.download', $r) }}" class="inline-flex items-center gap-1 text-xs font-medium text-blue-600 hover:text-blue-800">
                        <i class="fas fa-download"></i> Unduh PDF
                    </a>
                    @endif
                </div>
            </div>
            @endforeach
        </div>

        {{-- Tampilan desktop: tabel --}}
        <div class="overflow-x-auto hidden md:block">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3 text-left">Periode</th>
                        <th class="px-5 py-3 text-left">Label</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3 text-left">Terkirim ke</th>
                        <th class="px-5 py-3 text-left">Dibuat</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($reports as $r)
                    @php
                        [$bCls, $bLabel] = $badge[$r->status] ?? ['bg-gray-100 text-gray-600', ucfirst((string) $r->status)];
                        $sentTo = is_array($r->sent_to) ? $r->sent_to : [];
                        $canDownload = $r->status !== 'failed' || !empty($r->file_path);
                    @endphp
                    <tr class="hover:bg-gray-50 align-top">
                        <td class="px-5 py-3 whitespace-nowrap">
                            <p class="font-medium text-gray-800">{{ $periodName[$r->period] ?? $r->period }}</p>
                            <p class="text-xs text-gray-500">{{ $fmtDate($r->period_start) }} – {{ $fmtDate($r->period_end) }}</p>
                        </td>
                        <td class="px-5 py-3 text-gray-700">
                            {{ $r->period_label ?: '-' }}
                            @if($r->error)
                            <p class="text-xs text-red-600 mt-0.5 max-w-xs break-words" title="{{ $r->error }}">{{ \Illuminate\Support\Str::limit((string) $r->error, 100) }}</p>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-center">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $bCls }}">{{ $bLabel }}</span>
                        </td>
                        <td class="px-5 py-3">
                            @forelse($sentTo as $s)
                            <div class="text-xs whitespace-nowrap {{ !empty($s['ok']) ? 'text-green-700' : 'text-red-600' }}">
                                <i class="{{ ($s['channel'] ?? '') === 'email' ? 'fas fa-envelope' : 'fab fa-whatsapp' }} w-4"></i>
                                {{ $s['to'] ?? '-' }} {{ !empty($s['ok']) ? '✓' : '✗' }}
                            </div>
                            @empty
                            <span class="text-xs text-gray-400">Tidak dikirim</span>
                            @endforelse
                        </td>
                        <td class="px-5 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $fmtDate($r->created_at, 'd/m/Y H:i') }}</td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            @if($canDownload)
                            <a href="{{ route('owner-report.download', $r) }}" class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-blue-700 bg-blue-50 rounded-lg hover:bg-blue-100">
                                <i class="fas fa-download"></i> Unduh PDF
                            </a>
                            @else
                            <span class="text-xs text-gray-400">-</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif

        @if(isset($reports) && method_exists($reports, 'hasPages') && $reports->hasPages())
        <div class="px-5 py-3 border-t border-gray-100">{{ $reports->links() }}</div>
        @endif
    </div>
</div>
@endsection
