<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispatch_trips', function (Blueprint $table) {
            $table->string('bill_to_name')->nullable();
            $table->string('bill_to_city')->nullable();
            $table->string('bill_to_address', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dispatch_trips', function (Blueprint $table) {
            $table->dropColumn(['bill_to_name', 'bill_to_city', 'bill_to_address']);
        });
    }
};
