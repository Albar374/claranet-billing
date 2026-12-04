<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BACKUP OTOMATIS & OFFSITE — riwayat backup database (satu baris per koneksi per putaran).
 *  - file_path        : relatif terhadap disk "private" (storage/app/private), mis. backups/mysql/…sql.gz[.enc];
 *                       null setelah dihapus (retensi / manual, pruned_at terisi)
 *  - table_counts     : JSON {tabel: jumlah baris} saat dump → pembanding uji restore
 *  - offsite          : JSON {s3|sftp: {ok, remote, message, seconds, at}}; offsite_status none|ok|partial|failed
 *  - restore_*        : hasil "Uji restore" (mode database|parse)
 * Dipakai di koneksi mysql (A, kanonik); dibuat di setiap koneksi yang dimigrasi (A & B) agar seragam. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('backup_runs')) return;
        Schema::create('backup_runs', function (Blueprint $t) {
            $t->id();
            $t->string('connection', 20);
            $t->string('database_name', 100)->nullable();
            $t->string('source', 10)->default('schedule');          // schedule | manual
            $t->string('status', 12)->default('running');            // running | success | failed
            $t->string('file_path', 255)->nullable();
            $t->string('file_name', 190)->nullable();
            $t->unsignedBigInteger('size_bytes')->nullable();
            $t->unsignedInteger('tables_count')->nullable();
            $t->unsignedBigInteger('rows_count')->nullable();
            $t->longText('table_counts')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->char('checksum_sha256', 64)->nullable();
            $t->boolean('encrypted')->default(false);
            $t->string('offsite_status', 12)->default('none');
            $t->text('offsite')->nullable();
            $t->string('retention_tag', 60)->nullable();
            $t->text('error')->nullable();
            $t->string('note', 255)->nullable();
            $t->string('restore_status', 12)->nullable();             // running | ok | failed
            $t->string('restore_mode', 12)->nullable();               // database | parse | error
            $t->text('restore_message')->nullable();
            $t->timestamp('restore_tested_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamp('pruned_at')->nullable();
            $t->timestamps();
            $t->index(['connection', 'status', 'started_at']);
            $t->index(['source', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_runs');
    }
};
