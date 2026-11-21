<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'lock_pin')) {
                // PIN lock screen 6 digit (DI-HASH). null = belum set → user dipaksa set.
                $table->string('lock_pin')->nullable()->after('hide_nominal');
            }
            if (!Schema::hasColumn('users', 'lock_pin_set_at')) {
                $table->timestamp('lock_pin_set_at')->nullable()->after('lock_pin');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['lock_pin', 'lock_pin_set_at'] as $col) {
                if (Schema::hasColumn('users', $col)) $table->dropColumn($col);
            }
        });
    }
};
