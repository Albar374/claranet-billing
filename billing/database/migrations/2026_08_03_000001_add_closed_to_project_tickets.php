<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tiket project: pemisahan alur "Selesai" (oleh teknisi) vs "Ditutup/Closed" (oleh admin).
 * Tambah kolom closed_at & closed_by. Status 'closed' disimpan di kolom `status` (varchar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('project_tickets', 'closed_at')) {
                $table->timestamp('closed_at')->nullable()->after('completed_at');
            }
            if (!Schema::hasColumn('project_tickets', 'closed_by')) {
                $table->unsignedBigInteger('closed_by')->nullable()->after('closed_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('project_tickets', function (Blueprint $table) {
            if (Schema::hasColumn('project_tickets', 'closed_by')) $table->dropColumn('closed_by');
            if (Schema::hasColumn('project_tickets', 'closed_at')) $table->dropColumn('closed_at');
        });
    }
};
