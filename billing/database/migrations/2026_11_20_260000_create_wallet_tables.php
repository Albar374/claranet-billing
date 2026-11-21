<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur SALDO / Deposit Pelanggan (prepaid wallet).
 *  - customer_wallets      : 1 baris per pelanggan (saldo + toggle auto-bayar)
 *  - wallet_transactions   : mutasi saldo (amount bertanda: + masuk, - keluar)
 *  - wallet_topups         : top up via payment gateway (DOKU Checkout), status pending/paid/expired
 *  - payments.method       : tambah nilai enum 'saldo' (pembayaran invoice dari saldo)
 * Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('customer_wallets')) {
            Schema::create('customer_wallets', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->unique();
                $t->decimal('balance', 15, 2)->default(0);
                $t->boolean('auto_pay')->default(false);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('wallet_transactions')) {
            Schema::create('wallet_transactions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->index();
                // topup | payment | refund | adjustment | compensation | credit | withdraw
                $t->string('type', 30)->index();
                $t->decimal('amount', 15, 2);           // bertanda: + masuk, - keluar
                $t->decimal('balance_after', 15, 2)->default(0);
                $t->unsignedBigInteger('invoice_id')->nullable()->index();
                $t->string('reference', 120)->nullable()->index();
                $t->string('note', 500)->nullable();
                $t->string('proof_path')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['customer_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('wallet_topups')) {
            Schema::create('wallet_topups', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('customer_id')->index();
                $t->string('order_id', 64)->unique();
                $t->decimal('amount', 15, 2);
                $t->string('gateway', 30)->default('doku');
                $t->string('status', 20)->default('pending')->index(); // pending|paid|expired|failed
                $t->text('payment_url')->nullable();
                $t->string('gateway_transaction_id', 120)->nullable()->index();
                $t->string('channel', 120)->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('paid_at')->nullable();
                $t->unsignedBigInteger('wallet_transaction_id')->nullable();
                $t->timestamps();
            });
        }

        // payments.method adalah ENUM → tambahkan 'saldo' bila belum ada (pertahankan nilai lain).
        try {
            if (Schema::hasTable('payments') && DB::connection()->getDriverName() === 'mysql') {
                $col = DB::selectOne("SHOW COLUMNS FROM `payments` LIKE 'method'");
                $type = $col->Type ?? $col->type ?? '';
                if (str_starts_with(strtolower($type), 'enum(') && !str_contains($type, "'saldo'")) {
                    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $type, $m);
                    $vals = array_unique(array_merge($m[1], ['saldo']));
                    $list = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), $vals));
                    $default = $col->Default ?? $col->default ?? 'cash';
                    DB::statement("ALTER TABLE `payments` MODIFY `method` ENUM({$list}) NOT NULL DEFAULT " . DB::getPdo()->quote($default));
                }
            }
        } catch (\Throwable $e) {
            // Tidak fatal: Wallet fallback memakai method 'cash' + gateway 'saldo'.
            \Illuminate\Support\Facades\Log::warning('[wallet migration] gagal menambah enum saldo: ' . $e->getMessage());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_topups');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('customer_wallets');
    }
};
