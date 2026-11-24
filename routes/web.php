<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ImageCropController;
use Illuminate\Support\Facades\Route;

Route::get('/image', ImageCropController::class)->name('image.crop')
	->middleware('signed');

/////////////////////////////
Route::get('/shop/pickup-points', [App\Http\Controllers\OrderController::class, 'pickupPoints']);
Route::post('/shop/orders', [App\Http\Controllers\OrderController::class, 'store'])
	->middleware('throttle:10,1');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

