<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('complaint_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('color', 50)->default('bg-gray-100 text-gray-700');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ticket_technicians', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['ticket_id', 'user_id']);
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('complaint_type_id')->nullable()->after('title')->constrained('complaint_types')->nullOnDelete();
            $table->dropForeign(['assigned_to']);
            $table->dropColumn('assigned_to');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropForeign(['complaint_type_id']);
            $table->dropColumn('complaint_type_id');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::dropIfExists('ticket_technicians');
        Schema::dropIfExists('complaint_types');
    }
};
