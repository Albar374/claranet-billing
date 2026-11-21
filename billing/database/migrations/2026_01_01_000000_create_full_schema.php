<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── Laravel System Tables ─────────────────────────────────────────────

        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('username')->nullable()->unique();
                $table->string('email')->unique();
                $table->string('phone', 20)->nullable();
                $table->string('avatar')->nullable();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_login')->nullable();
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }

        if (!Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration');
            });
        }

        if (!Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration');
            });
        }

        if (!Schema::hasTable('jobs')) {
            Schema::create('jobs', function (Blueprint $table) {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }

        if (!Schema::hasTable('job_batches')) {
            Schema::create('job_batches', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->string('name');
                $table->integer('total_jobs');
                $table->integer('pending_jobs');
                $table->integer('failed_jobs');
                $table->longText('failed_job_ids');
                $table->mediumText('options')->nullable();
                $table->integer('cancelled_at')->nullable();
                $table->integer('created_at');
                $table->integer('finished_at')->nullable();
            });
        }

        if (!Schema::hasTable('failed_jobs')) {
            Schema::create('failed_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('uuid')->unique();
                $table->text('connection');
                $table->text('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            });
        }

        // ── Spatie Permission Tables ──────────────────────────────────────────

        if (!Schema::hasTable('permissions')) {
            Schema::create('permissions', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });
        }

        if (!Schema::hasTable('roles')) {
            Schema::create('roles', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
                $table->unique(['name', 'guard_name']);
            });
        }

        if (!Schema::hasTable('model_has_permissions')) {
            Schema::create('model_has_permissions', function (Blueprint $table) {
                $table->unsignedBigInteger('permission_id');
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->index(['model_id', 'model_type']);
                $table->primary(['permission_id', 'model_id', 'model_type']);
                $table->foreign('permission_id')->references('id')->on('permissions')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('model_has_roles')) {
            Schema::create('model_has_roles', function (Blueprint $table) {
                $table->unsignedBigInteger('role_id');
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
                $table->index(['model_id', 'model_type']);
                $table->primary(['role_id', 'model_id', 'model_type']);
                $table->foreign('role_id')->references('id')->on('roles')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('role_has_permissions')) {
            Schema::create('role_has_permissions', function (Blueprint $table) {
                $table->unsignedBigInteger('permission_id');
                $table->unsignedBigInteger('role_id');
                $table->primary(['permission_id', 'role_id']);
                $table->foreign('permission_id')->references('id')->on('permissions')->onDelete('cascade');
                $table->foreign('role_id')->references('id')->on('roles')->onDelete('cascade');
            });
        }

        // ── Application Tables ────────────────────────────────────────────────

        if (!Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->enum('type', ['text', 'number', 'boolean', 'json', 'textarea', 'image'])->default('text');
                $table->string('group')->default('general');
                $table->string('label')->default('');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('zones')) {
            Schema::create('zones', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('packages')) {
            Schema::create('packages', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->text('description')->nullable();
                $table->enum('type', ['pppoe', 'static', 'hotspot'])->default('pppoe');
                $table->unsignedInteger('speed_download')->default(0);
                $table->unsignedInteger('speed_upload')->default(0);
                $table->decimal('price', 15, 2)->default(0);
                $table->unsignedInteger('billing_cycle')->default(30);
                $table->string('mikrotik_profile')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('pops')) {
            Schema::create('pops', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('address')->nullable();
                $table->decimal('latitude', 10, 8)->nullable();
                $table->decimal('longitude', 11, 8)->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('network_routers')) {
            Schema::create('network_routers', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('host')->nullable();
                $table->decimal('latitude', 10, 8)->nullable();
                $table->decimal('longitude', 11, 8)->nullable();
                $table->foreignId('pop_id')->nullable()->constrained('pops')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('mikrotik_devices')) {
            Schema::create('mikrotik_devices', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('host');
                $table->unsignedSmallInteger('port')->default(8728);
                $table->string('username');
                $table->string('password');
                $table->foreignId('zone_id')->nullable()->constrained('zones')->nullOnDelete();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_connected')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('olt_devices')) {
            Schema::create('olt_devices', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('device_type')->default('olt');
                $table->string('brand')->default('ZTE');
                $table->string('model')->default('C300');
                $table->string('host');
                $table->unsignedSmallInteger('port')->default(23);
                $table->unsignedSmallInteger('ssh_port')->default(22);
                $table->unsignedSmallInteger('snmp_port')->default(161);
                $table->unsignedSmallInteger('netconf_port')->default(830);
                $table->string('username')->nullable();
                $table->string('password')->nullable();
                $table->string('enable_password')->nullable();
                $table->string('snmp_community')->default('public');
                $table->string('snmp_version', 10)->default('v2c');
                $table->enum('connection_type', ['telnet', 'snmp', 'netconf'])->nullable()->default('telnet');
                $table->foreignId('zone_id')->nullable()->constrained('zones')->nullOnDelete();
                $table->decimal('latitude', 10, 8)->nullable();
                $table->decimal('longitude', 11, 8)->nullable();
                $table->foreignId('router_id')->nullable()->constrained('network_routers')->nullOnDelete();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_connected')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odcs')) {
            Schema::create('odcs', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('address')->nullable();
                $table->decimal('latitude', 10, 8)->nullable();
                $table->decimal('longitude', 11, 8)->nullable();
                $table->integer('capacity')->default(8);
                $table->foreignId('zone_id')->nullable()->constrained('zones')->nullOnDelete();
                $table->foreignId('olt_device_id')->nullable()->constrained('olt_devices')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('odps')) {
            Schema::create('odps', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('address')->nullable();
                $table->decimal('latitude', 10, 8)->nullable();
                $table->decimal('longitude', 11, 8)->nullable();
                $table->integer('capacity')->default(8);
                $table->foreignId('odc_id')->nullable()->constrained('odcs')->nullOnDelete();
                $table->foreignId('zone_id')->nullable()->constrained('zones')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('modem_types')) {
            Schema::create('modem_types', function (Blueprint $table) {
                $table->id();
                $table->string('brand');
                $table->string('model');
                $table->string('category')->default('ONT');
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('pppoe_profiles')) {
            Schema::create('pppoe_profiles', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->string('rate_limit_up')->default('10M');
                $table->string('rate_limit_down')->default('10M');
                $table->string('local_address')->nullable();
                $table->string('remote_address')->nullable();
                $table->string('session_timeout')->nullable();
                $table->string('idle_timeout')->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('whatsapp_templates')) {
            Schema::create('whatsapp_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->enum('type', ['invoice', 'payment_reminder', 'payment_confirm', 'suspension', 'activation', 'welcome', 'custom']);
                $table->string('subject')->nullable();
                $table->text('body');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vlans')) {
            Schema::create('vlans', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('vlan_id')->unique();
                $table->string('name');
                $table->string('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('whatsapp_gateways')) {
            Schema::create('whatsapp_gateways', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->enum('provider', ['fonnte', 'wablas', 'whacenter', 'ultramsg', 'custom', 'pgtwa', 'local'])->nullable()->default('fonnte');
                $table->string('api_url');
                $table->text('api_key');
                $table->string('sender_number', 20)->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_default')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('customers')) {
            Schema::create('customers', function (Blueprint $table) {
                $table->id();
                $table->string('customer_id', 30)->unique();
                $table->string('name');
                $table->string('email')->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('whatsapp', 20)->nullable();
                $table->string('id_card', 30)->nullable();
                $table->string('ktp_photo')->nullable();
                $table->text('address');
                $table->foreignId('zone_id')->nullable()->constrained('zones')->nullOnDelete();
                $table->foreignId('package_id')->nullable()->constrained('packages')->nullOnDelete();
                $table->text('installation_address')->nullable();
                $table->decimal('latitude', 10, 8)->nullable();
                $table->decimal('longitude', 11, 8)->nullable();
                $table->string('pppoe_username')->nullable()->unique();
                $table->string('pppoe_password')->nullable();
                $table->foreignId('mikrotik_device_id')->nullable()->constrained('mikrotik_devices')->nullOnDelete();
                $table->string('ip_address', 15)->nullable();
                $table->string('mac_address', 17)->nullable();
                $table->foreignId('olt_device_id')->nullable()->constrained('olt_devices')->nullOnDelete();
                $table->foreignId('odp_id')->nullable()->constrained('odps')->nullOnDelete();
                $table->string('olt_port', 30)->nullable();
                $table->string('olt_ont_id', 20)->nullable();
                $table->string('olt_sn', 50)->nullable();
                $table->enum('status', ['active', 'suspended', 'disconnected', 'pending'])->default('pending');
                $table->unsignedTinyInteger('billing_date')->default(1);
                $table->date('join_date');
                $table->text('notes')->nullable();
                $table->boolean('tax_enabled')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('modem_type_id')->nullable()->constrained('modem_types')->nullOnDelete();
                $table->string('modem_sn')->nullable();
                $table->string('genieacs_device_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('whatsapp_logs')) {
            Schema::create('whatsapp_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->string('phone', 20);
                $table->unsignedBigInteger('template_id')->nullable();
                $table->text('message');
                $table->enum('status', ['pending', 'sent', 'failed', 'delivered'])->default('pending');
                $table->foreignId('gateway_id')->nullable()->constrained('whatsapp_gateways')->nullOnDelete();
                $table->text('response')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('invoices')) {
            Schema::create('invoices', function (Blueprint $table) {
                $table->id();
                $table->string('invoice_number', 50)->unique();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->foreignId('package_id')->nullable()->constrained('packages')->nullOnDelete();
                $table->date('period_start');
                $table->date('period_end');
                $table->date('due_date');
                $table->date('invoice_date')->nullable();
                $table->decimal('subtotal', 15, 2)->default(0);
                $table->decimal('tax_percent', 5, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->decimal('discount_amount', 15, 2)->default(0);
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->decimal('paid_amount', 15, 2)->default(0);
                $table->enum('status', ['unpaid', 'partial', 'paid', 'overdue', 'cancelled'])->default('unpaid');
                $table->string('payment_method')->nullable();
                $table->string('payment_gateway', 50)->nullable();
                $table->string('gateway_transaction_id')->nullable();
                $table->text('gateway_payment_url')->nullable();
                $table->string('gateway_va_number', 100)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('invoice_items')) {
            Schema::create('invoice_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->string('description');
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('unit_price', 15, 2)->default(0);
                $table->decimal('total_price', 15, 2)->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table) {
                $table->id();
                $table->string('payment_number', 50)->unique();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
                $table->decimal('amount', 15, 2)->default(0);
                $table->enum('method', ['cash', 'transfer', 'midtrans', 'xendit', 'doku'])->default('cash');
                $table->string('gateway', 50)->nullable();
                $table->string('gateway_transaction_id')->nullable();
                $table->string('gateway_reference')->nullable();
                $table->string('gateway_status', 50)->nullable();
                $table->longText('gateway_raw')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('paid_at')->useCurrent();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('inventory_categories')) {
            Schema::create('inventory_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('color', 7)->default('#3B82F6');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('inventory_units')) {
            Schema::create('inventory_units', function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->string('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('inventory_items')) {
            Schema::create('inventory_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('inventory_category_id')->nullable()->constrained('inventory_categories')->nullOnDelete();
                $table->string('code')->unique();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('unit')->default('pcs');
                $table->decimal('cost_price', 15, 2)->default(0);
                $table->decimal('sell_price', 15, 2)->default(0);
                $table->integer('stock_current')->default(0);
                $table->integer('stock_minimum')->default(0);
                $table->string('location')->nullable();
                $table->string('sn')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('inventory_transactions')) {
            Schema::create('inventory_transactions', function (Blueprint $table) {
                $table->id();
                $table->string('reference_number')->unique();
                $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
                $table->enum('type', ['in', 'out', 'adjustment', 'damaged', 'check']);
                $table->integer('quantity');
                $table->integer('stock_before');
                $table->integer('stock_after');
                $table->decimal('unit_price', 15, 2)->default(0);
                $table->string('reason')->nullable();
                $table->string('related_type')->nullable();
                $table->unsignedBigInteger('related_id')->nullable();
                $table->index(['related_type', 'related_id']);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamp('returned_at')->nullable();
                $table->string('sn')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Drop in reverse dependency order
        Schema::dropIfExists('inventory_transactions');
        Schema::dropIfExists('inventory_items');
        Schema::dropIfExists('inventory_units');
        Schema::dropIfExists('inventory_categories');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('whatsapp_logs');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('whatsapp_templates');
        Schema::dropIfExists('vlans');
        Schema::dropIfExists('pppoe_profiles');
        Schema::dropIfExists('modem_types');
        Schema::dropIfExists('odps');
        Schema::dropIfExists('odcs');
        Schema::dropIfExists('olt_devices');
        Schema::dropIfExists('mikrotik_devices');
        Schema::dropIfExists('network_routers');
        Schema::dropIfExists('pops');
        Schema::dropIfExists('packages');
        Schema::dropIfExists('zones');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('whatsapp_gateways');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
