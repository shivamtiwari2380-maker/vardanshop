<?php

use App\Support\GatewayIndexPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        GatewayIndexPreflight::assertNoDuplicatesOrEmptyStrings('payments', [
            'razorpay_order_id' => 'payments_razorpay_order_id_unique',
            'razorpay_payment_id' => 'payments_razorpay_payment_id_unique',
        ]);

        Schema::table('payments', function (Blueprint $table) {
            if (!Schema::hasIndex('payments', 'payments_razorpay_order_id_unique')) {
                $table->unique('razorpay_order_id', 'payments_razorpay_order_id_unique');
            }
            if (!Schema::hasIndex('payments', 'payments_razorpay_payment_id_unique')) {
                $table->unique('razorpay_payment_id', 'payments_razorpay_payment_id_unique');
            }
            if (!Schema::hasIndex('payments', 'payments_status_created_idx')) {
                $table->index(['status', 'created_at'], 'payments_status_created_idx');
            }
            if (!Schema::hasIndex('payments', 'payments_user_status_created_idx')) {
                $table->index(['user_id', 'status', 'created_at'], 'payments_user_status_created_idx');
            }
        });

        if (!Schema::hasTable('webhook_events')) {
            Schema::create('webhook_events', function (Blueprint $table) {
                $table->id();
                $table->string('event_id', 128)->unique();
                $table->string('event_type', 100)->index();
                $table->string('razorpay_order_id', 120)->nullable()->index();
                $table->string('razorpay_payment_id', 120)->nullable()->index();
                $table->string('status', 30)->default('processed');
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('payment_refunds')) {
            Schema::create('payment_refunds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->string('razorpay_refund_id', 120)->nullable()->unique();
                $table->string('razorpay_payment_id', 120)->index();
                $table->decimal('amount', 10, 2);
                $table->string('status', 30)->default('pending')->index();
                $table->string('reason', 255)->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
            });
        }

        // Remove any legacy plaintext Razorpay secrets stored in site_settings
        if (Schema::hasTable('site_settings')) {
            DB::table('site_settings')->whereIn('key', ['razorpay_secret', 'razorpay_webhook_secret'])->delete();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('webhook_events');

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (Schema::hasIndex('payments', 'payments_razorpay_order_id_unique')) {
                    $table->dropUnique('payments_razorpay_order_id_unique');
                }
                if (Schema::hasIndex('payments', 'payments_razorpay_payment_id_unique')) {
                    $table->dropUnique('payments_razorpay_payment_id_unique');
                }
                if (Schema::hasIndex('payments', 'payments_status_created_idx')) {
                    $table->dropIndex('payments_status_created_idx');
                }
                if (Schema::hasIndex('payments', 'payments_user_status_created_idx')) {
                    $table->dropIndex('payments_user_status_created_idx');
                }
            });
        }
    }
};
