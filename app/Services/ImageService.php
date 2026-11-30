<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Format;
use Illuminate\Support\Facades\URL;
use Illuminate\Http\UploadedFile;
use App\Enums\ImageType;
use RuntimeException;

class ImageService
{
	public function upload(
		ImageType $type,
		UploadedFile $file
	): string {
		$path = $file->store(
			$type->directory(),
			config('images.disk')
		);

		if ($path === false) {
			throw new RuntimeException(
				'Не удалось сохранить изображение.'
			);
		}

		return basename($path);
	}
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
	 * @param ImageType $type
	 * @param string|null $filename
	 *
	 * @return void
	 */
	public function delete(
		ImageType $type,
		?string $filename
	): void {
		if (!$filename) {
			return;
		}

		$path = $type->directory() . $filename;

		$disk = Storage::disk(config('images.disk'));

		if (!$disk->delete($path)) {
			throw new RuntimeException(
				'Не удалось удалить изображение.'
			);
		}

		$this->clearCache($type, $filename);
	}

	/**
	 * @param ImageType $type
	 * @param string $filename
	 *
	 * @return void
	 */
	public function clearCache(
		ImageType $type,
		string $filename
	): void {
		$path = $type->directory() . $filename;

		$disk = Storage::disk(config('images.disk'));

		if (!$disk->deleteDirectory($this->getCacheDirectory($path))) {
			throw new RuntimeException(
				'Не удалось удалить кеш изображения.'
			);
		}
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
			'%s/%dx%d.webp',
			$this->getCacheDirectory($path),
			$width,
			$height
		);
	}

	private function getCacheDirectory(string $path): string
	{
		return config('images.cache_directory') . '/' . $path;
	}
}
