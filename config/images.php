<?php
use App\Enums\ImageType;

return [
	'disk' => 'public',

	'directories' => [
		ImageType::Product->value => 'product/source/',
	],

	'cache_directory' => 'resize_cache',

	'default_width' => 200,
	'default_height' => 200,

	'max_width' => 2000,
	'max_height' => 2000,

	'quality' => 85,

	'cache_max_age' => 86400,
];
