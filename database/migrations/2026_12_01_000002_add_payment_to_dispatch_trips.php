<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispatch_trips', function (Blueprint $table) {
            $table->unsignedTinyInteger('status')->default(0)->after('note');
            $table->decimal('partial_paid_amount', 12, 2)->nullable()->after('status');
            $table->string('late_fee_source', 20)->nullable()->after('accrued_late_fee');
        });

        if (Schema::hasTable('weekly_report_items')) {
            DB::table('weekly_report_items')
                ->whereNotNull('dispatch_trip_id')
                ->update([
                    'less_freight_per_qty' => null,
                    'accrued_late_fee' => 0,
                    'late_fee_dispatch_id' => null,
                ]);
        }

        if (Schema::hasTable('dispatch_management')) {
            DB::table('dispatch_management')
                ->whereNotNull('dispatch_trip_id')
                ->update([
                    'less_freight_per_qty' => null,
                    'accrued_late_fee' => 0,
                    'late_fee_dispatch_id' => null,
                    'partial_paid_amount' => null,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('dispatch_trips', function (Blueprint $table) {
            $table->dropColumn(['status', 'partial_paid_amount', 'late_fee_source']);
        });
    }
};
