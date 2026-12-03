<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dealer_id')->constrained('dealer_management')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('order_management')->cascadeOnDelete();
            $table->foreignId('dispatch_trip_id')->nullable()->constrained('dispatch_trips')->nullOnDelete();
            $table->foreignId('dispatch_id')->nullable()->constrained('dispatch_management')->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedInteger('bags');
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('amount', 12, 2);
            $table->string('apply_as', 20);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('order_credit_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dealer_id')->constrained('dealer_management')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('order_management')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->decimal('amount_used', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('trip_credit_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dispatch_trip_id')->constrained('dispatch_trips')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('order_management')->cascadeOnDelete();
            $table->foreignId('order_credit_allocation_id')->constrained('order_credit_allocations')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->boolean('forced')->default(false);
            $table->timestamps();
        });

        Schema::create('dealer_credit_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dealer_id')->constrained('dealer_management')->cascadeOnDelete();
            $table->foreignId('credit_note_id')->nullable()->constrained('credit_notes')->nullOnDelete();
            $table->foreignId('order_credit_allocation_id')->nullable()->constrained('order_credit_allocations')->nullOnDelete();
            $table->foreignId('trip_credit_use_id')->nullable()->constrained('trip_credit_uses')->nullOnDelete();
            $table->string('entry_type', 20);
            $table->decimal('amount', 12, 2);
            $table->foreignId('from_order_id')->nullable()->constrained('order_management')->nullOnDelete();
            $table->foreignId('from_trip_id')->nullable()->constrained('dispatch_trips')->nullOnDelete();
            $table->foreignId('from_dispatch_id')->nullable()->constrained('dispatch_management')->nullOnDelete();
            $table->foreignId('to_order_id')->nullable()->constrained('order_management')->nullOnDelete();
            $table->foreignId('to_trip_id')->nullable()->constrained('dispatch_trips')->nullOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dealer_credit_ledger');
        Schema::dropIfExists('trip_credit_uses');
        Schema::dropIfExists('order_credit_allocations');
        Schema::dropIfExists('credit_notes');
    }
};
