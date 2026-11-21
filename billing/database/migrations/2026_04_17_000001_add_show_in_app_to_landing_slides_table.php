<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('landing_slides', function (Blueprint $table) {
            $table->boolean('show_in_app')->default(true)->after('is_active');
        });
    }
    public function down(): void
    {
        Schema::table('landing_slides', function (Blueprint $table) {
            $table->dropColumn('show_in_app');
        });
    }
};
