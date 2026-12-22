<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('contract_qty_kg', 12, 2)->nullable()->after('qty');
        });

        Schema::table('dispatch_management', function (Blueprint $table) {
            $table->string('line_role', 10)->nullable()->after('product_id');
            $table->decimal('bag_kg', 8, 2)->nullable()->after('no_of_bags');
            $table->decimal('dispatch_kg', 12, 2)->nullable()->after('bag_kg');
        });

        Schema::table('weekly_report_items', function (Blueprint $table) {
            $table->string('line_role', 10)->nullable()->after('product_id');
            $table->decimal('bag_kg', 8, 2)->nullable()->after('quantity');
            $table->decimal('dispatch_kg', 12, 2)->nullable()->after('bag_kg');
        });
    }

    public function down(): void
    {
        Schema::table('weekly_report_items', function (Blueprint $table) {
            $table->dropColumn(['line_role', 'bag_kg', 'dispatch_kg']);
        });

        Schema::table('dispatch_management', function (Blueprint $table) {
            $table->dropColumn(['line_role', 'bag_kg', 'dispatch_kg']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('contract_qty_kg');
        });
    }
};
