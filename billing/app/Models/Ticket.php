<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    protected $fillable = [
        'ticket_number', 'type', 'prospect_id', 'customer_id', 'reseller_id', 'complaint_type_id', 'repair_type_id', 'title', 'description',
        'priority', 'status', 'created_by', 'technician_notes', 'resolved_at', 'resolved_by', 'activated_at', 'closed_at',
        'photo_modem', 'photo_odp', 'photo_fo_power', 'photo_speedtest',
        // Redaman (dBm) yang diinput teknisi/admin saat pemasangan.
        'technician_rx', 'technician_rx_at', 'technician_rx_by',
        'photo_progress_1', 'photo_progress_2',
        'old_device_trx_id',
        'odp_id',
        // Hasil survei lapangan (tiket type='survei')
        'survey_photo_odp', 'survey_photo_jalur', 'survey_photo_rumah', 'survey_photo_output_odp',
        'survey_notes', 'surveyed_at',
    ];

    protected $casts = ['resolved_at' => 'datetime', 'activated_at' => 'datetime', 'closed_at' => 'datetime', 'surveyed_at' => 'datetime',
                        'technician_rx' => 'float', 'technician_rx_at' => 'datetime'];

    /** Aturan validasi input redaman (dBm). Redaman ONU wajar ±-8 s/d -35; 0 / positif = salah ketik. */
    public const TECHNICIAN_RX_RULE = 'required|numeric|between:-50,-1';

    /**
     * Redaman selalu negatif: input "19,5" / "19.5" / "-19.5" → "-19.5". Form sudah
     * menambahkan "-" otomatis; ini pengaman bila JS tidak jalan. Kosong tetap kosong.
     */
    /** Notifikasi Grup (Telegram/WA): tiket baru & perubahan status — lihat App\Services\GroupNotifier. */
    protected static function booted(): void
    {
        static::created(function (self $m) {
            \App\Services\GroupNotifier::ticketCreated($m);
        });
        static::updated(function (self $m) {
            if ($m->wasChanged('status')) {
                \App\Services\GroupNotifier::ticketStatusChanged($m, $m->getOriginal('status'));
            }
        });
    }

    public static function normalizeRx(mixed $value): mixed
    {
        if (!is_string($value) && !is_numeric($value)) return $value;
        $v = str_replace([',', ' ', '−'], ['.', '', '-'], trim((string) $value));
        if ($v === '' || !is_numeric($v)) return $v;
        return (string) -abs((float) $v);
    }

    public static function generateNumber(): string
    {
        $prefix = 'TKT-' . now()->format('Ymd') . '-';

        // Ambil sequence terakhir dari KEDUA DB (Perusahaan A + B), pakai yang tertinggi
        // supaya nomor tiket unik lintas perusahaan.
        $maxSeq = 0;
        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
            try {
                $last = static::on($conn)
                    ->where('ticket_number', 'like', $prefix . '%')
                    ->orderByDesc('ticket_number')
                    ->value('ticket_number');
                if ($last) {
                    $maxSeq = max($maxSeq, (int) substr($last, -4));
                }
            } catch (\Throwable) {
                // koneksi tidak tersedia → skip
            }
        }

        // Tambah random offset 0..3 dari maxSeq+1 → mengurangi race kalau 2 request
        // generate bersamaan (probabilitas collision turun signifikan).
        $next = $maxSeq + 1 + random_int(0, 3);
        return $prefix . str_pad($next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Generate ticket_number dengan retry — kalau insert gagal karena duplicate
     * (race condition antara 2 request), generate ulang sampai 5x.
     */
    public static function createWithUniqueNumber(array $data): self
    {
        $attempts = 0;
        while (true) {
            $data['ticket_number'] = static::generateNumber();
            try {
                return static::create($data);
            } catch (\Illuminate\Database\QueryException $e) {
                if (++$attempts >= 5 || !str_contains($e->getMessage(), 'Duplicate entry')) {
                    throw $e;
                }
                // backoff sebentar lalu coba lagi
                usleep(random_int(10_000, 50_000));
            }
        }
    }

    public function customer()       { return $this->belongsTo(Customer::class); }
    public function reseller()       { return $this->belongsTo(Reseller::class); }
    public function odp()            { return $this->belongsTo(Odp::class); }
    public function prospect()       { return $this->belongsTo(\App\Models\ProspectCustomer::class); }
    public function complaintType()  { return $this->belongsTo(ComplaintType::class); }
    public function repairType()     { return $this->belongsTo(RepairType::class); }
    public function repairTypes()
    {
        $rel = $this->belongsToMany(RepairType::class, 'ticket_repair_types')->withTimestamps();

        // RepairType di-pin ke koneksi 'mysql', tapi pivot ticket_repair_types ada
        // di koneksi yang sama dengan Ticket (mysql atau mysql_b). Paksa builder
        // pivot pakai koneksi parent supaya sync dari portal teknisi ?c=b
        // menulis pivot ke DB B, bukan DB A (FK ticket_id gagal di DB A).
        // CATATAN: saat eager load (with()), relasi dibangun dari instance baru
        // yang getConnectionName()-nya null → fallback ke koneksi default runtime
        // (mysql_b untuk Perusahaan B) supaya pivot tidak salah baca ke DB A.
        $conn = $this->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection();
        $rel->getQuery()->getQuery()->connection = \Illuminate\Support\Facades\DB::connection($conn);

        return $rel;
    }
    public function createdBy()      { return $this->belongsTo(User::class, 'created_by'); }
    public function resolvedBy()     { return $this->belongsTo(User::class, 'resolved_by'); }
    public function technicians()
    {
        $rel = $this->belongsToMany(User::class, 'ticket_technicians');

        // User model di-pin ke koneksi 'mysql', tapi pivot ticket_technicians ada
        // di koneksi yang sama dengan Ticket (mysql atau mysql_b). Paksa builder
        // pivot/eager-loader pakai koneksi parent supaya assign teknisi dari
        // portal Admin B menulis pivot ke DB B, bukan DB A.
        // CATATAN: saat eager load (with('technicians')), relasi dibangun dari
        // instance baru yang getConnectionName()-nya null → tanpa fallback, query
        // pivot jatuh ke koneksi User ('mysql'/DB A) dan menampilkan teknisi salah
        // (mis. selalu Teknisi 1 & 2 milik tiket id sama di DB A). Fallback ke
        // koneksi default runtime memperbaiki ini.
        $conn = $this->getConnectionName() ?: \Illuminate\Support\Facades\DB::getDefaultConnection();
        $rel->getQuery()->getQuery()->connection = \Illuminate\Support\Facades\DB::connection($conn);

        return $rel;
    }

    /**
     * Helper untuk sync teknisi tanpa bergantung pada belongsToMany.
     * Tulis langsung ke pivot dengan koneksi parent (Ticket).
     */
    public function syncTechnicians(array $technicianIds): void
    {
        $conn = $this->getConnectionName() ?: config('database.default');
        $ids  = collect($technicianIds)->map(fn ($v) => (int) $v)->filter()->unique()->values();

        $before = \Illuminate\Support\Facades\DB::connection($conn)
            ->table('ticket_technicians')
            ->where('ticket_id', $this->id)
            ->pluck('user_id')->map(fn ($v) => (int) $v)->all();

        \Illuminate\Support\Facades\DB::connection($conn)
            ->table('ticket_technicians')
            ->where('ticket_id', $this->id)
            ->delete();

        if ($ids->isEmpty()) return;

        \Illuminate\Support\Facades\DB::connection($conn)
            ->table('ticket_technicians')
            ->insert($ids->map(fn ($id) => [
                'ticket_id' => $this->id,
                'user_id'   => $id,
            ])->all());

        // Notifikasi Grup: hanya teknisi yang BARU ditambahkan (tiket baru → tercakup ticket.created).
        $added = $ids->diff($before)->values()->all();
        if ($added) {
            \App\Services\GroupNotifier::ticketAssigned($this, $added);
        }
    }
    public function progresses()     { return $this->hasMany(TicketProgress::class)->orderBy('created_at'); }

    public function getPriorityColorAttribute(): string
    {
        return match($this->priority) {
            'low'      => 'bg-gray-100 text-gray-600',
            'medium'   => 'bg-blue-100 text-blue-700',
            'high'     => 'bg-orange-100 text-orange-700',
            'critical' => 'bg-red-100 text-red-700',
            default    => 'bg-gray-100 text-gray-600',
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'open'        => 'bg-yellow-100 text-yellow-700',
            'in_progress' => 'bg-blue-100 text-blue-700',
            'resolved'    => 'bg-green-100 text-green-700',
            'closed'      => 'bg-gray-100 text-gray-500',
            default       => 'bg-gray-100 text-gray-500',
        };
    }
}
