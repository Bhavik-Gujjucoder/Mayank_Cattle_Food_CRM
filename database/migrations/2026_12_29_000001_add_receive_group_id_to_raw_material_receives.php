<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Products saved in one received form share this number. Older entries stay on their own. */
    public function up(): void
    {
        Schema::table('raw_material_receives', function (Blueprint $table) {
            $table->unsignedBigInteger('receive_group_id')->nullable()->after('id')->index();
        });

        DB::table('raw_material_receives')->whereNull('receive_group_id')->update(['receive_group_id' => DB::raw('id')]);
    }

    public function down(): void
    {
        Schema::table('raw_material_receives', function (Blueprint $table) {
            $table->dropIndex(['receive_group_id']);
            $table->dropColumn('receive_group_id');
        });
    }
};
