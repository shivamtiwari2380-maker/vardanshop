<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('session_id', 100)->nullable()->index();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'product_id']);
        });

        Schema::create('info_unlocks', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_ref', 64)->unique();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_token_hash', 128)->nullable()->index();

            // Pre-payment buyer information ("payment se theek pehle ye information dega")
            $table->string('buyer_name', 150);
            $table->string('buyer_phone', 30);
            $table->string('buyer_email', 150);
            $table->string('buyer_city', 100)->nullable();
            $table->text('buyer_requirement')->nullable();

            // Payment Gateway Tracking
            $table->decimal('amount', 10, 2);
            $table->string('currency', 10)->default('INR');
            $table->string('gateway', 30)->default('demo'); // demo, razorpay
            $table->string('gateway_order_id', 120)->nullable();
            $table->string('gateway_payment_id', 120)->nullable();
            $table->string('gateway_signature', 255)->nullable();
            $table->string('payment_method', 50)->nullable();
            $table->string('payment_status', 20)->default('pending')->index(); // pending, paid, failed
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 64)->unique();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('buyer_name', 150);
            $table->string('buyer_phone', 30);
            $table->string('buyer_email', 150);
            $table->text('shipping_address');
            $table->string('city', 100);
            $table->text('notes')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 14, 2);
            $table->decimal('total_amount', 14, 2);
            $table->string('payment_method', 30)->default('online'); // online, cod
            $table->string('payment_status', 20)->default('pending')->index(); // pending, paid
            $table->string('order_status', 20)->default('pending')->index(); // pending, confirmed, dispatched, completed, cancelled
            $table->string('gateway_payment_id', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->string('group', 50)->default('general');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('info_unlocks');
        Schema::dropIfExists('wishlists');
    }
};
