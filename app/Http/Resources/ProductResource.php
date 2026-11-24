<?php

namespace App\Http\Resources;

use App\Services\ImageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Enums\ImageType;

class ProductResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		$inventory = $this->resource->relationLoaded('inventory')
			? $this->inventory
			: null;

		return [
			'id' => $this->id,
			'name' => $this->name,
			'category_id' => $this->category_id,
			'is_active' => $this->is_active,
			'description' => $this->description,
			'price' => $this->price,
			'image' => app(ImageService::class)->url(
				ImageType::Product,
				$this->image,
				400,
				400
			),
			'available_quantity' => max(
				0,
				($inventory?->on_hand ?? 0)
				- ($inventory?->reserved ?? 0)
			),

			'category' => $this->whenLoaded('category'),
		];
	}
}
