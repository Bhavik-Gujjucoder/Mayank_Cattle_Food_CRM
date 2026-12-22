<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('raw_material_receives', function (Blueprint $table) {
            $table->string('transport', 100)->nullable()->after('vehicle_number');
        });
    }

    public function down(): void
    {
        Schema::table('raw_material_receives', function (Blueprint $table) {
            $table->dropColumn('transport');
        });
    }
};
