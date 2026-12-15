<?php

use App\Support\GatewayIndexPreflight;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        GatewayIndexPreflight::assertNoDuplicatesOrEmptyStrings('info_unlocks', [
            'gateway_order_id' => 'info_unlocks_gateway_order_id_unique',
            'gateway_payment_id' => 'info_unlocks_gateway_payment_id_unique',
        ]);

        Schema::table('info_unlocks', function (Blueprint $table) {
            if (!Schema::hasIndex('info_unlocks', 'info_unlocks_gateway_order_id_unique')) {
                $table->unique('gateway_order_id', 'info_unlocks_gateway_order_id_unique');
            }
            if (!Schema::hasIndex('info_unlocks', 'info_unlocks_gateway_payment_id_unique')) {
                $table->unique('gateway_payment_id', 'info_unlocks_gateway_payment_id_unique');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('info_unlocks')) {
            Schema::table('info_unlocks', function (Blueprint $table) {
                if (Schema::hasIndex('info_unlocks', 'info_unlocks_gateway_order_id_unique')) {
                    $table->dropUnique('info_unlocks_gateway_order_id_unique');
                }
                if (Schema::hasIndex('info_unlocks', 'info_unlocks_gateway_payment_id_unique')) {
                    $table->dropUnique('info_unlocks_gateway_payment_id_unique');
                }
            });
        }
    }
};
