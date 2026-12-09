<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('raw_material_order_items', function (Blueprint $table) {
            $table->decimal('write_off_qty', 15, 3)->default(0)->after('extra_qty');
        });
    }

    public function down(): void
    {
        Schema::table('raw_material_order_items', function (Blueprint $table) {
            $table->dropColumn('write_off_qty');
        });
    }
};
