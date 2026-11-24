<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ProductCategory;
use App\Models\Product;
use App\Http\Requests\ProductRequest;
use Illuminate\Support\Facades\Storage;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use App\Enums\ImageType;

class ProductController extends Controller
{
	private const STORAGE_PATH = 'product/source/';

	/**
	 * @param Request $request
	 *
	 * @return Factory|View
	 */
	public function index(Request $request): Factory|View
	{
		$validated = $request->validate([
			'per_page' => 'sometimes|integer|min:1|max:100',
			'page' => 'sometimes|integer|min:1',
		]);

		$products = Product::latest()
			->paginate($validated['per_page'] ?? config('dashboard.per_page'))
			->withQueryString();

		return view('dashboard.products.index', [
			'products' => $products,
		]);
	}

	/**
	 * @param Request $request
	 *
	 * @return Factory|View
	 */
	public function create(Request $request): Factory|View
	{
		$categories = ProductCategory::get(['id', 'name']);
		$selectedCategoryId = $request->integer('category_id') ?: null;

		return view(
			'dashboard.products.create',
			compact('categories', 'selectedCategoryId')
		);
	}

	/**
	 * Store a newly created resource in storage.
	 */
	public function store(ProductRequest $request): RedirectResponse
	{
		$data = $request->validated();

		$data['image'] = null;

		if ($request->hasFile('image')) {
			$path = $request->file('image')
				->store(
					ImageType::Product->directory(),
					config('images.disk')
				);

			$data['image'] = basename($path);
		}

		Product::create($data);

		return redirect()->route('dashboard.products.index')->with('global', 'Запись успешно создана.');
	}

	/**
	 * Display the specified resource.
	 */
	public function show(Product $product)
	{
		//
	}

	/**
	 * Show the form for editing the specified resource.
	 */
	public function edit(Product $product)
	{
		$categories = ProductCategory::query()->select('id', 'name')->get();

		$result = view('dashboard.products.edit', compact('product'))
			->with('categories', $categories);

		return $result;
	}

	/**
	 * Update the specified resource in storage.
	 */
	public function update(ProductRequest $request, Product $product)
	{
		$image = $request->file('image');
		$isRemoveImage = $request->get('remove_image');
		$data = $request->all();

		if ($image) {
			$path = $image->store(self::STORAGE_PATH, 'public');
			$data['image'] = basename($path);
		}

		$old = $product->image;
		if ((isset($data['image']) && $old) || $isRemoveImage) {
			Storage::disk('public')->delete(self::STORAGE_PATH . $old);

			if ($isRemoveImage) {
				$data['image'] = null;
			}
		}

		$product->update($data);

		return redirect()->route('dashboard.products.index')->with('global', 'Запись успешно обновлена.');
	}

	/**
	 * Remove the specified resource from storage.
	 */
	public function destroy(Product $product)
	{
		$product->delete();

		return redirect()->route('products.index')->with('global', 'Запись успешно удалена.');
	}
}
