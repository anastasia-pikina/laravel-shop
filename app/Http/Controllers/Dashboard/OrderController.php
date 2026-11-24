<?php

namespace App\Http\Controllers\Dashboard;

use App\Enums\DeliveryMethod;
use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PickupPoint;
use App\Services\AdminOrderService;
use App\Support\EnumCatalog;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LogicException;

/**
 * Manage orders from the shop dashboard.
 */
class OrderController extends Controller
{
    /**
     * @return View
     */
    public function index(): View
    {
        return view('dashboard.orders.index', ['orders' => Order::query()->latest()->paginate(20)]);
    }

    /**
     * @param Order $order
     * @param EnumCatalog $catalog
     *
     * @return View
     *
     * @throws LogicException
     */
    public function show(Order $order, EnumCatalog $catalog): View
    {
        $order->load('items', 'delivery', 'payment', 'paymentChanges.actor');
        $options = fn (array $cases) => array_map(fn ($case) => [
            'value' => $case->value,
            'name' => $catalog->nameForCase($case),
        ], $cases);
        $payment = $order->payment;
        $difference = $payment->status === PaymentStatus::Succeeded
            ? Money::toKopeks($order->total) - Money::toKopeks($payment->amount) : 0;
        $paymentHistory = $order->paymentChanges->sortByDesc('id')->values();
        $pendingHistoryRefunds = $paymentHistory->where('has_pending_refund', true)->count();

        return view('dashboard.orders.show', [
            'order' => $order,
            'payment' => $payment,
            'paymentHistory' => $paymentHistory,
            'pendingHistoryRefunds' => $pendingHistoryRefunds,
            'orderStatuses' => $options(OrderStatus::cases()),
            'deliveryStatuses' => $options(DeliveryStatus::cases()),
            'deliveryMethods' => $options(DeliveryMethod::cases()),
            'paymentMethods' => $options(PaymentMethod::cases()),
            'paymentStatuses' => $options(PaymentStatus::cases()),
            'pickupPoints' => PickupPoint::query()->where('is_active', true)->orderBy('name')->get(),
            'paymentDifference' => $difference === 0 ? null : [
                'label' => $difference > 0 ? 'Недоплата' : 'Переплата',
                'amount' => Money::fromKopeks(abs($difference)),
            ],
        ]);
    }

    /**
     * @param Request $request
     * @param Order $order
     * @param AdminOrderService $orders
     *
     * @return RedirectResponse
     *
     * @throws ValidationException
     */
    public function status(Request $request, Order $order, AdminOrderService $orders): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::enum(OrderStatus::class)]]);
        $orders->updateStatus($order, OrderStatus::from($data['status']), $request->user()->id);

        return back()->with('global', 'Статус заказа обновлён.');
    }

    /**
     * @param Request $request
     * @param Order $order
     * @param AdminOrderService $orders
     *
     * @return RedirectResponse
     *
     * @throws ValidationException
     */
    public function delivery(Request $request, Order $order, AdminOrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(DeliveryStatus::class)],
            'method' => ['sometimes', Rule::enum(DeliveryMethod::class)],
            'recipient_name' => ['sometimes', 'required', 'string', 'max:255'],
            'recipient_phone' => ['sometimes', 'required', 'string', 'max:32'],
            'pickup_point_id' => ['nullable', 'integer', 'exists:pickup_points,id'],
            'postal_code' => ['nullable', 'string', 'max:16'],
            'region' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'street' => ['nullable', 'string', 'max:255'],
            'house' => ['nullable', 'string', 'max:64'],
            'apartment' => ['nullable', 'string', 'max:64'],
            'delivery_amount' => ['nullable', 'regex:/^(0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/'],
        ]);
        $orders->updateDelivery($order, DeliveryStatus::from($data['status']), $data, $request->user()->id);

        return back()->with('global', 'Доставка обновлена.');
    }

    /**
     * @param Request $request
     * @param Order $order
     * @param AdminOrderService $orders
     *
     * @return RedirectResponse
     *
     * @throws ValidationException
     */
    public function paymentMethod(Request $request, Order $order, AdminOrderService $orders): RedirectResponse
    {
        $data = $request->validate(['method' => ['required', Rule::enum(PaymentMethod::class)]]);
        $orders->updatePaymentMethod($order, PaymentMethod::from($data['method']), $request->user()->id);

        return back()->with('global', 'Способ оплаты обновлён.');
    }

    /**
     * @param Request $request
     * @param Order $order
     * @param AdminOrderService $orders
     *
     * @return RedirectResponse
     *
     * @throws ValidationException
     */
    public function paymentStatus(Request $request, Order $order, AdminOrderService $orders): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::enum(PaymentStatus::class)]]);
        $orders->updatePaymentStatus($order, PaymentStatus::from($data['status']), $request->user()->id);

        return back()->with('global', 'Статус платежа обновлён.');
    }

    /**
     * @param Request $request
     * @param Order $order
     * @param AdminOrderService $orders
     *
     * @return RedirectResponse
     *
     * @throws ValidationException
     */
    public function cancel(Request $request, Order $order, AdminOrderService $orders): RedirectResponse
    {
        $orders->updateStatus($order, OrderStatus::Cancelled, $request->user()->id);

        return back()->with('global', 'Заказ отменён.');
    }

    /**
     * @param Request $request
     * @param Order $order
     * @param AdminOrderService $orders
     *
     * @return RedirectResponse
     *
     * @throws ValidationException
     */
    public function returned(Request $request, Order $order, AdminOrderService $orders): RedirectResponse
    {
        $orders->updateDelivery($order, DeliveryStatus::Returned, [], $request->user()->id);

        return back()->with('global', 'Товар возвращён на склад.');
    }
}
