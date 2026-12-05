<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('home_banners')) {
            Schema::create('home_banners', function (Blueprint $table) {
                $table->id();
                $table->unsignedTinyInteger('slot')->unique(); // 1..4
                $table->string('title', 150)->nullable();
                $table->string('image');
                $table->string('link_url')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('brand_logos')) {
            Schema::create('brand_logos', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('image');
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'sizes')) {
                $table->json('sizes')->nullable()->after('highlights');
            }
            if (!Schema::hasColumn('products', 'material')) {
                $table->string('material', 100)->nullable()->after('sizes');
            }
            if (!Schema::hasColumn('products', 'color')) {
                $table->string('color', 80)->nullable()->after('material');
            }
            if (!Schema::hasColumn('products', 'sleeve_pattern')) {
                $table->string('sleeve_pattern', 100)->nullable()->after('color');
            }
            if (!Schema::hasColumn('products', 'fit_shape')) {
                $table->string('fit_shape', 80)->nullable()->after('sleeve_pattern');
            }
        });

        Schema::table('cart_items', function (Blueprint $table) {
            if (!Schema::hasColumn('cart_items', 'selected_size')) {
                $table->string('selected_size', 20)->nullable()->after('quantity');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'selected_size')) {
                $table->string('selected_size', 20)->nullable()->after('quantity');
            }
            if (!Schema::hasColumn('orders', 'address_type')) {
                $table->string('address_type', 20)->default('home')->after('district');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'address_type')) {
                $table->string('address_type', 20)->default('home')->after('district');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_logos');
        Schema::dropIfExists('home_banners');
    }
};
