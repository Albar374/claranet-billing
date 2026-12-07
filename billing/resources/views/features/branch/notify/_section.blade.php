{{--
    MULTI CABANG — Operasional per Cabang (di-include halaman /cabang lewat
    @includeIf('features.branch.notify._section')). Mandiri: membaca data sendiri.
    Isi: pengaturan teknisi per cabang + notifikasi WA per cabang (grup / nomor) per event.
--}}
@php
    $bnReady = class_exists(\App\Support\Features\Branch\BranchNotify::class) && \App\Support\Features\Branch\BranchNotify::ready();
    $bnCanEdit = \App\Http\Controllers\Features\BranchNotifyController::canManage();
    $bnEvents = \App\Support\Features\Branch\BranchNotify::EVENTS;
    $bnTypes = \App\Support\Features\Branch\BranchNotify::TYPES;
    $bnBranches = collect();
    $bnTargets = collect();
    if ($bnReady) {
        try {
            $bnAllowed = \App\Support\Features\Branch\BranchAccess::allowedIds(); // user terbatas: hanya cabangnya
            $bnBranches = \App\Models\Branch::orderBy('name')
                ->when($bnAllowed !== null, fn ($q) => $q->whereIn('id', $bnAllowed))->get(['id', 'name', 'code', 'is_active']);
            $bnTargets = \App\Models\BranchNotifyTarget::orderBy('branch_id')->orderBy('event')
                ->when($bnAllowed !== null, fn ($q) => $q->whereIn('branch_id', $bnAllowed))->get();
        } catch (\Throwable $e) {
            $bnReady = false;
        }
    }
    $bnSettings = [
        'branch_notify_enabled'     => (bool) (int) setting('branch_notify_enabled', 0),
        'branch_strict_technicians' => (bool) (int) setting('branch_strict_technicians', 0),
    ];
    $bnHours = (int) setting('branch_notify_overdue_hours', 24) ?: 24;
    $bnInp = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500';
    $bnBranchName = fn ($id) => optional($bnBranches->firstWhere('id', $id))->name ?? ('#' . $id);
@endphp

<div id="notifikasi-cabang" class="space-y-4">
    <div>
        <h2 class="text-lg font-bold text-gray-800"><i class="fas fa-bell text-blue-500 mr-1"></i> Operasional per Cabang</h2>
        <p class="text-gray-500 text-sm mt-1">Penugasan teknisi mengikuti cabang pelanggan, dan notifikasi WhatsApp (tiket baru, tiket overdue, pembayaran, pelanggan baru) dikirim juga ke grup/nomor cabang. Notifikasi grup yang sudah ada tetap berjalan seperti biasa.</p>
    </div>

    @unless($bnReady)
    <div class="px-4 py-2.5 bg-yellow-50 border border-yellow-200 text-yellow-800 text-sm rounded-xl">
        <i class="fas fa-circle-info mr-1"></i> Tabel notifikasi cabang belum ada. Jalankan <code>php artisan migrate</code>.
    </div>
    @else

    @if($bnCanEdit)
    <form method="POST" action="{{ route('branches.notify.settings.update') }}" class="bg-white rounded-xl border border-gray-100 shadow-sm p-5 space-y-3">
        @csrf
        <h3 class="font-semibold text-gray-800"><i class="fas fa-sliders text-blue-500 mr-1"></i> Pengaturan</h3>
        <label class="flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="branch_strict_technicians" value="1" @checked($bnSettings['branch_strict_technicians']) class="rounded mt-0.5">
            <span>Hanya tampilkan teknisi cabang pelanggan saat menugaskan tiket <span class="text-gray-400">(mati = teknisi cabang ditampilkan paling atas, teknisi lain tetap bisa dipilih; cabang tanpa teknisi tetap menampilkan semua)</span></span>
        </label>
        <label class="flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="branch_notify_enabled" value="1" @checked($bnSettings['branch_notify_enabled']) class="rounded mt-0.5">
            <span>Aktifkan notifikasi WhatsApp per cabang (ke tujuan di bawah)</span>
        </label>
        <div class="flex items-center gap-2 text-sm text-gray-700">
            <span>Tiket dianggap overdue setelah</span>
            <input type="number" name="branch_notify_overdue_hours" min="1" max="720" value="{{ $bnHours }}" class="w-24 px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
            <span>jam</span>
        </div>
        <p class="text-xs text-gray-400">Pengecekan tiket overdue tiap jam (command <code>branch:notify-overdue</code>), maksimal sekali per tiket per tujuan per hari. Dikirim memakai gateway WhatsApp default.</p>
        <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white text-sm font-medium rounded-xl hover:bg-gray-700">
            <i class="fas fa-save"></i> Simpan
        </button>
    </form>
    @endif

    <div class="bg-white rounded-xl shadow-sm border border-gray-100">
        <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3">
            <h3 class="font-semibold text-gray-800"><i class="fab fa-whatsapp text-green-500 mr-1"></i> Tujuan Notifikasi Cabang</h3>
            <span class="text-sm text-gray-500">{{ $bnTargets->count() }} tujuan</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase">
                    <tr>
                        <th class="px-5 py-2 text-left">Cabang</th>
                        <th class="px-5 py-2 text-left">Event</th>
                        <th class="px-5 py-2 text-left">Tujuan</th>
                        <th class="px-5 py-2 text-left">Terakhir</th>
                        <th class="px-5 py-2 text-center">Status</th>
                        @if($bnCanEdit)<th class="px-5 py-2 text-right">Aksi</th>@endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($bnTargets as $t)
                    <tr>
                        <td class="px-5 py-2.5 font-medium text-gray-800">{{ $bnBranchName($t->branch_id) }}</td>
                        <td class="px-5 py-2.5 text-gray-600">{{ $bnEvents[$t->event] ?? $t->event }}</td>
                        <td class="px-5 py-2.5 text-gray-600">
                            <span class="text-xs text-gray-400">{{ $bnTypes[$t->target_type] ?? $t->target_type }}</span><br>
                            <span class="font-mono text-xs">{{ $t->value }}</span>
                            @if($t->label)<span class="text-gray-400"> — {{ $t->label }}</span>@endif
                        </td>
                        <td class="px-5 py-2.5 text-xs">
                            @if($t->last_error)
                                <span class="text-red-600" title="{{ $t->last_error }}"><i class="fas fa-triangle-exclamation"></i> {{ \Illuminate\Support\Str::limit($t->last_error, 60) }}</span>
                            @elseif($t->last_sent_at)
                                <span class="text-gray-500">{{ $t->last_sent_at->isoFormat('D MMM YYYY, HH:mm') }}</span>
                            @else
                                <span class="text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-5 py-2.5 text-center">
                            @if($t->is_active)
                                <span class="px-2 py-0.5 rounded-full text-xs bg-green-50 text-green-700">Aktif</span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-xs bg-gray-100 text-gray-500">Nonaktif</span>
                            @endif
                        </td>
                        @if($bnCanEdit)
                        <td class="px-5 py-2.5 text-right whitespace-nowrap">
                            <form method="POST" action="{{ route('branches.notify.test', $t->id) }}" class="inline">
                                @csrf
                                <button type="submit" class="text-blue-600 hover:underline text-xs"><i class="fas fa-paper-plane"></i> Tes</button>
                            </form>
                            <form method="POST" action="{{ route('branches.notify.toggle', $t->id) }}" class="inline ml-2">
                                @csrf
                                <button type="submit" class="text-gray-600 hover:underline text-xs">{{ $t->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                            <form method="POST" action="{{ route('branches.notify.destroy', $t->id) }}" class="inline ml-2" onsubmit="return confirm('Hapus tujuan notifikasi ini?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="text-red-600 hover:underline text-xs"><i class="fas fa-trash"></i> Hapus</button>
                            </form>
                        </td>
                        @endif
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-5 py-6 text-center text-gray-400">Belum ada tujuan notifikasi cabang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($bnCanEdit)
            @if($bnBranches->isEmpty())
            <p class="border-t border-gray-100 px-5 py-4 text-sm text-gray-500">Tambahkan cabang terlebih dahulu untuk mengatur tujuan notifikasi.</p>
            @else
            <form method="POST" action="{{ route('branches.notify.store') }}" class="border-t border-gray-100 p-5 grid grid-cols-1 sm:grid-cols-6 gap-3 items-end">
                @csrf
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Cabang</label>
                    <select name="branch_id" required class="{{ $bnInp }} bg-white">
                        @foreach($bnBranches as $b)
                        <option value="{{ $b->id }}" @selected(old('branch_id') == $b->id)>{{ $b->name }}{{ $b->is_active ? '' : ' (nonaktif)' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Event</label>
                    <select name="event" required class="{{ $bnInp }} bg-white">
                        @foreach($bnEvents as $k => $label)
                        <option value="{{ $k }}" @selected(old('event') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">Jenis tujuan</label>
                    <select name="target_type" required class="{{ $bnInp }} bg-white">
                        @foreach($bnTypes as $k => $label)
                        <option value="{{ $k }}" @selected(old('target_type') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs text-gray-500 mb-1">ID grup (…@g.us) / nomor WA</label>
                    <input type="text" name="value" required maxlength="120" value="{{ old('value') }}" placeholder="120363xxxx@g.us atau 0812xxxx" class="{{ $bnInp }}">
                    @error('value')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    <input type="text" name="label" maxlength="120" value="{{ old('label') }}" placeholder="Keterangan (opsional), mis. Grup NOC Cabang" class="{{ $bnInp }} mt-2">
                </div>
                <div>
                    <button type="submit" class="inline-flex items-center gap-1 px-3 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700"><i class="fas fa-plus"></i> Tambah</button>
                </div>
            </form>
            @endif
        @endif
    </div>
    @endif
</div>
