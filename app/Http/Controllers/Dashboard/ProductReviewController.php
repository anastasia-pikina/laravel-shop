<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use App\Models\ProductReview;
use App\Http\Requests\ProductReviewRequest;
use RuntimeException;
use Throwable;

class ProductReviewController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'per_page' => 'sometimes|integer|min:1|max:100',
            'page' => 'sometimes|integer|min:1',
        ]);

        $reviews = ProductReview::with('product.category.ancestors', 'user')
            ->latest()
            ->paginate($validated['per_page'] ?? config('dashboard.per_page'))
            ->withQueryString();

        return view('dashboard.reviews.index', compact('reviews'));
    }

    public function edit(ProductReview $review): View
    {
        return view('dashboard.reviews.edit', compact('review'));
    }

    public function update(ProductReviewRequest $request, ProductReview $review): RedirectResponse
    {
        try {
            if (! $review->update($request->validated())) {
                throw new RuntimeException(__('dashboard/reviews.errors.update'));
            }
        } catch (Throwable $e) {
            return $this->backWithError($e, __('dashboard/reviews.errors.update'));
        }

        return redirect()->route('dashboard.reviews.index')
            ->with('global', __('dashboard/reviews.success.update'));
    }

    public function destroy(ProductReview $review): RedirectResponse
    {
        try {
            if (! $review->delete()) {
                throw new RuntimeException(__('dashboard/reviews.errors.delete'));
            }
        } catch (Throwable $e) {
            return $this->backWithError($e, __('dashboard/reviews.errors.delete'));
        }


        return redirect()->route('dashboard.reviews.index')
            ->with('global', __('dashboard/reviews.success.delete'));
    }

    public function confirm(ProductReview $review): RedirectResponse
    {
        try {
            if (! $review->update([
                'is_confirmed' => ! $review->is_confirmed,
            ])) {
                throw new RuntimeException(__('dashboard/reviews.errors.update_status'));
            }
        } catch (Throwable $e) {
            return $this->backWithError($e, __('dashboard/reviews.errors.update_status'));
        }

        return redirect()
            ->route('dashboard.reviews.index')
            ->with('global', __('dashboard/reviews.success.update_status'));
    }

    private function backWithError(
        Throwable $e,
        string $message,
    ): RedirectResponse {
        report($e);

        return back()
            ->withInput()
            ->with('error', __('dashboard/common.errors.operation_failed', ['message' => $message]));
    }
}
