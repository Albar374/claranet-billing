<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mode reseller per mitra:
 *  - bagi_hasil (default, perilaku lama): ISP menagih pelanggan, mitra dapat komisi -> saldo -> pencairan.
 *  - setoran: mitra menagih & memegang uang pelanggan, lalu menyetor bagian ISP per bulan.
 *
 * Riwayat perpindahan mode disimpan di reseller_mode_histories supaya perhitungan
 * selalu memakai mode yang aktif pada saat invoice dibayar (paid_at).
 * Idempotent: aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cols = [
            'revenue_mode'            => fn (Blueprint $t) => $t->string('revenue_mode', 20)->default('bagi_hasil'),
            'setoran_basis'           => fn (Blueprint $t) => $t->string('setoran_basis', 20)->default('percent'),
            'setoran_percent'         => fn (Blueprint $t) => $t->decimal('setoran_percent', 5, 2)->nullable(),
            'setoran_flat_amount'     => fn (Blueprint $t) => $t->decimal('setoran_flat_amount', 15, 2)->nullable(),
            'setoran_due_day'         => fn (Blueprint $t) => $t->unsignedTinyInteger('setoran_due_day')->default(10),
            'revenue_mode_changed_at' => fn (Blueprint $t) => $t->timestamp('revenue_mode_changed_at')->nullable(),
        ];
        foreach ($cols as $name => $def) {
            if (!Schema::hasColumn('resellers', $name)) {
                Schema::table('resellers', function (Blueprint $t) use ($def) { $def($t); });
            }
        }

        if (!Schema::hasTable('reseller_mode_histories')) {
            Schema::create('reseller_mode_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reseller_id')->constrained('resellers')->cascadeOnDelete();
                $table->string('from_mode', 20);
                $table->string('to_mode', 20);
                $table->timestamp('effective_at');
                $table->unsignedBigInteger('changed_by')->nullable();
                $table->string('note')->nullable();
                $table->timestamps();

                $table->index(['reseller_id', 'effective_at']);
            });
        }

        if (!Schema::hasTable('reseller_deposits')) {
            Schema::create('reseller_deposits', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reseller_id')->constrained('resellers')->cascadeOnDelete();
                $table->char('period', 7); // format Y-m
                $table->decimal('amount', 15, 2);
                $table->string('method', 20)->default('transfer'); // transfer|cash|gateway
                $table->string('bank_name')->nullable();
                $table->string('reference')->nullable();
                $table->string('proof_path')->nullable(); // disk public, folder setoran/proof
                $table->text('notes')->nullable();
                $table->string('status', 20)->default('pending'); // pending|approved|rejected
                $table->unsignedBigInteger('submitted_by')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->string('reject_reason')->nullable();
                $table->timestamps();

                $table->index(['reseller_id', 'period', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_deposits');
        Schema::dropIfExists('reseller_mode_histories');
        foreach (['revenue_mode', 'setoran_basis', 'setoran_percent', 'setoran_flat_amount', 'setoran_due_day', 'revenue_mode_changed_at'] as $c) {
            if (Schema::hasColumn('resellers', $c)) {
                Schema::table('resellers', function (Blueprint $t) use ($c) { $t->dropColumn($c); });
            }
        }
    }
};
