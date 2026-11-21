<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('lp_clients', 'name')) {
            Schema::table('lp_clients', function (Blueprint $table) {
                $table->string('name')->after('id');
                $table->string('logo')->nullable()->after('name');
                $table->string('url')->nullable()->after('logo');
                $table->integer('sort_order')->default(0)->after('url');
                $table->boolean('is_active')->default(true)->after('sort_order');
            });
        }

        if (!Schema::hasColumn('lp_blogs', 'title')) {
            Schema::table('lp_blogs', function (Blueprint $table) {
                $table->string('title')->after('id');
                $table->string('slug')->unique()->after('title');
                $table->text('excerpt')->nullable()->after('slug');
                $table->longText('content')->nullable()->after('excerpt');
                $table->string('image')->nullable()->after('content');
                $table->string('category')->nullable()->after('image');
                $table->string('author')->nullable()->after('category');
                $table->timestamp('published_at')->nullable()->after('author');
                $table->boolean('is_published')->default(false)->after('published_at');
                $table->integer('sort_order')->default(0)->after('is_published');
            });
        }

        if (!Schema::hasColumn('lp_testimonials', 'name')) {
            Schema::table('lp_testimonials', function (Blueprint $table) {
                $table->string('name')->after('id');
                $table->string('position')->nullable()->after('name');
                $table->string('company')->nullable()->after('position');
                $table->string('company_logo')->nullable()->after('company');
                $table->text('content')->after('company_logo');
                $table->string('avatar')->nullable()->after('content');
                $table->integer('sort_order')->default(0)->after('avatar');
                $table->boolean('is_active')->default(true)->after('sort_order');
            });
        }
    }

    public function down(): void
    {
        Schema::table('lp_clients', function (Blueprint $table) {
            $table->dropColumn(['name','logo','url','sort_order','is_active']);
        });
        Schema::table('lp_blogs', function (Blueprint $table) {
            $table->dropColumn(['title','slug','excerpt','content','image','category','author','published_at','is_published','sort_order']);
        });
        Schema::table('lp_testimonials', function (Blueprint $table) {
            $table->dropColumn(['name','position','company','company_logo','content','avatar','sort_order','is_active']);
        });
    }
};
