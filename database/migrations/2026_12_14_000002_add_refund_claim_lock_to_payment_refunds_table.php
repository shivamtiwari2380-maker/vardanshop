<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('payment_refunds', 'active_lock_key')) {
            Schema::table('payment_refunds', function (Blueprint $table) {
                $table->string('active_lock_key', 64)->nullable()->unique()->after('order_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_refunds', 'active_lock_key')) {
            Schema::table('payment_refunds', function (Blueprint $table) {
                $table->dropUnique(['active_lock_key']);
                $table->dropColumn('active_lock_key');
            });
        }
    }
};
