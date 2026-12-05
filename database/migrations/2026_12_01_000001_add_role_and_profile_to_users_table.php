<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('consumer')->after('email')->index();
            $table->string('phone', 25)->nullable()->after('role');
            $table->string('company_name', 150)->nullable()->after('phone');
            $table->string('city', 100)->nullable()->after('company_name');
            $table->boolean('is_active')->default(true)->after('city');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'phone', 'company_name', 'city', 'is_active']);
        });
    }
};
