<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function parent(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'parent_category_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(ProductCategory::class, 'parent_category_id');
    }

    public function ancestors(): BelongsTo
    {
        return $this->parent()->with('ancestors');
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

            $category = $category->ancestors;
        }

        return array_reverse($breadcrumbs);
    }

    public function getPath(): string
    {
        return collect($this->getBreadcrumbs())
            ->pluck('code')
            ->implode('/');
    }

    public function getDashboardUrl(array $query = []): string
    {
        return route('dashboard.categories.index', [
            'path' => $this->getPath(),
            ...$query,
        ], absolute: false);
    }

    public function getDashboardBreadcrumbs(array $query = []): array
    {
        $breadcrumbs = [];
        $path = [];

        foreach ($this->getBreadcrumbs() as $crumb) {
            $path[] = $crumb['code'];

            $breadcrumbs[] = [
                'name' => $crumb['name'],
                'url' => route('dashboard.categories.index', [
                    'path' => implode('/', $path),
                    ...$query,
                ], absolute: false),
            ];
        }

        return $breadcrumbs;
    }
}
