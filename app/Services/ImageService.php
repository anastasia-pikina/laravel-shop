<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Illuminate\Support\Facades\URL;
use App\Enums\ImageType;
use RuntimeException;

class ImageService
{
	/**
	 * @param string $path
	 * @param int $width
	 * @param int $height
	 *
	 * @return string
	 */
	public function resize(
		string $path,
		int $width,
		int $height
	): string {
		$disk = Storage::disk(config('images.disk'));

		abort_unless($disk->exists($path), 404);

		$cachePath = $this->getCachePath(
			$path,
			$width,
			$height
		);

		if (!$disk->exists($cachePath)) {
			$image = ImageManager::usingDriver(GdDriver::class)
				->decodeBinary($disk->get($path))
				->coverDown($width, $height)
				->encodeUsingFormat(
					Format::WEBP,
					quality: config('images.quality')
				);

			if (!$disk->put($cachePath, (string) $image)) {
				throw new RuntimeException(
					'Не удалось сохранить изображение в кеш.'
				);
			}
		}

		$content = $disk->get($cachePath);

		if ($content === null) {
			throw new RuntimeException(
				'Не удалось прочитать изображение из кеша.'
			);
		}

		return $content;
	}

	/**
	 * @param ImageType $type
	 * @param string|null $filename
	 * @param int $width
	 * @param int $height
	 *
	 * @return string|null
	 */
	public function url(
		ImageType $type,
		?string $filename,
		int $width = 200,
		int $height = 200
	): ?string {
		if (!$filename) {
			return null;
		}

		$directory = $type->directory();

		if ($directory === null) {
			throw new \InvalidArgumentException(
				"Unknown image type: {$type->value}"
			);
		}

		return URL::signedRoute('image.crop', [
			'path' => $directory . $filename,
			'w' => $width,
			'h' => $height,
		]);
	}

	/**
	 * @param string $path
	 * @param int $width
	 * @param int $height
	 *
	 * @return string
	 */
	private function getCachePath(
		string $path,
		int $width,
		int $height
	): string {
		return sprintf(
			'%s/%dx%d/%s.webp',
			config('images.cache_directory'),
			$width,
			$height,
			$path
		);
	}
}
