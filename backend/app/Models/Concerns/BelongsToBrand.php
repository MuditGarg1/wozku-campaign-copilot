<?php

namespace App\Models\Concerns;

use App\Models\Brand;
use Illuminate\Database\Eloquent\Builder;

trait BelongsToBrand
{
    /**
     * Explicitly scope a query to the given brand.
     * Always apply this scope for tenant-owned queries from external requests, AI tools, or jobs.
     */
    public function scopeForBrand(Builder $query, Brand|int $brand): Builder
    {
        $brandId = $brand instanceof Brand ? $brand->id : $brand;

        return $query->where($this->qualifyColumn('brand_id'), $brandId);
    }
}
