<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'gender')) {
                $table->string('gender', 20)->nullable()->after('phone');
            }
            if (!Schema::hasColumn('users', 'address')) {
                $table->text('address')->nullable()->after('city');
            }
            if (!Schema::hasColumn('users', 'pincode')) {
                $table->string('pincode', 15)->nullable()->after('address');
            }
            if (!Schema::hasColumn('users', 'subdistrict')) {
                $table->string('subdistrict', 100)->nullable()->after('pincode');
            }
            if (!Schema::hasColumn('users', 'district')) {
                $table->string('district', 100)->nullable()->after('subdistrict');
            }
            if (!Schema::hasColumn('users', 'otp_code')) {
                $table->string('otp_code', 255)->nullable()->after('is_active');
            }
            if (!Schema::hasColumn('users', 'otp_expires_at')) {
                $table->timestamp('otp_expires_at')->nullable()->after('otp_code');
            }
            if (!Schema::hasColumn('users', 'otp_purpose')) {
                $table->string('otp_purpose', 30)->nullable()->after('otp_expires_at');
            }
        });

        Schema::table('subcategories', function (Blueprint $table) {
            if (!Schema::hasColumn('subcategories', 'image')) {
                $table->string('image')->nullable()->after('slug');
            }
        });

        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'old_price')) {
                $table->decimal('old_price', 14, 2)->nullable()->after('price');
            }
            if (!Schema::hasColumn('products', 'company_name')) {
                $table->string('company_name', 150)->nullable()->after('title');
            }
            if (!Schema::hasColumn('products', 'highlights')) {
                $table->text('highlights')->nullable()->after('public_summary');
            }
            if (!Schema::hasColumn('products', 'delivery_days')) {
                $table->unsignedInteger('delivery_days')->default(4)->after('min_order_quantity');
            }
            if (!Schema::hasColumn('products', 'show_reviews')) {
                $table->boolean('show_reviews')->default(true)->after('is_featured');
            }
            if (!Schema::hasColumn('products', 'rating_avg')) {
                $table->decimal('rating_avg', 3, 2)->default(4.30)->after('show_reviews');
            }
            if (!Schema::hasColumn('products', 'reviews_count')) {
                $table->unsignedInteger('reviews_count')->default(0)->after('rating_avg');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'house_no')) {
                $table->string('house_no', 150)->nullable()->after('shipping_address');
            }
            if (!Schema::hasColumn('orders', 'road_area')) {
                $table->string('road_area', 200)->nullable()->after('house_no');
            }
            if (!Schema::hasColumn('orders', 'pincode')) {
                $table->string('pincode', 15)->nullable()->after('road_area');
            }
            if (!Schema::hasColumn('orders', 'subdistrict')) {
                $table->string('subdistrict', 100)->nullable()->after('pincode');
            }
            if (!Schema::hasColumn('orders', 'district')) {
                $table->string('district', 100)->nullable()->after('subdistrict');
            }
            if (!Schema::hasColumn('orders', 'discount_amount')) {
                $table->decimal('discount_amount', 14, 2)->default(0)->after('total_amount');
            }
        });

        if (!Schema::hasTable('cart_items')) {
            Schema::create('cart_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
                $table->string('session_id', 100)->nullable()->index();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('quantity')->default(1);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('product_reviews')) {
            Schema::create('product_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('reviewer_name', 120);
                $table->unsignedTinyInteger('rating')->default(5);
                $table->text('comment')->nullable();
                $table->boolean('is_visible')->default(true)->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_reviews');
        Schema::dropIfExists('cart_items');
    }
};
