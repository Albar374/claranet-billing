<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tiga sumber redaman untuk Laporan Pelanggan Baru:
 *  - tickets.technician_rx  : redaman yang DIINPUT teknisi/admin di tiket pemasangan.
 *  - customers.rx_initial   : redaman saat ONU pelanggan PERTAMA kali terbaca dari OLT
 *                             (diisi sekali, tak pernah ditimpa).
 *  - customers.rx_last      : redaman hasil sinkron penuh ONU HARIAN (default 03:00).
 * Kedua DB perusahaan (tickets & customers terpisah per DB).
 */
return new class extends Migration
{
    private array $conns = ['mysql', 'mysql_b'];

    public function up(): void
    {
        foreach ($this->conns as $c) {
            $s = Schema::connection($c);
            if ($s->hasTable('tickets') && !$s->hasColumn('tickets', 'technician_rx')) {
                $s->table('tickets', function (Blueprint $t) {
                    $t->decimal('technician_rx', 6, 2)->nullable()->after('photo_fo_power');
                    $t->timestamp('technician_rx_at')->nullable()->after('technician_rx');
                    $t->unsignedBigInteger('technician_rx_by')->nullable()->after('technician_rx_at');
                });
            }
            if ($s->hasTable('customers') && !$s->hasColumn('customers', 'rx_initial')) {
                $s->table('customers', function (Blueprint $t) {
                    $t->decimal('rx_initial', 6, 2)->nullable();
                    $t->timestamp('rx_initial_at')->nullable();
                    $t->decimal('rx_last', 6, 2)->nullable();
                    $t->timestamp('rx_last_at')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->conns as $c) {
            $s = Schema::connection($c);
            if ($s->hasColumn('tickets', 'technician_rx')) {
                $s->table('tickets', fn (Blueprint $t) => $t->dropColumn(['technician_rx', 'technician_rx_at', 'technician_rx_by']));
            }
            if ($s->hasColumn('customers', 'rx_initial')) {
                $s->table('customers', fn (Blueprint $t) => $t->dropColumn(['rx_initial', 'rx_initial_at', 'rx_last', 'rx_last_at']));
            }
        }
    }
};
