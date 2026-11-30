<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductCategoryRequest;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\ProductCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use RuntimeException;
use Throwable;

class ProductCategoryController extends Controller
{
    public function __construct(
        private readonly ProductCategoryService $productCategoryService,
    )
    {
    }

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
            ->withQueryString();

        return view('dashboard.categories.index', [
            'category' => $currentCategory,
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
            if (!$category->exists) {
                throw new RuntimeException(__('dashboard/categories.errors.create'));
            }
        } catch (Throwable $e) {

            return $this->backWithError($e, __('dashboard/categories.errors.create'));
        }

        $redirect = $category->parent?->getDashboardUrl()
            ?? route('dashboard.categories.index');

        return redirect($redirect)->with('global', __('dashboard/categories.success.create'));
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
    public function update(ProductCategoryRequest $request, ProductCategory $category)
    {
        $category->update($request->validated());

        return redirect()->route('dashboard.categories.index')->with('global', 'Запись успешно обновлена.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ProductCategory $category)
    {
        $category->delete();
        return redirect()->route('dashboard.categories.index')->with('global', 'Запись успешно удалена.');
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
        string    $message,
    ): RedirectResponse
    {
        report($e);

        return back()
            ->withInput()
            ->with('error', __('dashboard/common.errors.operation_failed', [
                'message' => $message,
            ]));
    }
}
