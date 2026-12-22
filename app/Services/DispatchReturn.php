<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\DispatchManagement;
use App\Models\OrderItem;
use App\Models\WeeklyReportItem;

class DispatchReturn
{
    public function bagsForDispatch(int $dispatchId): int
    {
        if ($dispatchId < 1) {
            return 0;
        }

        return (int) CreditNote::query()->where('dispatch_id', $dispatchId)->sum('bags');
    }

    public function bagsForOrderItem(OrderItem $item, ?int $exceptDispatchId = null): int
    {
        $query = CreditNote::query()->where('order_item_id', $item->id);
        if ($exceptDispatchId) {
            $query->where('dispatch_id', '!=', $exceptDispatchId);
        }

        return (int) $query->sum('bags');
    }

    public function kgForDispatch(DispatchManagement|WeeklyReportItem $line): float
    {
        $dispatchId = $line instanceof DispatchManagement
            ? (int) $line->id
            : (int) ($line->dispatch_id ?? 0);
        $bags = $this->bagsForDispatch($dispatchId);
        $bagKg = (float) ($line->bag_kg ?? 0);
        if ($bags < 1 || $bagKg <= 0) {
            return 0.0;
        }

        return round($bags * $bagKg, 2);
    }

    public function kgForOrderItem(OrderItem $item, ?int $exceptDispatchId = null): float
    {
        $notes = CreditNote::query()
            ->where('order_item_id', $item->id)
            ->when($exceptDispatchId, fn ($query) => $query->where('dispatch_id', '!=', $exceptDispatchId))
            ->get(['dispatch_id', 'bags']);
        if ($notes->isEmpty()) {
            return 0.0;
        }

        $dispatches = DispatchManagement::query()
            ->whereIn('id', $notes->pluck('dispatch_id')->filter()->unique())
            ->get(['id', 'bag_kg', 'dispatch_kg'])
            ->keyBy('id');

        $kg = 0.0;
        foreach ($notes as $note) {
            $dispatch = $dispatches->get($note->dispatch_id);
            $bagKg = (float) ($dispatch?->bag_kg ?? 0);
            if ($bagKg > 0 && (float) ($dispatch?->dispatch_kg ?? 0) > 0) {
                $kg += (int) $note->bags * $bagKg;
            }
        }

        return round($kg, 2);
    }

    public function badge(int $returnedBags, int $dispatchedBags): string
    {
        if ($returnedBags < 1) {
            return '';
        }

        $full = $dispatchedBags > 0 && $returnedBags >= $dispatchedBags;
        $label = $full ? 'Returned' : 'Partial return';
        $class = $full ? 'bg-secondary-light text-secondary' : 'bg-warning-light text-warning';

        return '<span class="badge '.$class.'">'.$label.'</span>';
    }

    public function badgeForDispatch(DispatchManagement $dispatch): string
    {
        return $this->badge($this->bagsForDispatch((int) $dispatch->id), (int) $dispatch->no_of_bags);
    }

    public function badgeForTrip(int $tripId): string
    {
        $dispatches = DispatchManagement::query()->where('dispatch_trip_id', $tripId)->get(['id', 'no_of_bags']);
        if ($dispatches->isEmpty()) {
            return '';
        }

        $returned = 0;
        $bags = 0;
        foreach ($dispatches as $dispatch) {
            $returned += $this->bagsForDispatch((int) $dispatch->id);
            $bags += (int) $dispatch->no_of_bags;
        }

        return $this->badge($returned, $bags);
    }
}
