<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductReviewResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		return [
			'id' => $this->id,
			'text' => $this->text,
			'created_at' => $this->created_at,
			'rating' => $this->rating,
			'user_name' => $this->whenLoaded('user', fn () => $this->user->name),
		];
	}
}
