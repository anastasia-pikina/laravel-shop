<?php

namespace App\Services;

use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Collection;

class ProductCategoryService
{
    public function getAllCategories(
        ?ProductCategory $excludeCategory = null,
    ): Collection {
        $query = ProductCategory::query()
            ->select('id', 'name');

        if ($excludeCategory !== null) {
            $query->whereNotIn(
                'id',
                $excludeCategory->getDescendantIds()
            );
        }

        return $query->get();
    }
}
