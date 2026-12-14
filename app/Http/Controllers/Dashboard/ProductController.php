<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\ImageType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\ImageService;
use App\Services\ProductCategoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class ProductController extends Controller
{
    public function __construct(
        private readonly ImageService $imageService,
        private readonly ProductCategoryService $productCategoryService,
    ) {}

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'per_page' => 'sometimes|integer|min:1|max:100',
            'page' => 'sometimes|integer|min:1',
        ]);

        $products = Product::with('category')
            ->latest()
            ->paginate($validated['per_page'] ?? config('dashboard.per_page'))
            ->withQueryString()
            ->through(function (Product $product) {
                $product->image_url = $this->imageService->url(
                    ImageType::Product,
                    $product->image
                );

                return $product;
            });

        return view('dashboard.products.index', [
            'products' => $products,
        ]);
    }

    public function create(Request $request): View
    {
        $selectedCategoryId = $request->integer('category_id') ?: null;

        return view(
            'dashboard.products.create',
            [
                'categories' => $this->productCategoryService->getAllCategories(),
                'selectedCategoryId' => $selectedCategoryId,
                'returnToCategory' => $request->boolean('return_to_category'),
            ]
        );
    }

    /**
     * @throws Throwable
     */
    public function store(ProductRequest $request): RedirectResponse
    {
        $data = $request->validated();

        unset($data['remove_image']);

        $newImage = null;
        try {
            $newImage = $this->resolveImage($request);
            $data['image'] = $newImage;
            $product = Product::create($data);
            if (! $product->exists) {
                throw new RuntimeException(
                    __('dashboard/products.errors.create')
                );
            }
        } catch (Throwable $e) {
            $this->deleteImageSafely($newImage);

            return $this->backWithError($e, __('dashboard/products.errors.create'));
        }

        if ($request->boolean('return_to_category') && $product->category) {
            return redirect()
                ->to($product->category->getDashboardUrl())
                ->with('global', __('dashboard/products.success.create'));
        }

        return redirect()
            ->route('dashboard.products.index')
            ->with('global', __('dashboard/products.success.create'));
    }

    public function edit(Product $product): View
    {
        $product->image_url = $this->imageService->url(
            ImageType::Product,
            $product->image,
            400,
            400
        );

        return view(
            'dashboard.products.edit',
            [
                'product' => $product,
                'categories' => $this->productCategoryService->getAllCategories(),
            ]
        );
    }

    /**
     * @throws Throwable
     */
    public function update(
        ProductRequest $request,
        Product $product,
    ): RedirectResponse {
        $data = $request->validated();
        unset($data['remove_image']);

        $oldImage = $product->image;
        $newImage = null;

        try {
            $newImage = $this->resolveImage($request, $oldImage);
            $data['image'] = $newImage;
            if (! $product->update($data)) {
                throw new RuntimeException(__('dashboard/products.errors.update'));
            }
        } catch (Throwable $e) {
            if ($newImage !== null && $newImage !== $oldImage) {
                $this->deleteImageSafely($newImage);
            }

            return $this->backWithError($e, __('dashboard/products.errors.update'));
        }

        if ($oldImage !== $product->image) {
            $this->deleteImageSafely($oldImage);
        }

        return redirect()
            ->route('dashboard.products.index')
            ->with('global', __('dashboard/products.success.update'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $image = $product->image;
        $redirect = route('dashboard.products.index');

        if ($request->boolean('return_to_category') && $product->category) {
            $redirect = $product->category->getDashboardUrl();
        }

        try {
            if (! $product->delete()) {
                throw new RuntimeException(__('dashboard/products.errors.delete'));
            }
        } catch (Throwable $e) {
            return $this->backWithError($e, __('dashboard/products.errors.delete'));
        }

        $this->deleteImageSafely($image);

        return redirect($redirect)
            ->with('global', __('dashboard/products.success.delete'));
    }

    private function resolveImage(ProductRequest $request, ?string $currentImage = null): ?string
    {
        if ($request->boolean('remove_image')) {
            return null;
        }

        if ($request->hasFile('image')) {
            return $this->imageService->upload(
                ImageType::Product,
                $request->file('image')
            );
        }

        return $currentImage;
    }

    private function deleteImageSafely(?string $filename): void
    {
        if ($filename === null) {
            return;
        }

        try {
            $this->imageService->delete(
                ImageType::Product,
                $filename
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @return Collection<int, ProductCategory>
     */
    private function getCategories(): Collection
    {
        return ProductCategory::orderBy('name')->get(['id', 'name']);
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
}
