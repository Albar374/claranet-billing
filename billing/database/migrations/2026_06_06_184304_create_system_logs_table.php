<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Tabel audit log untuk seluruh aplikasi.
     *
     * Menampung berbagai jenis aktivitas:
     *  - model_changed (create/update/delete record penting)
     *  - http_request  (POST/PUT/DELETE ke route admin)
     *  - login / logout / login_failed
     *  - error / warning
     *  - custom event lain via ActivityLogger::log()
     *
     * Strategi index ditujukan untuk kueri filter umum:
     *  - tampil terurut waktu desc
     *  - filter per user
     *  - filter per type/level
     *  - lookup riwayat per record (subject_type + subject_id)
     */
    public function up(): void
    {
        Schema::create('system_logs', function (Blueprint $table) {
            $table->id();

            $table->string('type', 50);            // model_changed | http_request | login | error | ...
            $table->string('action', 80)->nullable(); // created | updated | deleted | viewed | login | logout | ...
            $table->string('level', 20)->default('info'); // info | warn | error

            // Subjek (record yang berubah) — opsional
            $table->string('subject_type', 150)->nullable(); // App\Models\Customer
            $table->unsignedBigInteger('subject_id')->nullable();

            // Actor (user yang melakukan aksi)
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name', 150)->nullable(); // snapshot supaya tetap terbaca walau user dihapus
            $table->string('user_role', 100)->nullable(); // snapshot role utama

            // HTTP context
            $table->string('ip_address', 45)->nullable();
            $table->string('method', 10)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('user_agent', 500)->nullable();

            // Deskripsi & data
            $table->string('description', 500)->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();

            $table->timestamp('created_at')->useCurrent();

            // Indexes
            $table->index(['created_at']);
            $table->index(['type', 'created_at']);
            $table->index(['level', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_logs');
    }
};
