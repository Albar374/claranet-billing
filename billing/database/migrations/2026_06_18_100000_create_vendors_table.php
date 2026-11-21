<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Fitur "Vendor": vendor maintenance pelanggan dengan sistem bagi hasil
     * dari jumlah harga paket pelanggan yang terikat ke vendor tersebut.
     * Tabel ini hidup di kedua DB (Perusahaan A & B) lewat autoMigrate.
     */
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('owner_name', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 500)->nullable();
            // Persentase bagi hasil vendor dari total harga paket pelanggannya.
            $table->decimal('profit_share_percent', 5, 2)->default(0);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedBigInteger('vendor_id')->nullable()->after('reseller_id');
            $table->index('vendor_id');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['vendor_id']);
            $table->dropColumn('vendor_id');
        });
        Schema::dropIfExists('vendors');
    }
};
