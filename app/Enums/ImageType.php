<?php

namespace App\Enums;

enum ImageType: string
{
	case Product = 'product';

	public function directory(): string|null
	{
		return config('images.directories.' . $this->value);
	}
}
