<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\Request;
use App\Http\Resources\ProductResource;
use App\Http\Requests\Api\ProductIndexRequest;

class ProductController extends Controller
{
	/**
	 * @param Request $request
	 *
	 * @return array
	 */
	public function index(ProductIndexRequest $request): array
	{
		$validated = $request->validated();
		$limit = $validated['limit'] ?? 10;
		$categoryCode = $validated['categoryCode'] ?? null;

		$prodRequest = Product::with('category.parent', 'inventory')
			->where('is_active', true)
			->orderBy('id', 'desc');

		$category = null;
		if ($categoryCode) {
			$category = ProductCategory::where('code', $categoryCode)->firstOrFail();

			$prodRequest->whereIn(
				'category_id',
				$category->getDescendantIds()
			);
		}

		$products = $prodRequest->paginate($limit);

		return [
			'products' => ProductResource::collection($products->getCollection()),
			'count' => $products->total(),
			'category' => $category,
			'category_path' => $category?->getBreadcrumbs() ?? [],
		];
	}

	/**
	 * @param Product $product
	 *
	 * @return array
	 */
	public function show(Product $product): array
	{
		abort_unless($product->is_active, 404);
		$product->load('category.parent', 'inventory');
		$recommended = Product::with('category.parent', 'inventory')
			->where('is_active', true)
			->where('category_id', $product->category_id)
			->where('id', '!=', $product->id)
			->inRandomOrder()
			->limit(3)
			->get();

		$reviews = $product->reviews()->where('is_confirmed', 1);

		return [
			'product' => new ProductResource($product),
			'recommended' => ProductResource::collection($recommended),
			'reviews_count' => $reviews->count(),
			'reviews_average_rating' => round($reviews->avg('rating') ?? 0, 1),
		];
	}
}
