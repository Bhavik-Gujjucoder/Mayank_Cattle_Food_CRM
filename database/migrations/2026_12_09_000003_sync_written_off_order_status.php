<?php

use App\Models\RawMaterialOrder;
use App\Services\RawMaterialCacheService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        RawMaterialOrder::query()
            ->whereHas('items', fn ($query) => $query->where('write_off_qty', '>', 0))
            ->with('items')
            ->each(function (RawMaterialOrder $order) {
                foreach ($order->items as $item) {
                    if ((int) $item->status === 3) {
                        continue;
                    }
                    RawMaterialCacheService::syncItemStatus($item);
                }
                RawMaterialCacheService::recalculateOrder($order->fresh());
            });
    }

    public function down(): void
    {
        // Status is derived from quantities. Reverting the rule is not automatic.
    }
};
