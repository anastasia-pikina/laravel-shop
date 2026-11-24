<?php

namespace App\Http\Controllers;

use App\Models\ProductReview;
use App\Http\Resources\ProductReviewResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductReviewController extends Controller
{
	/**
	 * @param Request $request
	 *
	 * @return array
	 */
	public function index(Request $request): array
	{
		$validated = $request->validate([
			'page' => 'sometimes|integer|min:1',
			'limit' => 'sometimes|integer|min:1|max:100',
			'product_id' => 'required|integer|min:1',
		]);

		$limit = $validated['limit'] ?? 10;
		$productId = (int) $validated['product_id'];

		$reviews = ProductReview::with('user')
			->where('product_id', $productId)
			->where('is_confirmed', true)
			->orderBy('created_at', 'desc')
			->paginate($limit);

		return [
			'reviews' => ProductReviewResource::collection($reviews->getCollection()),
			'count' => $reviews->total(),
		];
	}

	/**
	 * @param Request $request
	 *
	 * @return JsonResponse
	 */
	public function store(Request $request): JsonResponse
	{
		$validated = $request->validate([
			'product_id' => [
				'required',
				'integer',
				'min:1',
				Rule::exists('products', 'id')
					->where('is_active', true),
			],
			'text' => 'required|string|max:3000',
			'rating' => 'required|integer|min:1|max:5',
		]);

		$review = ProductReview::create([
			'product_id' => $validated['product_id'],
			'user_id' => $request->user()->id,
			'text' => $validated['text'],
			'rating' => $validated['rating'],
			'is_confirmed' => false,
		]);

		$review->setRelation('user', $request->user());

		return (new ProductReviewResource($review))
			->response()
			->setStatusCode(201);
	}
}
