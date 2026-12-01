<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispatch_trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained('dealer_management')->nullOnDelete();
            $table->date('dispatch_date');
            $table->foreignId('weekly_report_id')->nullable()->constrained('weekly_reports')->nullOnDelete();
            $table->foreignId('transport_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('truck_number', 100)->nullable();
            $table->string('driver_contact', 20)->nullable();
            $table->text('note')->nullable();
            $table->decimal('less_freight_per_qty', 12, 2)->nullable();
            $table->decimal('accrued_late_fee', 12, 2)->default(0);
            $table->foreignId('late_fee_dispatch_id')->nullable()->constrained('dispatch_management')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['dealer_id', 'dispatch_date']);
        });

        Schema::table('weekly_report_items', function (Blueprint $table) {
            $table->foreignId('dispatch_trip_id')
                ->nullable()
                ->after('weekly_report_id')
                ->constrained('dispatch_trips')
                ->nullOnDelete();
        });

        Schema::table('dispatch_management', function (Blueprint $table) {
            $table->foreignId('dispatch_trip_id')
                ->nullable()
                ->after('id')
                ->constrained('dispatch_trips')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dispatch_management', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dispatch_trip_id');
        });

        Schema::table('weekly_report_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dispatch_trip_id');
        });

        Schema::dropIfExists('dispatch_trips');
    }
};
