<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\ImageType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProductCategoryRequest;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\ImageService;
use App\Services\ProductCategoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use RuntimeException;
use Throwable;

class ProductCategoryController extends Controller
{
    public function __construct(
        private readonly ProductCategoryService $productCategoryService,
        private readonly ImageService $imageService,
    ) {}

    public function index(Request $request, ?string $path = null): View
    {
        $validated = $request->validate([
            'per_page' => 'sometimes|integer|min:1|max:100',
            'categories_page' => 'sometimes|integer|min:1',
            'products_page' => 'sometimes|integer|min:1',
        ]);

        $currentCategory = $this->resolveCategory($path);
        $currentCategoryId = $currentCategory?->id;

        $perPage = $validated['per_page'] ?? config('dashboard.per_page');

        $categories = ProductCategory::with('ancestors')
            ->where('parent_category_id', $currentCategoryId)
            ->latest('id')
            ->paginate($perPage, ['*'], 'categories_page')
            ->withQueryString();

        $products = Product::query()
            ->where('category_id', $currentCategoryId)
            ->latest('id')
            ->paginate($perPage, ['*'], 'products_page')
            ->withQueryString()
            ->through(function (Product $product) {
                $product->image_url = $this->imageService->url(
                    ImageType::Product,
                    $product->image,
                    100,
                    100,
                );

                return $product;
            });

        return view('dashboard.categories.index', [
            'categories' => $categories,
            'products' => $products,
            'breadcrumbs' => $currentCategory?->getDashboardBreadcrumbs(Arr::only($validated, ['per_page'])) ?? [],
            'currentCategory' => $currentCategory,
        ]);
    }

    public function create(Request $request): View
    {
        return view(
            'dashboard.categories.create',
            [
                'categories' => $this->productCategoryService->getAllCategories(),
                'parentCategoryId' => $request->integer('parent_category_id') ?: null,
            ]
        );
    }

    public function store(ProductCategoryRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $category = ProductCategory::create($data);
            if (! $category->exists) {
                throw new RuntimeException(__('dashboard/categories.errors.create'));
            }
        } catch (Throwable $e) {

            return $this->backWithError($e, __('dashboard/categories.errors.create'));
        }

        return redirect($this->getParentRedirectUrl($category))->with('global', __('dashboard/categories.success.create'));
    }

    public function edit(ProductCategory $category): View
    {
        return view('dashboard.categories.edit',
            [
                'category' => $category,
                'categories' => $this->productCategoryService->getAllCategories($category),
            ]
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ProductCategoryRequest $request, ProductCategory $category): RedirectResponse
    {
        try {
            if (! $category->update($request->validated())) {
                throw new RuntimeException(
                    __('dashboard/categories.errors.update')
                );
            }
        } catch (Throwable $e) {
            return $this->backWithError(
                $e,
                __('dashboard/categories.errors.update')
            );
        }

        return redirect($this->getParentRedirectUrl($category))
            ->with('global', __('dashboard/categories.success.update'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ProductCategory $category): RedirectResponse
    {
        if ($category->children()->exists() || $category->products()->exists()) {
            return back()->with(
                'error',
                __('dashboard/categories.errors.not_empty')
            );
        }

        $redirect = $this->getParentRedirectUrl($category);

        try {
            if (! $category->delete()) {
                throw new RuntimeException(
                    __('dashboard/categories.errors.delete')
                );
            }
        } catch (Throwable $e) {
            return $this->backWithError(
                $e,
                __('dashboard/categories.errors.delete')
            );
        }

        return redirect($redirect)
            ->with('global', __('dashboard/categories.success.delete'));
    }

    private function resolveCategory(?string $path): ?ProductCategory
    {
        if ($path === null) {
            return null;
        }

        $category = null;

        foreach (explode('/', $path) as $code) {
            $category = ProductCategory::query()
                ->where('code', $code)
                ->where('parent_category_id', $category?->id)
                ->firstOrFail();
        }

        return $category;
    }

    private function backWithError(
        Throwable $e,
        string $message,
    ): RedirectResponse {
        report($e);

        return back()
            ->withInput()
            ->with('error', __('dashboard/common.errors.operation_failed', [
                'message' => $message,
            ]));
    }

    private function getParentRedirectUrl(ProductCategory $category): string
    {
        return $category->parent?->getDashboardUrl()
            ?? route('dashboard.categories.index');
    }
}
