<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('resellers', function (Blueprint $table) {
            $table->string('logo')->nullable()->after('pks_file');
        });
    }
    public function down(): void {
        Schema::table('resellers', function (Blueprint $table) {
            $table->dropColumn('logo');
        });
    }
};
