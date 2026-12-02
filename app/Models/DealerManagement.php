<?php

namespace App\Models;

use App\Models\BrandManagement;
use App\Models\CityManagement;
use App\Models\StateManagement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class DealerManagement extends Model
{
    protected $table = 'dealer_management';
    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(function (DealerManagement $dealer) {
            if (! $dealer->brand_id || $dealer->brands()->exists()) {
                return;
            }

            $dealer->brands()->sync([(int) $dealer->brand_id]);
        });
    }

    /**
     * Broker (User with broker role)
     */
    public function broker()
    {
        return $this->belongsTo(User::class, 'broker_id');
    }

    public function brand()
    {
        return $this->belongsTo(BrandManagement::class, 'brand_id');
    }

    public function brands()
    {
        return $this->belongsToMany(BrandManagement::class, 'dealer_brand', 'dealer_id', 'brand_id')
            ->orderBy('brand_management.id');
    }

    public function scopeForBrand(Builder $query, int $brandId): Builder
    {
        return $query->whereHas('brands', fn (Builder $brand) => $brand->whereKey($brandId));
    }

    /** @param  list<int>  $brandIds */
    public function syncBrands(array $brandIds): void
    {
        $brandIds = array_values(array_unique(array_map('intval', $brandIds)));
        $this->brands()->sync($brandIds);

        $primary = $brandIds[0] ?? null;
        if ((int) $this->brand_id !== (int) $primary) {
            $this->forceFill(['brand_id' => $primary])->saveQuietly();
        }
    }

    public function assignedBrandIds(): Collection
    {
        $ids = $this->relationLoaded('brands')
            ? $this->brands->pluck('id')
            : $this->brands()->pluck('brand_management.id');

        if ($ids->isEmpty() && $this->brand_id) {
            return collect([(int) $this->brand_id]);
        }

        return $ids->map(fn ($id) => (int) $id)->unique()->values();
    }

    public function sellsBrand(int $brandId): bool
    {
        return $this->assignedBrandIds()->contains($brandId);
    }

    public function brandLabel(): string
    {
        $names = $this->relationLoaded('brands')
            ? $this->brands->pluck('name')
            : $this->brands()->pluck('name');

        if ($names->isEmpty()) {
            return $this->brand?->name ?: '—';
        }

        return $names->implode(', ');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function city()
    {
        return $this->hasOne(CityManagement::class, 'id', 'city_id');
    }
    public function state()
    {
        return $this->hasOne(StateManagement::class, 'id', 'state_id');
    }

}
