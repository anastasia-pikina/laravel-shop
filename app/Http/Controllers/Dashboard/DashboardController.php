<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Throwable;

abstract class DashboardController extends Controller
{
    protected function backWithError(
        Throwable $e,
        string $message,
    ): RedirectResponse {
        report($e);

        return back()
            ->withInput()
            ->with('error', __('dashboard/common.errors.operation_failed', [
                'message' => $message,
            ]));
    }

    protected function getPerPage(
        Request $request,
        string $pageName = 'page',
    ): int {
        $validated = $request->validate([
            'per_page' => 'sometimes|integer|min:1|max:100',
            $pageName => 'sometimes|integer|min:1',
        ]);

        return (int) ($validated['per_page'] ?? config('dashboard.per_page'));
    }
}
