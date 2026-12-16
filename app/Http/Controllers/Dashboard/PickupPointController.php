<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Requests\PickupPointRequest;
use App\Models\PickupPoint;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class PickupPointController extends DashboardController
{
    public function index(Request $request): View
    {
        $points = PickupPoint::query()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($this->getPerPage($request))
            ->withQueryString();

        return view('dashboard.pickup-points.index', [
            'points' => $points,
        ]);
    }

    public function store(PickupPointRequest $request): RedirectResponse
    {
        try {
            $pickupPoint = PickupPoint::create($request->validated());

            if (! $pickupPoint->exists) {
                throw new RuntimeException(
                    __('dashboard/pickup_points.errors.create')
                );
            }
        } catch (Throwable $e) {
            return $this->backWithError($e, __('dashboard/pickup_points.errors.create'));
        }

        return back()->with('global', __('dashboard/pickup_points.success.create'));
    }

    public function update(PickupPointRequest $request, PickupPoint $pickupPoint): RedirectResponse
    {
        try {
            if (! $pickupPoint->update($request->validated())) {
                throw new RuntimeException(__('dashboard/pickup_points.errors.update'));
            }
        } catch (Throwable $e) {
            return $this->backWithError($e, __('dashboard/pickup_points.errors.update'));
        }

        return back()->with('global', __('dashboard/pickup_points.success.update'));
    }
}
