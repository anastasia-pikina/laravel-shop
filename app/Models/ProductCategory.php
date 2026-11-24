<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductCategory extends Model
{
    use HasFactory;
    protected $table = 'product_categories';

    protected $fillable = [
        'name',
        'code',
        'parent_category_id',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    public function parent()
    {
        return $this->belongsTo(ProductCategory::class, 'parent_category_id');
    }

    public function children()
    {
        return $this->hasMany(ProductCategory::class, 'parent_category_id');
    }

    public function getDescendantIds(): array
    {
        $ids = [$this->id];
        $queue = [$this->id];

        while (!empty($queue)) {
            $currentId = array_shift($queue);

            $childrenIds = self::where(
                'parent_category_id',
                $currentId
            )->pluck('id')->all();

            $ids = array_merge($ids, $childrenIds);
            $queue = array_merge($queue, $childrenIds);
        }

        return $ids;
    }

    public function getBreadcrumbs(): array
    {
        $breadcrumbs = [];
        $category = $this;

        while ($category) {
            $breadcrumbs[] = [
                'name' => $category->name,
                'code' => $category->code,
            ];

            $category = $category->parent;
        }

        return array_reverse($breadcrumbs);
    }
}
