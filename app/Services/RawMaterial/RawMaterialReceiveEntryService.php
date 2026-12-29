<?php

namespace App\Services\RawMaterial;

use App\Models\RawMaterialOrderItem;
use App\Models\RawMaterialReceive;
use Illuminate\Support\Facades\DB;

/** One received entry holds one or more products. Each product is its own row, joined by receive_group_id. */
class RawMaterialReceiveEntryService
{
    /**
     * @param  array<string, mixed>  $shared  Values that are the same for every product
     * @param  list<array<string, mixed>>  $lines
     * @param  list<int>  $removedIds
     */
    public function save(array $shared, array $lines, ?RawMaterialReceive $entry = null, array $removedIds = []): void
    {
        DB::transaction(function () use ($shared, $lines, $entry, $removedIds) {
            $existing = $entry ? $entry->entryLines()->lockForUpdate()->get()->keyBy('id') : collect();
            $groupId = $entry?->receive_group_id;
            $postedIds = array_filter(array_map(fn (array $line) => (int) ($line['id'] ?? 0), $lines));

            foreach (array_diff($removedIds, $postedIds) as $id) {
                $existing->pull($id)?->delete();
            }

            foreach ($lines as $line) {
                $item = RawMaterialOrderItem::findOrFail($line['raw_material_order_item_id']);
                $attributes = $shared + [
                    'raw_material_id' => $item->raw_material_id,
                    'raw_material_order_id' => $item->raw_material_order_id,
                    'raw_material_order_item_id' => $item->id,
                    'qty' => rmQty($line['qty']),
                    'freight' => $line['freight'] ?? 0,
                ];

                $current = $existing->pull((int) ($line['id'] ?? 0));
                if ($current) {
                    $current->update($attributes);

                    continue;
                }

                $created = RawMaterialReceive::create($attributes + ['receive_group_id' => $groupId]);
                $groupId = $created->receive_group_id;
            }

            // Products not sent by the form still belong to the entry, so status and dates stay the same for all.
            $existing->each(fn (RawMaterialReceive $line) => $line->update($shared));
        });
    }

    /** @param  array<string, mixed>  $values */
    public function updateAll(RawMaterialReceive $entry, array $values): void
    {
        DB::transaction(fn () => $entry->entryLines()->lockForUpdate()->get()
            ->each(fn (RawMaterialReceive $line) => $line->update($values)));
    }

    public function delete(RawMaterialReceive $entry): void
    {
        DB::transaction(fn () => $entry->entryLines()->lockForUpdate()->get()
            ->each(fn (RawMaterialReceive $line) => $line->delete()));
    }
}
