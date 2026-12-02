<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dealer_brand', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dealer_id')->constrained('dealer_management')->cascadeOnDelete();
            $table->foreignId('brand_id')->constrained('brand_management')->cascadeOnDelete();
            $table->unique(['dealer_id', 'brand_id']);
        });

        $validBrandIds = DB::table('brand_management')->pluck('id')->flip();

        DB::table('dealer_management')
            ->whereNotNull('brand_id')
            ->orderBy('id')
            ->select(['id', 'brand_id'])
            ->get()
            ->each(function ($row) use ($validBrandIds) {
                if (! $validBrandIds->has($row->brand_id)) {
                    return;
                }

                DB::table('dealer_brand')->insert([
                    'dealer_id' => $row->id,
                    'brand_id' => $row->brand_id,
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('dealer_brand');
    }
};
