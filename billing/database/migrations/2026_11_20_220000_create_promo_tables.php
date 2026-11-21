<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode Promo & Referral.
 * Semua tabel DI-PIN ke koneksi 'mysql' (DB A canonical, sama seperti settings &
 * installation_requests) — kupon berlaku global; baris yang menunjuk pelanggan/invoice
 * menyimpan kolom `conn` (mysql / mysql_b) karena pelanggan bisa di Perusahaan A atau B.
 * Idempotent (hasTable).
 */
return new class extends Migration
{
    private const CONN = 'mysql';

    public function up(): void
    {
        $s = Schema::connection(self::CONN);

        if (!$s->hasTable('promo_coupons')) {
            $s->create('promo_coupons', function (Blueprint $t) {
                $t->id();
                $t->string('code', 40)->unique();
                $t->string('name', 150);
                $t->text('description')->nullable();
                $t->string('type', 10)->default('percent');            // percent | nominal
                $t->decimal('value', 15, 2)->default(0);
                $t->decimal('max_discount', 15, 2)->nullable();         // batas potongan (utk persen)
                $t->date('valid_from')->nullable();
                $t->date('valid_until')->nullable();
                $t->unsignedInteger('quota_total')->nullable();         // null = tak terbatas
                $t->unsignedInteger('quota_per_customer')->default(1);
                $t->json('package_ids')->nullable();                    // null/[] = semua paket
                $t->boolean('new_customer_only')->default(false);
                $t->unsignedSmallInteger('months')->default(1);         // berlaku N bulan tagihan
                $t->boolean('is_active')->default(true);
                $t->unsignedInteger('used_count')->default(0);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }

        if (!$s->hasTable('promo_signups')) {
            $s->create('promo_signups', function (Blueprint $t) {
                $t->id();
                $t->string('source', 20)->default('landing');            // landing | sales | admin
                $t->unsignedBigInteger('installation_request_id')->nullable()->index();
                $t->string('name', 150)->nullable();
                $t->string('whatsapp', 30)->nullable()->index();
                $t->unsignedBigInteger('package_id')->nullable();
                $t->string('promo_code', 40)->nullable();
                $t->string('referral_code', 40)->nullable();
                $t->string('status', 20)->default('pending')->index();   // pending | linked | cancelled
                $t->string('customer_conn', 20)->nullable();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->timestamp('linked_at')->nullable();
                $t->text('note')->nullable();
                $t->timestamps();
            });
        }

        if (!$s->hasTable('promo_redemptions')) {
            $s->create('promo_redemptions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('coupon_id')->nullable()->index();
                $t->string('code', 40)->nullable();
                $t->string('kind', 20)->default('coupon');               // coupon | referral_referee | referral_reward
                $t->string('conn', 20)->default('mysql');
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->unsignedBigInteger('invoice_id')->nullable();
                $t->unsignedBigInteger('signup_id')->nullable();
                $t->string('method', 20)->default('invoice');            // invoice | customer_discount | credit | points | wallet
                $t->decimal('amount', 15, 2)->default(0);
                $t->unsignedSmallInteger('months')->nullable();
                $t->string('status', 20)->default('applied');            // applied | cancelled
                $t->string('note', 255)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['conn', 'customer_id']);
            });
        }

        if (!$s->hasTable('promo_referral_codes')) {
            $s->create('promo_referral_codes', function (Blueprint $t) {
                $t->id();
                $t->string('conn', 20)->default('mysql');
                $t->unsignedBigInteger('customer_id');
                $t->string('code', 20)->unique();
                $t->timestamps();
                $t->unique(['conn', 'customer_id']);
            });
        }

        if (!$s->hasTable('promo_referrals')) {
            $s->create('promo_referrals', function (Blueprint $t) {
                $t->id();
                $t->string('conn', 20)->default('mysql');
                $t->unsignedBigInteger('referrer_customer_id')->index();
                $t->unsignedBigInteger('referee_customer_id');
                $t->string('code', 20);
                $t->unsignedBigInteger('signup_id')->nullable();
                $t->string('status', 20)->default('pending')->index();   // pending | rewarded | cancelled
                $t->string('reward_type', 20)->nullable();               // points | discount | wallet
                $t->decimal('reward_value', 15, 2)->nullable();
                $t->timestamp('rewarded_at')->nullable();
                $t->string('note', 255)->nullable();
                $t->timestamps();
                $t->unique(['conn', 'referee_customer_id']);
            });
        }

        if (!$s->hasTable('promo_credits')) {
            $s->create('promo_credits', function (Blueprint $t) {
                $t->id();
                $t->string('conn', 20)->default('mysql');
                $t->unsignedBigInteger('customer_id');
                $t->decimal('amount', 15, 2);                            // sisa kredit yang belum dipakai
                $t->decimal('original_amount', 15, 2);
                $t->string('note', 255)->nullable();
                $t->string('source', 30)->nullable();                    // referral_reward | referral_referee | manual
                $t->unsignedBigInteger('source_id')->nullable();
                $t->string('status', 20)->default('pending')->index();   // pending | applied | cancelled
                $t->unsignedBigInteger('invoice_id')->nullable();        // invoice terakhir yg memakai
                $t->timestamp('applied_at')->nullable();
                $t->timestamps();
                $t->index(['conn', 'customer_id']);
            });
        }
    }

    public function down(): void
    {
        $s = Schema::connection(self::CONN);
        foreach (['promo_credits', 'promo_referrals', 'promo_referral_codes', 'promo_redemptions', 'promo_signups', 'promo_coupons'] as $tbl) {
            $s->dropIfExists($tbl);
        }
    }
};
