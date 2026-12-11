<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispatch_trips', function (Blueprint $table) {
            $table->string('reference', 100)->nullable()->after('driver_contact');
        });
    }

    public function down(): void
    {
        Schema::table('dispatch_trips', function (Blueprint $table) {
            $table->dropColumn('reference');
        });
    }
};
