<?php

namespace App\Observers;

use App\Models\RawMaterialReceive;
use App\Services\RawMaterialCacheService;

class RawMaterialReceiveObserver
{
    public function created(RawMaterialReceive $receive): void
    {
        if (! $receive->receive_group_id) {
            $receive->receive_group_id = $receive->id;
            RawMaterialReceive::query()->whereKey($receive->id)->toBase()->update(['receive_group_id' => $receive->id]);
        }

        if ((int) $receive->status === 1) {
            RawMaterialCacheService::applyReceive($receive);
        }

        RawMaterialCacheService::refreshItemExtraAndOrder((int) $receive->raw_material_order_item_id);
    }

    public function updated(RawMaterialReceive $receive): void
    {
        $wasReceived = (int) $receive->getOriginal('status') === 1;
        $isReceived  = (int) $receive->status === 1;
        $affectsStock = $receive->wasChanged([
            'qty',
            'freight',
            'raw_material_id',
            'raw_material_order_item_id',
            'status',
        ]);

        if ($wasReceived && $affectsStock) {
            RawMaterialCacheService::reverseReceive($this->receiveBeforeUpdate($receive));
        }

        if ($isReceived && $affectsStock) {
            RawMaterialCacheService::applyReceive($receive);
        }

        $itemIds = collect([
            $receive->raw_material_order_item_id,
            $receive->wasChanged('raw_material_order_item_id')
                ? $receive->getOriginal('raw_material_order_item_id')
                : null,
        ])->filter()->unique()->values();

        foreach ($itemIds as $itemId) {
            RawMaterialCacheService::refreshItemExtraAndOrder((int) $itemId);
        }
    }

    /** Stock was applied against the values saved before this update. */
    private function receiveBeforeUpdate(RawMaterialReceive $receive): RawMaterialReceive
    {
        $snapshot = $receive->newInstance([], true);
        $snapshot->forceFill([
            'qty'                        => $receive->getOriginal('qty'),
            'freight'                    => $receive->getOriginal('freight'),
            'raw_material_id'            => $receive->getOriginal('raw_material_id'),
            'raw_material_order_item_id' => $receive->getOriginal('raw_material_order_item_id'),
            'status'                     => $receive->getOriginal('status'),
        ]);

        return $snapshot;
    }

    public function deleted(RawMaterialReceive $receive): void
    {
        if ((int) $receive->status === 1) {
            RawMaterialCacheService::reverseReceive($receive);
        }

        RawMaterialCacheService::refreshItemExtraAndOrder((int) $receive->raw_material_order_item_id);
    }
}
