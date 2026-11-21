<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            // Hasil survei lapangan (tiket type='survei')
            if (!Schema::hasColumn('tickets', 'survey_photo_odp')) {
                $table->string('survey_photo_odp')->nullable()->after('odp_id');
            }
            if (!Schema::hasColumn('tickets', 'survey_photo_jalur')) {
                $table->string('survey_photo_jalur')->nullable()->after('survey_photo_odp');
            }
            if (!Schema::hasColumn('tickets', 'survey_photo_rumah')) {
                $table->string('survey_photo_rumah')->nullable()->after('survey_photo_jalur');
            }
            if (!Schema::hasColumn('tickets', 'survey_photo_output_odp')) {
                $table->string('survey_photo_output_odp')->nullable()->after('survey_photo_rumah');
            }
            if (!Schema::hasColumn('tickets', 'survey_notes')) {
                $table->text('survey_notes')->nullable()->after('survey_photo_output_odp');
            }
            if (!Schema::hasColumn('tickets', 'surveyed_at')) {
                $table->timestamp('surveyed_at')->nullable()->after('survey_notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn([
                'survey_photo_odp', 'survey_photo_jalur', 'survey_photo_rumah',
                'survey_photo_output_odp', 'survey_notes', 'surveyed_at',
            ]);
        });
    }
};
