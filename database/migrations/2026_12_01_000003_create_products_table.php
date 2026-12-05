<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('subcategory_id')->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->string('listing_type', 30)->default('wholesale'); // wholesale, retail, property, service
            $table->string('image')->nullable();
            $table->json('gallery')->nullable();
            $table->text('public_summary');
            $table->decimal('price', 14, 2)->nullable();
            $table->string('price_unit', 50)->nullable();
            $table->decimal('info_unlock_price', 10, 2)->default(100.00);
            $table->boolean('is_available')->default(true)->index();
            $table->string('availability_status', 30)->default('available'); // available, wholesale_ready, limited_stock, out_of_stock
            $table->unsignedInteger('stock_quantity')->nullable();
            $table->string('min_order_quantity', 80)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();

            // Locked / Private Seller & Wholesale Information (never exposed prior to payment)
            $table->string('seller_contact_name', 150);
            $table->string('seller_phone', 30);
            $table->string('seller_whatsapp', 30)->nullable();
            $table->string('seller_email', 150)->nullable();
            $table->text('exact_address');
            $table->text('private_details');

            // Moderation & Discovery
            $table->string('status', 20)->default('approved')->index(); // approved, pending, rejected
            $table->boolean('is_featured')->default(false)->index();
            $table->unsignedBigInteger('views_count')->default(0);

            // SEO Meta Tags
            $table->string('meta_title', 160)->nullable();
            $table->text('meta_description')->nullable();
            $table->string('meta_keywords', 255)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
