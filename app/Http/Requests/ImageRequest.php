<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class ImageRequest extends FormRequest
{
	public function authorize(): bool
	{
		return true;
	}

	public function rules(): array
	{
		return [
			'path' => [
				'bail',
				'required',
				'string',
				'max:500',
				'regex:/\A(?:[a-zA-Z0-9_-]+\/)+[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)\z/i',

				function ($attribute, $value, $fail) {
					$directories = array_map(
						fn ($directory) => rtrim($directory, '/') . '/',
						config('images.directories')
					);

					if (!Str::startsWith($value, $directories)) {
						$fail('Недопустимая директория изображения.');
					}
				},
			],

			'w' => [
				'sometimes',
				'integer',
				'min:1',
				'max:' . config('images.max_width'),
			],

			'h' => [
				'sometimes',
				'integer',
				'min:1',
				'max:' . config('images.max_height'),
			],
		];
	}
}
