<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weekly_report_items', function (Blueprint $table) {
            $table->decimal('unit_price', 20, 2)->nullable()->after('dispatch_kg');
        });

        Schema::table('dispatch_management', function (Blueprint $table) {
            $table->decimal('unit_price', 20, 2)->nullable()->after('dispatch_kg');
        });
    }

    public function down(): void
    {
        Schema::table('dispatch_management', function (Blueprint $table) {
            $table->dropColumn('unit_price');
        });

        Schema::table('weekly_report_items', function (Blueprint $table) {
            $table->dropColumn('unit_price');
        });
    }
};
