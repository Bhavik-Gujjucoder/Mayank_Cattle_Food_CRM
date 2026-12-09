<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('raw_material_receives', function (Blueprint $table) {
            $table->string('vehicle_number', 30)->nullable()->after('freight');
            $table->unsignedTinyInteger('payment_status')->default(0)->after('status')->comment('0=unpaid,1=paid');
            $table->date('received_date')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('raw_material_receives', function (Blueprint $table) {
            $table->date('received_date')->nullable(false)->change();
            $table->dropColumn(['vehicle_number', 'payment_status']);
        });
    }
};
