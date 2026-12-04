@extends('layouts.app')
@section('title', 'Pelanggan Berisiko')
@section('breadcrumb')
<span class="text-gray-400">Pelanggan</span>
<i class="fas fa-chevron-right text-gray-300 text-xs"></i>
<span class="text-gray-600">Pelanggan Berisiko</span>
@endsection

@section('content')
<div class="space-y-5" x-data="{ showSettings: false }">

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">Pelanggan Berisiko</h1>
            <p class="text-gray-500 text-sm mt-1">Pelanggan aktif yang berpotensi berhenti — hubungi lebih dulu sebelum mereka pergi</p>
        </div>
        @if($canEdit && !$notReady)
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('churn.recompute') }}">
                @csrf
                <button class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl">
                    <i class="fas fa-rotate"></i> Hitung ulang
                </button>
            </form>
            <button type="button" @click="showSettings = !showSettings"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-xl">
                <i class="fas fa-gear"></i> Pengaturan
            </button>
        </div>
        @endif
    </div>

    @if(session('success'))
    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
    @endif
    @if(session('error'))
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-exclamation"></i> {{ session('error') }}
    </div>
    @endif
    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">{{ $errors->first() }}</div>
    @endif

    @if($notReady)
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-14 text-center text-gray-500">
        <i class="fas fa-database text-3xl text-gray-300 mb-3"></i>
        <p>Tabel Pelanggan Berisiko belum tersedia. Jalankan migrasi terlebih dahulu.</p>
    </div>
    @else

    @if(!$enabled)
    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm flex items-center gap-2">
        <i class="fas fa-circle-info"></i> Fitur Pelanggan Berisiko sedang nonaktif — skor tidak dihitung ulang otomatis dan tidak tampil di Laporan Owner.
    </div>
    @endif

    {{-- Pengaturan --}}
    @if($canEdit)
    <form x-show="showSettings" x-cloak method="POST" action="{{ route('churn.settings.update') }}"
          class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
        @csrf @method('PUT')
        <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
            <input type="checkbox" name="churn_enabled" value="1" class="rounded" @checked($settings['churn_enabled'] === '1')>
            Aktifkan Pelanggan Berisiko (hitung otomatis tiap malam 02:30 &amp; tampil di Laporan Owner)
        </label>
        <div>
            <h3 class="font-semibold text-gray-800 text-sm mb-2">Bobot poin (skor dibatasi 100)</h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach(\App\Support\Features\Churn\ChurnRisk::SETTINGS as $key => [$default, $label])
                    @continue(in_array($key, ['churn_enabled', 'churn_wa_template'], true))
                    <label class="text-xs text-gray-600">{{ $label }}
                        <input type="number" name="{{ $key }}" min="0" max="{{ $key === 'churn_ticket_days' ? 365 : 100 }}"
                               value="{{ old($key, $settings[$key] !== '' ? $settings[$key] : $default) }}"
                               class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm">
                    </label>
                @endforeach
            </div>
        </div>
        <label class="block text-sm text-gray-600">Template pesan WhatsApp
            <textarea name="churn_wa_template" rows="5" class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm font-mono">{{ old('churn_wa_template', $settings['churn_wa_template']) }}</textarea>
            <span class="text-xs text-gray-400">Variabel: {nama} {id_pelanggan} {paket} {nama_isp}</span>
        </label>
        <div class="flex justify-end">
            <button class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-xl"><i class="fas fa-save"></i> Simpan</button>
        </div>
    </form>
    @endif

    {{-- Ringkasan --}}
    @php
        $lvlUrl = fn ($l) => request()->fullUrlWithQuery(['level' => $l, 'page' => null]);
        $badges = \App\Support\Features\Churn\ChurnRisk::LEVEL_BADGES;
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ $lvlUrl('tinggi') }}" class="bg-white rounded-xl shadow-sm border {{ $filters['level'] === 'tinggi' ? 'border-red-300' : 'border-gray-100' }} p-4 hover:border-red-300">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Risiko tinggi</p>
            <p class="text-3xl font-bold text-red-600 mt-1">{{ number_format($counts['tinggi'], 0, ',', '.') }}</p>
        </a>
        <a href="{{ $lvlUrl('sedang') }}" class="bg-white rounded-xl shadow-sm border {{ $filters['level'] === 'sedang' ? 'border-amber-300' : 'border-gray-100' }} p-4 hover:border-amber-300">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Risiko sedang</p>
            <p class="text-3xl font-bold text-amber-600 mt-1">{{ number_format($counts['sedang'], 0, ',', '.') }}</p>
        </a>
        <a href="{{ $lvlUrl('rendah') }}" class="bg-white rounded-xl shadow-sm border {{ $filters['level'] === 'rendah' ? 'border-emerald-300' : 'border-gray-100' }} p-4 hover:border-emerald-300">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Risiko rendah</p>
            <p class="text-3xl font-bold text-emerald-600 mt-1">{{ number_format($counts['rendah'], 0, ',', '.') }}</p>
        </a>
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4">
            <p class="text-xs text-gray-500 uppercase tracking-wide">Terakhir dihitung</p>
            <p class="text-lg font-semibold text-gray-800 mt-2">{{ $computedAt ? \Illuminate\Support\Carbon::parse($computedAt)->format('d/m/Y H:i') : 'Belum pernah' }}</p>
            <p class="text-xs text-gray-400 mt-1">Otomatis tiap malam 02:30</p>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 flex flex-wrap items-end gap-3">
        <label class="text-xs text-gray-500">Level
            <select name="level" class="block mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
                <option value="berisiko" @selected($filters['level'] === 'berisiko')>Tinggi + Sedang</option>
                <option value="tinggi" @selected($filters['level'] === 'tinggi')>Tinggi</option>
                <option value="sedang" @selected($filters['level'] === 'sedang')>Sedang</option>
                <option value="rendah" @selected($filters['level'] === 'rendah')>Rendah</option>
                <option value="semua" @selected($filters['level'] === 'semua')>Semua</option>
            </select>
        </label>
        <label class="text-xs text-gray-500">Zona
            <select name="zone" class="block mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
                <option value="">Semua zona</option>
                @foreach($zoneList as $z)
                <option value="{{ $z->id }}" @selected($filters['zone'] === (int) $z->id)>{{ $z->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs text-gray-500">Pelanggan
            <select name="scope" class="block mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
                <option value="isp" @selected($filters['scope'] === 'isp')>ISP (langsung)</option>
                <option value="reseller" @selected($filters['scope'] === 'reseller')>Mitra</option>
                <option value="all" @selected($filters['scope'] === 'all')>Semua</option>
            </select>
        </label>
        <label class="text-xs text-gray-500">Cari
            <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Nama / ID / WA" class="block mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
        </label>
        <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
        <input type="hidden" name="dir" value="{{ $filters['dir'] }}">
        <button class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg"><i class="fas fa-filter mr-1"></i> Terapkan</button>
        <a href="{{ route('churn.index') }}" class="px-4 py-2 text-sm text-gray-500 hover:text-gray-700">Reset</a>
        @unless(auth()->user()?->hidesNominal())
        <a href="{{ route('churn.export', array_filter($filters, fn ($v) => $v !== null && $v !== '')) }}"
           class="inline-flex items-center gap-1 px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-semibold rounded-lg">
            <i class="fas fa-file-excel"></i> Ekspor Excel
        </a>
        @endunless
    </form>

    {{-- Daftar --}}
    @php
        $sortLink = function (string $key, string $label) use ($filters) {
            $active = $filters['sort'] === $key;
            $dir = $active && $filters['dir'] === 'desc' ? 'asc' : 'desc';
            $icon = $active ? ($filters['dir'] === 'desc' ? 'fa-sort-down' : 'fa-sort-up') : 'fa-sort text-gray-300';
            return '<a href="' . e(request()->fullUrlWithQuery(['sort' => $key, 'dir' => $dir, 'page' => null])) . '" class="inline-flex items-center gap-1 hover:text-gray-700">'
                . e($label) . ' <i class="fas ' . $icon . '"></i></a>';
        };
    @endphp
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-4 py-3 text-left">{!! $sortLink('name', 'Pelanggan') !!}</th>
                        <th class="px-4 py-3 text-left">{!! $sortLink('score', 'Skor') !!}</th>
                        <th class="px-4 py-3 text-left">Alasan</th>
                        <th class="px-4 py-3 text-left">{!! $sortLink('followup', 'Tindak lanjut') !!}</th>
                        @if($canEdit)<th class="px-4 py-3 text-left">Aksi</th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($rows as $r)
                    @php
                        $reasons = json_decode((string) $r->reasons, true) ?: [];
                        $lf = $lastFollow->get($r->customer_id);
                        $hasWa = \App\Support\Features\Churn\ChurnRisk::phone($r->whatsapp) !== '';
                    @endphp
                    <tr class="align-top" x-data="{ panel: null }">
                        <td class="px-4 py-3">
                            <a href="{{ route('customers.show', $r->customer_id) }}" class="font-semibold text-gray-800 hover:text-blue-600">{{ $r->name }}</a>
                            <p class="text-xs text-gray-400 font-mono">{{ $r->code }}</p>
                            <p class="text-xs text-gray-500">{{ $r->package_name ?: '-' }}{{ $r->zone_name ? ' · ' . $r->zone_name : '' }}</p>
                            @if($r->service_status === 'isolir')
                            <span class="inline-flex mt-1 px-2 py-0.5 rounded-full text-[11px] bg-red-50 text-red-600">Isolir</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="text-2xl font-bold {{ $r->level === 'tinggi' ? 'text-red-600' : ($r->level === 'sedang' ? 'text-amber-600' : 'text-emerald-600') }}">{{ $r->score }}</span>
                            <span class="inline-flex ml-1 px-2 py-0.5 rounded-full text-xs font-medium {{ $badges[$r->level] ?? '' }}">{{ \App\Support\Features\Churn\ChurnRisk::LEVELS[$r->level] ?? $r->level }}</span>
                        </td>
                        <td class="px-4 py-3">
                            @forelse($reasons as $rs)
                            <div class="text-gray-700 text-xs leading-5"><i class="fas fa-circle text-[5px] align-middle text-gray-400 mr-1"></i>{{ $rs['text'] ?? '' }} <span class="text-gray-400">(+{{ (int) ($rs['points'] ?? 0) }})</span></div>
                            @empty
                            <span class="text-xs text-gray-400">Tidak ada sinyal risiko</span>
                            @endforelse
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600 whitespace-nowrap">
                            @if($lf)
                                <p class="font-medium">{{ $lf->actionLabel() }}</p>
                                <p class="text-gray-400">{{ $lf->created_at?->format('d/m/Y H:i') }}{{ $lf->user ? ' · ' . $lf->user->name : '' }}</p>
                                @if($lf->note)<p class="text-gray-500 max-w-[14rem] whitespace-normal">{{ \Illuminate\Support\Str::limit($lf->note, 80) }}</p>@endif
                            @else
                                <span class="text-gray-400">Belum ada</span>
                            @endif
                        </td>
                        @if($canEdit)
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1.5">
                                @if($hasWa)
                                <form method="POST" action="{{ route('churn.whatsapp', $r->customer_id) }}" target="_blank">
                                    @csrf
                                    <button class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-green-50 text-green-700 text-xs font-medium rounded-lg hover:bg-green-100">
                                        <i class="fab fa-whatsapp"></i> Hubungi via WA
                                    </button>
                                </form>
                                @endif
                                <button type="button" @click="panel = panel === 'contacted' ? null : 'contacted'"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-gray-100 text-gray-700 text-xs font-medium rounded-lg hover:bg-gray-200">
                                    <i class="fas fa-check"></i> Tandai sudah dihubungi
                                </button>
                                <button type="button" @click="panel = panel === 'ticket' ? null : 'ticket'"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-blue-50 text-blue-700 text-xs font-medium rounded-lg hover:bg-blue-100">
                                    <i class="fas fa-ticket"></i> Buat tiket cek jaringan
                                </button>
                                @if($promoEnabled)
                                <button type="button" @click="panel = panel === 'promo' ? null : 'promo'"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-purple-50 text-purple-700 text-xs font-medium rounded-lg hover:bg-purple-100">
                                    <i class="fas fa-tags"></i> Beri voucher/promo
                                </button>
                                @endif
                            </div>

                            <form x-show="panel === 'contacted'" x-cloak method="POST" action="{{ route('churn.followup', $r->customer_id) }}" class="mt-2 space-y-2">
                                @csrf
                                <input type="hidden" name="action" value="contacted">
                                <textarea name="note" rows="2" maxlength="500" placeholder="Hasil percakapan (opsional)" class="w-full border border-gray-200 rounded-lg px-2 py-1.5 text-xs"></textarea>
                                <button class="px-3 py-1.5 bg-gray-800 text-white text-xs font-medium rounded-lg">Simpan</button>
                            </form>
                            <form x-show="panel === 'ticket'" x-cloak method="POST" action="{{ route('churn.ticket', $r->customer_id) }}" class="mt-2 space-y-2">
                                @csrf
                                <textarea name="note" rows="2" maxlength="500" placeholder="Catatan untuk teknisi (opsional)" class="w-full border border-gray-200 rounded-lg px-2 py-1.5 text-xs"></textarea>
                                <button class="px-3 py-1.5 bg-blue-600 text-white text-xs font-medium rounded-lg">Buat tiket gangguan</button>
                            </form>
                            @if($promoEnabled)
                            <form x-show="panel === 'promo'" x-cloak method="POST" action="{{ route('promo.apply.store') }}" class="mt-2 space-y-2">
                                @csrf
                                <input type="hidden" name="target" value="customer">
                                <input type="hidden" name="ref" value="{{ $r->code }}">
                                <input type="text" name="code" required maxlength="40" placeholder="Kode promo, mis. HEMAT50" class="w-full border border-gray-200 rounded-lg px-2 py-1.5 text-xs uppercase">
                                <div class="flex items-center gap-2">
                                    <button class="px-3 py-1.5 bg-purple-600 text-white text-xs font-medium rounded-lg">Terapkan</button>
                                    <a href="{{ route('promo.index') }}" class="text-xs text-purple-700 hover:underline">Kelola promo</a>
                                </div>
                            </form>
                            @endif
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="{{ $canEdit ? 5 : 4 }}" class="px-4 py-12 text-center text-gray-400">
                        {{ $computedAt ? 'Tidak ada pelanggan pada filter ini.' : 'Skor belum dihitung — klik "Hitung ulang".' }}
                    </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())
        <div class="px-4 py-3 border-t border-gray-100">{{ $rows->links() }}</div>
        @endif
    </div>

    <p class="text-xs text-gray-400">Skor 0–100 dari: telat bayar &amp; tunggakan, isolir, tiket gangguan, survei kepuasan, pengajuan turun paket &amp; cuti.
        Level tinggi ≥ {{ \App\Support\Features\Churn\ChurnRisk::weights()['level_high'] }}, sedang ≥ {{ \App\Support\Features\Churn\ChurnRisk::weights()['level_medium'] }}.</p>
    @endif
</div>
@endsection
