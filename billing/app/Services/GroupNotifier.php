<?php

namespace App\Services;

use App\Models\GroupChannel;
use App\Models\GroupChannelLog;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi Grup — kirim event tiket & pemberitahuan ke grup Telegram / grup WhatsApp.
 *
 * Alur:
 *  - notify() hanya MENGANTRE event di memori. Saat request HTTP, antrean dikirim
 *    SETELAH response terkirim (app()->terminating), sehingga tidak memperlambat /
 *    menggagalkan request. Di console (artisan, queue worker, scheduler) dikirim langsung.
 *  - Sebelum dikirim, event dalam satu request digabung per subjek (satu aksi = satu pesan):
 *      * tiket baru  → hanya `ticket.created` (assigned/progress/status di request sama dibuang;
 *        teknisi & catatan sudah tercakup karena variabel dibaca SETELAH request selesai);
 *      * perubahan status → satu event (status awal pertama → status akhir terakhir);
 *        progress & assigned di request sama digabung (catatan masuk {catatan}, teknisi di {teknisi});
 *      * beberapa progress → satu pesan (catatan digabung); beberapa assigned → digabung.
 *  - Status → resolved/done = `ticket.resolved`, closed = `ticket.closed`, lainnya `ticket.status`.
 *    Saluran yang tidak berlangganan resolved/closed tetapi berlangganan `ticket.status` tetap
 *    menerima perubahan itu sebagai `ticket.status` (fallback) — tidak pernah dua pesan.
 *  - Setiap pengiriman dicatat di group_notification_logs; last_sent_at / last_error diperbarui.
 */
class GroupNotifier
{
    /** @var array<int, array{event:string, ctx:array}> */
    private static array $queue = [];
    private static bool $hooked = false;
    private static ?bool $ready = null;
    private static bool $disabled = false;

    public const STATUS_LABELS = [
        'open'           => 'Terbuka',
        'pending'        => 'Pending',
        'in_progress'    => 'Dikerjakan',
        'taking'         => 'Sedang Diambil',
        'pending_return' => 'Menunggu Serah Gudang',
        'resolved'       => 'Selesai',
        'done'           => 'Selesai',
        'closed'         => 'Ditutup',
        'cancelled'      => 'Dibatalkan',
    ];

    public const PRIORITY_LABELS = [
        'low' => 'Rendah', 'medium' => 'Normal', 'high' => 'Tinggi', 'critical' => 'KRITIS',
    ];

    /** Jenis tiket (kunci filter ticket_types). */
    public const TICKET_TYPES = [
        'gangguan'   => 'Gangguan',
        'pemasangan' => 'Pemasangan',
        'survey'     => 'Survey',
        'dismantle'  => 'Dismantle',
        'relokasi'   => 'Relokasi',
        'project'    => 'Project',
    ];

    // ═══════════════════════════════════════════════════════════════════════
    //  API publik
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Antrekan event. Tidak pernah melempar exception.
     *
     * $ctx: subject (?Model), reseller_id (?int), zone_id (?int), ticket_type (?string),
     *       priority (?string), connection (?string, default koneksi subject / default DB),
     *       vars (array), url (?string), url_reseller (?string), dedupe_key (?string),
     *       fallback_event (?string), age_hours (?float, untuk ticket.overdue).
     * Untuk subject Ticket/DismantleTicket/RelocationTicket/ProjectTicket, filter & variabel
     * dihitung ulang dari data terbaru saat dikirim (ctx vars = tambahan/override).
     */
    public static function notify(string $event, array $ctx = []): void
    {
        if (self::$disabled) return;
        try {
            if (!isset(self::eventCatalog()[$event])) return;
            if (!isset($ctx['connection'])) {
                $ctx['connection'] = ($ctx['subject'] ?? null) instanceof Model
                    ? ($ctx['subject']->getConnectionName() ?: DB::getDefaultConnection())
                    : DB::getDefaultConnection();
            }
            $item = ['event' => $event, 'ctx' => $ctx];

            if (app()->runningInConsole()) {
                self::process([$item]);
                return;
            }

            self::$queue[] = $item;
            if (!self::$hooked) {
                self::$hooked = true;
                app()->terminating(function () {
                    $items = self::$queue;
                    self::$queue = [];
                    self::$hooked = false;
                    if ($items) {
                        @set_time_limit(120);
                        self::process($items);
                    }
                });
            }
        } catch (\Throwable $e) {
            Log::warning('GroupNotifier::notify gagal: ' . $e->getMessage());
        }
    }

    /** Matikan sementara (mis. import massal): GroupNotifier::withoutNotifications(fn () => …). */
    public static function withoutNotifications(callable $fn): mixed
    {
        $prev = self::$disabled;
        self::$disabled = true;
        try {
            return $fn();
        } finally {
            self::$disabled = $prev;
        }
    }

    /** Kirim pesan tes ke saluran (langsung, sinkron). @return array{ok:bool, error:?string} */
    public static function sendTest(GroupChannel $c): array
    {
        $isp  = (string) setting('company_name', config('app.name'));
        $text = "✅ *Tes Notifikasi Grup*\n\nSaluran: {saluran}\nAplikasi: {nama_isp}\nWaktu: {waktu}\n\nPesan ini menandakan notifikasi tiket & pemberitahuan sudah terhubung ke grup ini.";
        $msg  = self::renderText($c, $text, ['saluran' => $c->name, 'nama_isp' => $isp, 'waktu' => now()->isoFormat('D MMM YYYY, HH:mm')]);
        return self::deliver($c, 'test', $msg, [], null, null);
    }

    /** Render pesan saluran untuk event (template custom atau default). */
    public static function render(GroupChannel $c, string $event, array $vars): string
    {
        $tpl = trim((string) (((array) ($c->templates ?? []))[$event] ?? ''));
        if ($tpl === '') $tpl = self::defaultTemplates()[$event] ?? ("🔔 *" . (self::eventCatalog()[$event]['label'] ?? $event) . "*");
        return self::renderText($c, $tpl, $vars);
    }

    /** Template default (format WhatsApp: *tebal*; untuk Telegram dikonversi ke <b>). */
    public static function defaultTemplates(): array
    {
        return [
            'ticket.created' =>
                "🆕 *Tiket Baru — {jenis}*\n\n" .
                "No: *{nomor_tiket}*\nJudul: {judul}\nPrioritas: {prioritas}\n" .
                "Pelanggan: {pelanggan} ({no_hp})\nAlamat: {alamat}\nZona: {zona} | ODP: {odp}\n" .
                "Teknisi: {teknisi}\nMitra: {mitra}\nPelapor: {pelapor}\nDibuat: {dibuat}",
            'ticket.assigned' =>
                "👷 *Teknisi Ditugaskan*\n\n" .
                "No: *{nomor_tiket}* ({jenis})\nJudul: {judul}\nPelanggan: {pelanggan}\nAlamat: {alamat}\n" .
                "Teknisi baru: *{teknisi_baru}*\nSemua teknisi: {teknisi}",
            'ticket.progress' =>
                "📝 *Progres Tiket {nomor_tiket}*\n\n" .
                "{judul} — {pelanggan}\nStatus: {status}\nOleh: {oleh}\n\n{catatan}",
            'ticket.status' =>
                "🔄 *Status Tiket Berubah*\n\n" .
                "No: *{nomor_tiket}* ({jenis})\nJudul: {judul}\nPelanggan: {pelanggan}\n" .
                "Status: {status_lama} ➜ *{status}*\nTeknisi: {teknisi}\nCatatan: {catatan}",
            'ticket.resolved' =>
                "✅ *Tiket Selesai*\n\n" .
                "No: *{nomor_tiket}* ({jenis})\nJudul: {judul}\nPelanggan: {pelanggan}\n" .
                "Teknisi: {teknisi}\nDurasi: {durasi}\nCatatan: {catatan}",
            'ticket.closed' =>
                "🔒 *Tiket Ditutup*\n\n" .
                "No: *{nomor_tiket}* ({jenis})\nJudul: {judul}\nPelanggan: {pelanggan}\nTeknisi: {teknisi}\nCatatan: {catatan}",
            'ticket.overdue' =>
                "⏰ *Tiket Melewati SLA*\n\n" .
                "No: *{nomor_tiket}* ({jenis})\nJudul: {judul}\nPrioritas: {prioritas}\nStatus: {status}\n" .
                "Pelanggan: {pelanggan}\nZona: {zona}\nTeknisi: {teknisi}\nUmur tiket: *{umur}* (dibuat {dibuat})",
            'announcement.published' =>
                "📢 *Pengumuman: {judul}*

{isi}

Untuk: {target} | Tipe: {tipe}",
            'install_request.created' =>
                "📥 *Permintaan Pasang Baru*

" .
                "Nama: *{nama}*
No HP: {no_hp}
Alamat: {alamat}
Paket: {paket}
" .
                "Sumber: {sumber}
Sales: {sales}
Mitra: {mitra}
Catatan: {catatan}",
            'network.alert' =>
                "🚨 *Peringatan Jaringan — {jenis}*

" .
                "Perangkat: *{perangkat}*
Jumlah terdampak: *{jumlah}*
Zona: {zona}
Mitra: {mitra}
" .
                "Pelanggan: {pelanggan}
Waktu: {waktu}",
            'payment.daily_summary' =>
                "💰 *Ringkasan Pembayaran {tanggal}*

" .
                "Jumlah transaksi: *{jumlah_transaksi}*
Total hari ini: *{total}*
Total bulan ini: {total_bulan}

" .
                "{rincian_metode}",
            'customer.isolir_summary' =>
                "⛔ *Ringkasan Isolir {tanggal}*

" .
                "Total terisolir: *{total_isolir}*
Isolir baru: {isolir_baru}
Dibuka kembali: {dibuka}
Pelanggan aktif: {aktif}

{rincian}",
            'subscription.request' =>
                "🔁 *Pengajuan {jenis}*\n\nPelanggan: *{pelanggan}* ({id_pelanggan})\nDetail: {detail}\nMitra: {mitra}\nWaktu: {waktu}\n\n{link}",
            'voucher.mitra_purchase' =>
                "🎫 *Pembelian Voucher Mitra*\n\nMitra: *{mitra}*\nNo: {nomor}\nProfil: {profil}\nJumlah: {jumlah} voucher\nTotal: *{total}*\n{link}",
            'incident.created' =>
                "🚨 *Insiden Gangguan — {tingkat}*\n\nKode: *{kode}*\nJudul: {judul}\nStatus: {status}\nArea: {area}\nPelanggan terdampak: *{jumlah}*\nMulai: {mulai}\nEstimasi selesai: {estimasi}\n\n{pesan}",
            'incident.updated' =>
                "🔄 *Update Insiden {kode}*\n\n{judul}\nStatus: *{status}*\nArea: {area} ({jumlah} pelanggan)\nEstimasi selesai: {estimasi}\n\n{pesan}",
            'incident.resolved' =>
                "✅ *Insiden Selesai — {kode}*\n\n{judul}\nArea: {area}\nPelanggan terdampak: {jumlah}\nDurasi: {durasi}\n\n{pesan}",
            'survey.low_rating' =>
                "⚠️ *Rating Survei Rendah*\n\nPelanggan: *{pelanggan}* ({id_pelanggan})\nTiket: {nomor_tiket} ({jenis})\nRating: *{rating}*\nAspek: {aspek}\nTeknisi: {teknisi}\nMitra: {mitra}\nKomentar: {komentar}\n\n{link}",
            'setoran.submitted' =>
                "🏦 *Setoran Mitra Masuk*

" .
                "Mitra: *{mitra}*
Periode: {periode}
Jumlah: *{jumlah}*
Metode: {metode}
Catatan: {catatan}",
        ];
    }

    /**
     * Katalog event untuk UI.
     * label, group ('Tiket'|'Pemberitahuan'), vars, reseller (boleh dipakai saluran mitra),
     * scoped (filter reseller_scope saluran ISP berlaku).
     */
    public static function eventCatalog(): array
    {
        $ticketVars = ['nomor_tiket', 'jenis', 'judul', 'deskripsi', 'prioritas', 'status', 'status_lama', 'pelanggan', 'id_pelanggan', 'no_hp', 'alamat', 'zona', 'odp', 'teknisi', 'pelapor', 'dibuat', 'mitra', 'catatan', 'link', 'nama_isp'];
        $common     = ['nama_isp', 'waktu', 'link'];
        return [
            'ticket.created'   => ['label' => 'Tiket baru dibuat',            'group' => 'Tiket', 'reseller' => true, 'scoped' => true, 'vars' => $ticketVars],
            'ticket.assigned'  => ['label' => 'Teknisi ditugaskan',           'group' => 'Tiket', 'reseller' => true, 'scoped' => true, 'vars' => array_merge($ticketVars, ['teknisi_baru'])],
            'ticket.progress'  => ['label' => 'Progres / catatan tiket',      'group' => 'Tiket', 'reseller' => true, 'scoped' => true, 'vars' => array_merge($ticketVars, ['oleh'])],
            'ticket.status'    => ['label' => 'Status tiket berubah',         'group' => 'Tiket', 'reseller' => true, 'scoped' => true, 'vars' => $ticketVars],
            'ticket.resolved'  => ['label' => 'Tiket selesai',                'group' => 'Tiket', 'reseller' => true, 'scoped' => true, 'vars' => array_merge($ticketVars, ['durasi'])],
            'ticket.closed'    => ['label' => 'Tiket ditutup',                'group' => 'Tiket', 'reseller' => true, 'scoped' => true, 'vars' => $ticketVars],
            'ticket.overdue'   => ['label' => 'Tiket melewati SLA (overdue)', 'group' => 'Tiket', 'reseller' => true, 'scoped' => true, 'vars' => array_merge($ticketVars, ['umur'])],
            'announcement.published'  => ['label' => 'Pengumuman diterbitkan',         'group' => 'Pemberitahuan', 'reseller' => false, 'scoped' => false, 'vars' => array_merge(['judul', 'isi', 'target', 'tipe'], $common)],
            'install_request.created' => ['label' => 'Permintaan pasang baru masuk',   'group' => 'Pemberitahuan', 'reseller' => true,  'scoped' => true,  'vars' => array_merge(['nama', 'no_hp', 'alamat', 'paket', 'sumber', 'sales', 'mitra', 'catatan'], $common)],
            'network.alert'           => ['label' => 'Peringatan jaringan (offline)',  'group' => 'Pemberitahuan', 'reseller' => false, 'scoped' => false, 'vars' => array_merge(['jenis', 'perangkat', 'jumlah', 'zona', 'pelanggan', 'mitra'], $common)],
            'payment.daily_summary'   => ['label' => 'Ringkasan pembayaran harian',    'group' => 'Pemberitahuan', 'reseller' => false, 'scoped' => false, 'vars' => array_merge(['tanggal', 'jumlah_transaksi', 'total', 'total_bulan', 'rincian_metode', 'rincian'], $common)],
            'customer.isolir_summary' => ['label' => 'Ringkasan isolir harian',        'group' => 'Pemberitahuan', 'reseller' => false, 'scoped' => false, 'vars' => array_merge(['tanggal', 'total_isolir', 'isolir_baru', 'dibuka', 'aktif', 'rincian'], $common)],
            'setoran.submitted'       => ['label' => 'Setoran mitra masuk',            'group' => 'Pemberitahuan', 'reseller' => true,  'scoped' => false, 'vars' => array_merge(['mitra', 'periode', 'jumlah', 'metode', 'catatan'], $common)],
            'survey.low_rating'       => ['label' => 'Survei: rating rendah (CSAT < ambang)', 'group' => 'Pemberitahuan', 'reseller' => true, 'scoped' => true, 'vars' => array_merge(['pelanggan', 'id_pelanggan', 'no_hp', 'nomor_tiket', 'jenis', 'rating', 'aspek', 'komentar', 'teknisi', 'mitra'], $common)],
            'subscription.request'    => ['label' => 'Pengajuan ubah paket / cuti pelanggan', 'group' => 'Pemberitahuan', 'reseller' => true, 'scoped' => true, 'vars' => array_merge(['jenis', 'pelanggan', 'id_pelanggan', 'detail', 'mitra'], $common)],
            'voucher.mitra_purchase'  => ['label' => 'Mitra beli voucher hotspot',     'group' => 'Pemberitahuan', 'reseller' => false, 'scoped' => false, 'vars' => array_merge(['mitra', 'nomor', 'profil', 'jumlah', 'total'], $common)],
            'incident.created'  => ['label' => 'Insiden gangguan massal dibuat', 'group' => 'Pemberitahuan', 'reseller' => false, 'scoped' => false, 'vars' => array_merge(['kode', 'judul', 'tingkat', 'status', 'area', 'jumlah', 'estimasi', 'mulai', 'durasi', 'pesan'], $common)],
            'incident.updated'  => ['label' => 'Update insiden gangguan',        'group' => 'Pemberitahuan', 'reseller' => false, 'scoped' => false, 'vars' => array_merge(['kode', 'judul', 'tingkat', 'status', 'area', 'jumlah', 'estimasi', 'mulai', 'durasi', 'pesan'], $common)],
            'incident.resolved' => ['label' => 'Insiden gangguan selesai',       'group' => 'Pemberitahuan', 'reseller' => false, 'scoped' => false, 'vars' => array_merge(['kode', 'judul', 'tingkat', 'status', 'area', 'jumlah', 'estimasi', 'mulai', 'durasi', 'pesan'], $common)],
        ];
    }

    /** Variabel template untuk Ticket (tabel tickets). */
    public static function ticketVars(Ticket $t, array $extra = []): array
    {
        $t->loadMissing(['customer.zone', 'customer.odp', 'prospect', 'reseller', 'createdBy', 'complaintType']);
        $c = $t->customer;
        $p = $t->prospect;

        $teknisi = '';
        try { $teknisi = $t->technicians()->pluck('name')->filter()->implode(', '); } catch (\Throwable) {}

        $prospectZone = null;
        try { $prospectZone = $p?->zone?->name; } catch (\Throwable) {}

        $type = self::normalizeTicketType((string) $t->type);
        $vars = [
            'nomor_tiket'  => $t->ticket_number,
            'jenis'        => self::TICKET_TYPES[$type] ?? ucfirst((string) $t->type),
            'judul'        => $t->title ?: ($t->complaintType?->name ?? '-'),
            'jenis_gangguan' => $t->complaintType?->name ?? '-',
            'deskripsi'    => $t->description ?: '-',
            'prioritas'    => self::PRIORITY_LABELS[$t->priority] ?? ($t->priority ?: '-'),
            'status'       => self::STATUS_LABELS[$t->status] ?? ($t->status ?: '-'),
            'status_lama'  => '-',
            'pelanggan'    => $c?->name ?? $p?->name ?? '-',
            'id_pelanggan' => $c?->customer_id ?? '-',
            'no_hp'        => $c?->whatsapp ?? $c?->phone ?? $p?->whatsapp ?? $p?->phone ?? '-',
            'alamat'       => $c?->installation_address ?: ($c?->address ?: ($p?->installation_address ?? $p?->address ?? '-')),
            'zona'         => $c?->zone?->name ?? $prospectZone ?? '-',
            'odp'          => $c?->odp?->name ?? '-',
            'teknisi'      => $teknisi !== '' ? $teknisi : '-',
            'pelapor'      => $t->createdBy?->name ?? '-',
            'dibuat'       => $t->created_at ? $t->created_at->isoFormat('D MMM YYYY, HH:mm') : '-',
            'mitra'        => $t->reseller?->name ?? '-',
            'catatan'      => $t->technician_notes ?: '-',
            'durasi'       => self::humanAge($t->created_at, $t->resolved_at ?? now()),
            'umur'         => self::humanAge($t->created_at, now()),
            'link'         => self::ticketUrl($t, false) ?? '',
        ];
        return array_merge($vars, array_filter($extra, fn ($v) => $v !== null));
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  Hook dari model (dipanggil oleh booted() model tiket)
    // ═══════════════════════════════════════════════════════════════════════

    /** Model tiket dibuat. */
    public static function ticketCreated(Model $m): void
    {
        self::notify('ticket.created', ['subject' => $m]);
    }

    /** Status model tiket berubah dari $from → $m->status. */
    public static function ticketStatusChanged(Model $m, ?string $from): void
    {
        $to = (string) $m->status;
        if ($from === $to) return;
        $event = self::statusEvent($to);
        self::notify($event, [
            'subject'        => $m,
            'fallback_event' => $event === 'ticket.status' ? null : 'ticket.status',
            'status_from'    => $from,
            'status_to'      => $to,
        ]);
    }

    /** Teknisi baru ditambahkan ke tiket. */
    public static function ticketAssigned(Model $m, array $newUserIds): void
    {
        $newUserIds = array_values(array_unique(array_filter(array_map('intval', $newUserIds))));
        if (!$newUserIds || $m->wasRecentlyCreated) return; // tiket baru → sudah tercakup ticket.created
        self::notify('ticket.assigned', ['subject' => $m, 'new_technician_ids' => $newUserIds]);
    }

    /** Catatan progres ditambahkan. */
    public static function ticketProgress(Model $ticket, string $message, ?string $actorName = null): void
    {
        $message = trim($message);
        if ($message === '') return;
        self::notify('ticket.progress', ['subject' => $ticket, 'note' => $message, 'actor' => $actorName]);
    }

    public static function statusEvent(string $to): string
    {
        return match ($to) {
            'resolved', 'done' => 'ticket.resolved',
            'closed'           => 'ticket.closed',
            default            => 'ticket.status',
        };
    }

    public static function normalizeTicketType(?string $type): ?string
    {
        return match ($type) {
            'survei' => 'survey',
            default  => $type ?: null,
        };
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  Pemrosesan
    // ═══════════════════════════════════════════════════════════════════════

    private static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = Schema::connection('mysql')->hasTable('group_notification_channels')
                    && Schema::connection('mysql')->hasTable('group_notification_logs');
            } catch (\Throwable) {
                self::$ready = false;
            }
        }
        return self::$ready;
    }

    /** @param array<int, array{event:string, ctx:array}> $items */
    private static function process(array $items): void
    {
        try {
            if (!self::ready()) return;
            $channels = GroupChannel::active()->get();
            if ($channels->isEmpty()) return;

            foreach (self::coalesce($items) as $item) {
                try {
                    self::dispatchItem($item['event'], $item['ctx'], $channels);
                } catch (\Throwable $e) {
                    Log::warning("GroupNotifier [{$item['event']}] gagal: " . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            Log::warning('GroupNotifier::process gagal: ' . $e->getMessage());
        }
    }

    /** Gabungkan event satu request per subjek (lihat docblock kelas). */
    private static function coalesce(array $items): array
    {
        $out = [];
        $bySubject = [];
        foreach ($items as $i => $item) {
            $s = $item['ctx']['subject'] ?? null;
            if ($s instanceof Model && str_starts_with($item['event'], 'ticket.') && $item['event'] !== 'ticket.overdue') {
                $key = get_class($s) . ':' . ($s->getConnectionName() ?: DB::getDefaultConnection()) . ':' . $s->getKey();
                $bySubject[$key][] = $item;
            } else {
                $out[] = $item;
            }
        }

        foreach ($bySubject as $group) {
            $events   = array_column($group, 'event');
            $notes    = [];
            $actors   = [];
            $newTechs = [];
            foreach ($group as $g) {
                if ($g['event'] === 'ticket.progress') {
                    $notes[] = $g['ctx']['note'] ?? '';
                    if (!empty($g['ctx']['actor'])) $actors[] = $g['ctx']['actor'];
                }
                if ($g['event'] === 'ticket.assigned') {
                    $newTechs = array_merge($newTechs, (array) ($g['ctx']['new_technician_ids'] ?? []));
                }
            }
            $notes = array_values(array_unique(array_filter($notes)));
            $last  = end($group);

            if (in_array('ticket.created', $events, true)) {
                $first = $group[array_search('ticket.created', $events, true)];
                $out[] = $first;
                continue;
            }

            $statusItems = array_values(array_filter($group, fn ($g) => in_array($g['event'], ['ticket.status', 'ticket.resolved', 'ticket.closed'], true)));
            if ($statusItems) {
                $from = $statusItems[0]['ctx']['status_from'] ?? null;
                $to   = end($statusItems)['ctx']['status_to'] ?? null;
                if ($from !== null && $from === $to) continue; // bolak-balik → tidak ada perubahan bersih
                $event = self::statusEvent((string) $to);
                $ctx   = end($statusItems)['ctx'];
                $ctx['status_from']    = $from;
                $ctx['status_to']      = $to;
                $ctx['fallback_event'] = $event === 'ticket.status' ? null : 'ticket.status';
                if ($notes) $ctx['note'] = implode("\n", $notes);
                $out[] = ['event' => $event, 'ctx' => $ctx];
                continue;
            }

            if (in_array('ticket.progress', $events, true)) {
                $ctx = $last['ctx'];
                foreach (array_reverse($group) as $g) {
                    if ($g['event'] === 'ticket.progress') { $ctx = $g['ctx']; break; }
                }
                $ctx['note']  = implode("\n", $notes);
                $ctx['actor'] = $actors ? implode(', ', array_unique($actors)) : ($ctx['actor'] ?? null);
                if ($newTechs) $ctx['new_technician_ids'] = array_values(array_unique($newTechs));
                // assigned + progress di request sama → satu pesan "assigned" berisi catatan.
                // Saluran yang hanya berlangganan progress tetap dapat pesannya (fallback).
                if ($newTechs) $ctx['fallback_event'] = 'ticket.progress';
                $out[] = ['event' => $newTechs ? 'ticket.assigned' : 'ticket.progress', 'ctx' => $ctx];
                continue;
            }

            if ($newTechs) {
                $ctx = $last['ctx'];
                $ctx['new_technician_ids'] = array_values(array_unique($newTechs));
                $out[] = ['event' => 'ticket.assigned', 'ctx' => $ctx];
                continue;
            }

            foreach ($group as $g) $out[] = $g; // event tiket lain (tidak terduga)
        }
        return $out;
    }

    /** Hitung konteks + variabel terbaru, lalu kirim ke setiap saluran yang cocok. */
    private static function dispatchItem(string $event, array $ctx, $channels): void
    {
        $subject = $ctx['subject'] ?? null;
        $fresh   = null;

        if ($subject instanceof Model) {
            $fresh = $subject->exists ? $subject->fresh() : null;
            if (!$fresh && $subject->exists) {
                return; // dihapus / transaksi di-rollback → jangan kirim
            }
            $fresh ??= $subject;
            $ctx = array_merge(self::subjectContext($fresh), array_filter($ctx, fn ($v, $k) => $v !== null && !in_array($k, ['subject'], true), ARRAY_FILTER_USE_BOTH));
        }

        $vars = (array) ($ctx['vars'] ?? []);
        if ($fresh) $vars = array_merge(self::subjectVars($fresh), $vars);

        if (!empty($ctx['status_from'])) $vars['status_lama'] = self::STATUS_LABELS[$ctx['status_from']] ?? $ctx['status_from'];
        if (!empty($ctx['note']))        $vars['catatan'] = $ctx['note'];
        if (!empty($ctx['actor']))       $vars['oleh'] = $ctx['actor'];
        $vars['oleh'] ??= '-';
        if (!empty($ctx['new_technician_ids'])) {
            try {
                $vars['teknisi_baru'] = \App\Models\User::whereIn('id', $ctx['new_technician_ids'])->pluck('name')->implode(', ') ?: '-';
            } catch (\Throwable) {
                $vars['teknisi_baru'] = '-';
            }
        }
        $vars['nama_isp'] ??= (string) setting('company_name', config('app.name'));
        $vars['waktu']    ??= now()->isoFormat('D MMM YYYY, HH:mm');
        if (!empty($ctx['url'])) $vars['link'] = (string) $ctx['url'];

        $fallback = $ctx['fallback_event'] ?? null;
        $subjectType = $fresh ? class_basename($fresh) : (isset($ctx['subject_type']) ? (string) $ctx['subject_type'] : null);
        $subjectId   = $fresh ? (int) $fresh->getKey() : (isset($ctx['subject_id']) ? (int) $ctx['subject_id'] : null);

        foreach ($channels as $c) {
            try {
                $useEvent = null;
                if ($c->matches($event, $ctx)) {
                    $useEvent = $event;
                } elseif ($fallback && $c->matches($fallback, $ctx)) {
                    $useEvent = $fallback;
                }
                if (!$useEvent) continue;

                if ($useEvent === 'ticket.overdue' && isset($ctx['age_hours'])) {
                    if ((float) $ctx['age_hours'] < (float) max(1, (int) $c->option('overdue_hours', 24))) continue;
                }

                $dedupe = !empty($ctx['dedupe_key']) ? mb_substr((string) $ctx['dedupe_key'], 0, 150) : null;
                if ($dedupe && GroupChannelLog::where('channel_id', $c->id)->where('dedupe_key', $dedupe)
                        ->where('status', 'sent')->where('created_at', '>=', now()->startOfDay())->exists()) {
                    continue;
                }

                $v = $vars;
                if ($c->isReseller()) {
                    $v['link'] = !empty($ctx['url_reseller']) ? (string) $ctx['url_reseller']
                        : ($fresh instanceof Ticket ? (self::ticketUrl($fresh, true) ?? '') : '');
                }
                if (!$c->option('include_link', true)) $v['link'] = '';

                $msg = self::render($c, $useEvent, $v);
                self::deliver($c, $useEvent, $msg, $v, $subjectType, $subjectId, $dedupe);
            } catch (\Throwable $e) {
                Log::warning("GroupNotifier kirim ke saluran #{$c->id} gagal: " . $e->getMessage());
            }
        }
    }

    /** Konteks filter dari subject (Ticket & model tiket lain). */
    private static function subjectContext(Model $m): array
    {
        $conn = $m->getConnectionName() ?: DB::getDefaultConnection();
        if ($m instanceof Ticket) {
            $zone = null;
            try { $zone = $m->customer?->zone_id ?? $m->prospect?->zone_id; } catch (\Throwable) {}
            return [
                'reseller_id' => $m->reseller_id ? (int) $m->reseller_id : null,
                'zone_id'     => $zone ? (int) $zone : null,
                'ticket_type' => self::normalizeTicketType((string) $m->type),
                'priority'    => $m->priority ?: null,
                'connection'  => $conn,
            ];
        }
        if ($m instanceof \App\Models\RelocationTicket) {
            $cust = null;
            try { $cust = $m->customer; } catch (\Throwable) {}
            return ['reseller_id' => $cust?->reseller_id ? (int) $cust->reseller_id : null, 'zone_id' => $cust?->zone_id ? (int) $cust->zone_id : null,
                    'ticket_type' => 'relokasi', 'connection' => $conn];
        }
        if ($m instanceof \App\Models\DismantleTicket) {
            $cust = null;
            try { $cust = $m->dismantle?->customer; } catch (\Throwable) {}
            return ['reseller_id' => $cust?->reseller_id ? (int) $cust->reseller_id : null, 'zone_id' => $cust?->zone_id ? (int) $cust->zone_id : null,
                    'ticket_type' => 'dismantle', 'connection' => $conn];
        }
        if ($m instanceof \App\Models\ProjectTicket) {
            return ['reseller_id' => null, 'ticket_type' => 'project', 'priority' => $m->priority ?: null, 'connection' => $conn];
        }
        return ['connection' => $conn];
    }

    /** Variabel template dari subject. */
    private static function subjectVars(Model $m): array
    {
        if ($m instanceof Ticket) return self::ticketVars($m);

        $techNames = function ($list) {
            try { return collect($list)->pluck('name')->filter()->implode(', ') ?: '-'; } catch (\Throwable) { return '-'; }
        };
        $base = [
            'status'      => self::STATUS_LABELS[$m->status] ?? ($m->status ?: '-'),
            'status_lama' => '-',
            'dibuat'      => $m->created_at ? $m->created_at->isoFormat('D MMM YYYY, HH:mm') : '-',
            'umur'        => self::humanAge($m->created_at, now()),
            'durasi'      => self::humanAge($m->created_at, $m->completed_at ?? now()),
            'catatan'     => $m->notes ?: '-',
            'prioritas'   => '-', 'odp' => '-', 'mitra' => '-', 'deskripsi' => '-', 'pelapor' => '-',
            'zona' => '-', 'no_hp' => '-', 'id_pelanggan' => '-', 'pelanggan' => '-', 'alamat' => '-',
        ];

        $custVars = function ($c) {
            if (!$c) return [];
            $zone = null; $res = null;
            try { $zone = $c->zone?->name; $res = $c->reseller?->name; } catch (\Throwable) {}
            return [
                'pelanggan' => $c->name ?? '-', 'id_pelanggan' => $c->customer_id ?? '-',
                'no_hp' => $c->whatsapp ?? $c->phone ?? '-', 'alamat' => $c->installation_address ?: ($c->address ?: '-'),
                'zona' => $zone ?? '-', 'mitra' => $res ?? '-',
            ];
        };

        if ($m instanceof \App\Models\RelocationTicket) {
            $c = null; try { $c = $m->customer; } catch (\Throwable) {}
            return array_merge($base, $custVars($c), [
                'nomor_tiket' => $m->ticket_number, 'jenis' => 'Relokasi',
                'judul' => 'Relokasi ke ' . ($m->new_address ?: '-'),
                'alamat' => $m->new_address ?: ($m->old_address ?: '-'),
                'teknisi' => $techNames($m->technicians_list),
                'pelapor' => (function () use ($m) { try { return $m->creator?->name ?? '-'; } catch (\Throwable) { return '-'; } })(),
                'link' => self::safeRoute('relocation-tickets.show', $m) ?? '',
            ]);
        }
        if ($m instanceof \App\Models\DismantleTicket) {
            $c = null; try { $c = $m->dismantle?->customer; } catch (\Throwable) {}
            return array_merge($base, $custVars($c), [
                'nomor_tiket' => $m->ticket_number, 'jenis' => 'Dismantle',
                'judul' => 'Dismantle ' . ($c?->name ?? ''),
                'teknisi' => $techNames($m->technicians_list),
                'link' => self::safeRoute('customer-dismantles.index') ?? '',
            ]);
        }
        if ($m instanceof \App\Models\ProjectTicket) {
            $tech = '-'; try { $tech = $techNames($m->technicians()->get(['users.id', 'users.name'])); } catch (\Throwable) {}
            return array_merge($base, [
                'nomor_tiket' => $m->project_number, 'jenis' => 'Project',
                'judul' => $m->name ?: '-', 'pelanggan' => $m->client_name ?: '-', 'alamat' => $m->location ?: '-',
                'prioritas' => self::PRIORITY_LABELS[$m->priority] ?? ($m->priority ?: '-'),
                'deskripsi' => $m->description ?: '-', 'teknisi' => $tech,
                'pelapor' => (function () use ($m) { try { return $m->createdBy?->name ?? '-'; } catch (\Throwable) { return '-'; } })(),
                'durasi' => self::humanAge($m->created_at, $m->completed_at ?? $m->closed_at ?? now()),
                'link' => self::safeRoute('project-tickets.show', $m) ?? '',
            ]);
        }
        return [];
    }

    /**
     * Kirim pesan jadi ke saluran + catat log + perbarui last_sent_at/last_error.
     * @return array{ok:bool, error:?string}
     */
    private static function deliver(GroupChannel $c, string $event, string $msg, array $vars, ?string $subjectType, ?int $subjectId, ?string $dedupe = null): array
    {
        $ok = false;
        $error = null;
        $status = 'failed';

        try {
            if ($c->isTelegram()) {
                $buttons = [];
                $link = (string) ($vars['link'] ?? '');
                if ($link !== '' && self::isPublicUrl($link) && !self::templateHasLink($c, $event)) {
                    $buttons[] = ['text' => '🔗 Buka di Aplikasi', 'url' => $link];
                }
                $res = app(TelegramService::class)->send(
                    (string) $c->configValue('bot_token', ''),
                    (string) $c->configValue('chat_id', ''),
                    $msg,
                    $c->configValue('thread_id') ? (int) $c->configValue('thread_id') : null,
                    $buttons,
                    (bool) $c->option('silent', false)
                );
                $ok = (bool) $res['ok'];
                $error = $res['error'] ?? null;
            } elseif ($c->isWhatsappGroup()) {
                [$ok, $error, $status] = self::sendWhatsappGroup($c, $msg);
            } else {
                $error = 'Jenis saluran tidak dikenal: ' . $c->type;
            }
        } catch (\Throwable $e) {
            $ok = false;
            $error = $e->getMessage();
        }

        if ($ok) $status = 'sent';
        elseif ($status !== 'skipped') $status = 'failed';
        $error = $error !== null ? mb_substr((string) $error, 0, 1000) : null;

        try {
            GroupChannelLog::create([
                'channel_id'   => $c->id,
                'event'        => mb_substr($event, 0, 50),
                'subject_type' => $subjectType,
                'subject_id'   => $subjectId,
                'dedupe_key'   => $dedupe,
                'status'       => $status,
                'message'      => mb_substr($msg, 0, 4000),
                'error'        => $ok ? null : $error,
                'created_at'   => now(),
            ]);
            $c->forceFill($ok ? ['last_sent_at' => now(), 'last_error' => null] : ['last_error' => $error])->saveQuietly();
        } catch (\Throwable $e) {
            Log::warning('GroupNotifier log gagal: ' . $e->getMessage());
        }

        return ['ok' => $ok, 'error' => $ok ? null : ($error ?: 'Gagal mengirim.')];
    }

    /** @return array{0:bool, 1:?string, 2:string} [ok, error, status] */
    private static function sendWhatsappGroup(GroupChannel $c, string $msg): array
    {
        $jid = trim((string) $c->configValue('group_jid', ''));
        if ($jid === '') return [false, 'ID grup WhatsApp belum diisi.', 'failed'];
        if (!method_exists(WhatsappService::class, 'sendToGroup')) {
            return [false, 'Versi aplikasi belum mendukung kirim ke grup WhatsApp.', 'skipped'];
        }

        $wa = app(WhatsappService::class);
        $gateway = null;
        $session = $c->configValue('session_id') ?: null;

        if ($c->isReseller()) {
            // Saluran mitra: selalu pakai gateway WA milik mitra (dibangun saat kirim).
            $reseller = null;
            try {
                $reseller = \App\Models\Reseller::on($c->company_conn ?: 'mysql')->find($c->reseller_id);
            } catch (\Throwable) {}
            if ($reseller && method_exists(WhatsappService::class, 'forReseller')) {
                $gateway = WhatsappService::forReseller($reseller);
            }
            $supports = $gateway && (!method_exists($wa, 'supportsGroups') || $wa->supportsGroups($gateway));
            if (!$supports) {
                return [false, 'Gateway WA mitra belum diatur / tidak mendukung grup', 'skipped'];
            }
            // Keamanan: mitra hanya boleh lewat Fonnte miliknya sendiri ATAU sesi Baileys
            // milik mitra sendiri (session id reseller-*) — jangan pernah memakai sesi
            // Baileys/PGTWA milik ISP.
            $prov = strtolower((string) $gateway->provider);
            if ($prov === 'local') {
                if (!class_exists(\App\Services\ResellerWaSession::class)) {
                    return [false, 'Versi aplikasi belum mendukung WhatsApp milik mitra (sesi lokal).', 'skipped'];
                }
                if (!\App\Services\ResellerWaSession::isConnected($reseller)) {
                    return [false, 'WhatsApp milik mitra belum terhubung — scan QR di menu Integrasi → WhatsApp Gateway.', 'skipped'];
                }
                // Session id dihitung dari model (sudah memperhitungkan koneksi company_conn).
                $session = \App\Services\ResellerWaSession::sessionId($reseller);
                $gateway->extra = array_merge((array) ($gateway->extra ?? []), ['session_id' => $session, 'reseller_id' => $reseller->id]);
            } elseif ($prov === 'fonnte') {
                $session = null;
            } else {
                return [false, 'Gateway WA mitra harus Fonnte atau WhatsApp (scan QR) milik mitra sendiri', 'skipped'];
            }
        } elseif ($gwId = $c->configValue('gateway_id')) {
            $gateway = \App\Models\WhatsappGateway::find((int) $gwId);
            if (!$gateway) return [false, 'Gateway WhatsApp saluran ini tidak ditemukan (mungkin sudah dihapus).', 'failed'];
            if (!$gateway->is_active) return [false, 'Gateway WhatsApp "' . $gateway->name . '" tidak aktif.', 'skipped'];
            if (method_exists($wa, 'supportsGroups') && !$wa->supportsGroups($gateway)) {
                return [false, 'Provider gateway "' . $gateway->provider . '" tidak mendukung kirim ke grup.', 'skipped'];
            }
        } elseif (strtolower((string) $c->configValue('provider', '')) === 'local') {
            // Gateway lokal (Baileys) tidak punya baris WhatsappGateway → gateway in-memory,
            // supaya WhatsappService tidak jatuh ke gateway default (Fonnte/PGTWA).
            $gateway = (new \App\Models\WhatsappGateway)->forceFill(['provider' => 'local', 'name' => 'Lokal', 'is_active' => true]);
        }

        $ok = (bool) $wa->sendToGroup($jid, $msg, $gateway, $session ? (string) $session : null);
        return [$ok, $ok ? null : 'Gateway WhatsApp menolak pesan.', $ok ? 'sent' : 'failed'];
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  Helper
    // ═══════════════════════════════════════════════════════════════════════

    private static function renderText(GroupChannel $c, string $tpl, array $vars): string
    {
        $tg   = $c->isTelegram();
        $link = (string) ($vars['link'] ?? '');

        // Link otomatis bila template tidak memakai {link}: WA → baris teks;
        // Telegram → tombol (URL publik) atau baris teks (URL lokal/IP).
        if ($link !== '' && !str_contains($tpl, '{link}') && (!$tg || !self::isPublicUrl($link))) {
            $tpl .= "\n\n🔗 {link}";
        }

        if ($tg) {
            $esc = app(TelegramService::class);
            $tpl = $esc->escape($tpl);
            $tpl = preg_replace('/\*([^*\n]+)\*/u', '<b>$1</b>', $tpl);
            $tpl = preg_replace('/(?<![\w{])_([^_\n{}]+)_(?![\w}])/u', '<i>$1</i>', $tpl);
            $tpl = preg_replace('/~([^~\n]+)~/u', '<s>$1</s>', $tpl);
        }

        $out = preg_replace_callback('/\{([a-z0-9_]+)\}/i', function ($m) use ($vars, $tg) {
            if (!array_key_exists($m[1], $vars)) return $m[0];
            $v = $vars[$m[1]];
            $v = is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
            if ($v === '') $v = '-';
            return $tg ? app(TelegramService::class)->escape($v) : $v;
        }, $tpl);

        return trim((string) $out);
    }

    private static function templateHasLink(GroupChannel $c, string $event): bool
    {
        $tpl = (string) (((array) ($c->templates ?? []))[$event] ?? '');
        if (trim($tpl) === '') $tpl = self::defaultTemplates()[$event] ?? '';
        return str_contains($tpl, '{link}');
    }

    private static function isPublicUrl(string $url): bool
    {
        if (!preg_match('#^https?://([^/:\s]+)#i', $url, $m)) return false;
        $host = strtolower($m[1]);
        if ($host === 'localhost' || !str_contains($host, '.')) return false;
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }
        return true;
    }

    /** URL detail tiket: admin (default) atau portal mitra. */
    public static function ticketUrl(Ticket $t, bool $reseller = false): ?string
    {
        if ($reseller) return self::safeRoute('reseller.tickets.show', $t);
        return match ((string) $t->type) {
            'pemasangan' => self::safeRoute('installation-tickets.show', $t),
            'survei'     => self::safeRoute('survey-tickets.show', $t),
            default      => self::safeRoute('tickets.detail', $t),
        };
    }

    private static function safeRoute(string $name, mixed $param = null): ?string
    {
        try {
            if (!\Illuminate\Support\Facades\Route::has($name)) return null;
            return $param === null ? route($name) : route($name, $param);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function humanAge($from, $to = null): string
    {
        if (!$from) return '-';
        try {
            $from = \Carbon\Carbon::parse($from);
            $to   = $to ? \Carbon\Carbon::parse($to) : now();
            $mins = max(0, (int) $from->diffInMinutes($to));
        } catch (\Throwable) {
            return '-';
        }
        $d = intdiv($mins, 1440);
        $h = intdiv($mins % 1440, 60);
        $m = $mins % 60;
        if ($d > 0) return "{$d} hari {$h} jam";
        if ($h > 0) return "{$h} jam {$m} menit";
        return "{$m} menit";
    }
}
