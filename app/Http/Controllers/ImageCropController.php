<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use App\Http\Requests\ImageRequest;
use App\Services\ImageService;

class ImageCropController extends Controller
{
	public function __invoke(
		ImageRequest $request,
		ImageService $imageService
	): Response {
		$data = $request->validated();

		$image = $imageService->resize(
			path: $data['path'],
			width: (int) ($data['w'] ?? config('images.default_width')),
			height: (int) ($data['h'] ?? config('images.default_height'))
		);

		return response($image)
			->header('Content-Type', 'image/webp')
			->header(
				'Cache-Control',
				'public, max-age=' . config('images.cache_max_age')
			);
	}
}
