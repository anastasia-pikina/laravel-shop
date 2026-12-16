<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\InventoryService;
use App\Http\Requests\InventoryAdjustRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Throwable;

class InventoryController extends DashboardController
{
    public function adjust(
        InventoryAdjustRequest $request,
        Product $product,
        InventoryService $inventory
    ): RedirectResponse {
        $data = $request->validated();

        try {
            $inventory->adjust($product->id, $data['delta'], $request->user()->id);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->backWithError(
                $e,
                __('inventory.errors.adjust'),
            );
        }

        return back()->with('global', __('inventory.success.adjust'));
    }
}
