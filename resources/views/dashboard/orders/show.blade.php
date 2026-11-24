@extends('dashboard.layouts.master')
@section('content')
    <h1 class="text-2xl font-bold">Заказ {{ $order->number }}</h1>
    @if($errors->any())
        <div class="mt-4 rounded bg-red-50 p-3 text-red-700">{{ $errors->first() }}</div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded bg-white p-4 shadow">
            <h2 class="text-lg font-semibold">Покупатель и товары</h2>
            <p class="mt-2">{{ $order->customer_name }} · {{ $order->customer_email }} · {{ $order->customer_phone }}</p>
            <p class="mt-2">Статус: {{ $order->statusName() }}</p>
            <form action="{{ route('dashboard.orders.status', $order) }}" method="POST" class="mt-4 space-y-2">
                @csrf @method('PUT')
                <label for="order-status" class="block font-medium">Изменить статус заказа</label>
                <select id="order-status" name="status" class="w-full rounded border-gray-300">
                    @foreach($orderStatuses as $option)
                        <option value="{{ $option['value'] }}" @selected($order->status->value === $option['value'])>{{ $option['name'] }}</option>
                    @endforeach
                </select>
                <p class="text-sm text-gray-600">«Завершён» подтверждает доставку; оплату отмечайте отдельно. «Отменён» подтверждает физический возврат выданного товара. Обратные переходы корректируют склад.</p>
                <button class="rounded bg-indigo-600 px-4 py-2 text-white">Сохранить статус</button>
            </form>
            <ul class="mt-4 divide-y">
                @foreach($order->items as $item)
                    <li class="py-2">{{ $item->name }} ({{ $item->sku }}) — {{ $item->quantity }} × {{ $item->unit_price }} ₽ = {{ $item->total }} ₽</li>
                @endforeach
            </ul>
            <p class="mt-3">Товары: {{ $order->subtotal }} ₽; доставка: {{ $order->delivery_amount }} ₽</p>
            <p class="font-bold">Итого: {{ $order->total }} ₽</p>
        </section>

        <section class="rounded bg-white p-4 shadow">
            <h2 class="text-lg font-semibold">Доставка</h2>
            <p class="mt-2">{{ $order->delivery->methodName() }} · {{ $order->delivery->statusName() }}</p>
            <p>{{ $order->delivery->recipient_name }} · {{ $order->delivery->recipient_phone }}</p>
            <p>{{ $order->delivery->address_snapshot ?: implode(', ', array_filter([$order->delivery->postal_code, $order->delivery->region, $order->delivery->city, $order->delivery->street, $order->delivery->house, $order->delivery->apartment])) }}</p>
            <form action="{{ route('dashboard.orders.delivery', $order) }}" method="POST" class="mt-4 grid gap-3 sm:grid-cols-2">
                @csrf @method('PUT')
                <label class="block">Способ доставки
                    <select name="method" class="mt-1 w-full rounded border-gray-300">
                        @foreach($deliveryMethods as $option)
                            <option value="{{ $option['value'] }}" @selected($order->delivery->method->value === $option['value'])>{{ $option['name'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">Статус доставки
                    <select name="status" class="mt-1 w-full rounded border-gray-300">
                        @foreach($deliveryStatuses as $option)
                            <option value="{{ $option['value'] }}" @selected($order->delivery->status->value === $option['value'])>{{ $option['name'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">Получатель
                    <input name="recipient_name" value="{{ old('recipient_name', $order->delivery->recipient_name) }}" class="mt-1 w-full rounded border-gray-300">
                </label>
                <label class="block">Телефон получателя
                    <input name="recipient_phone" value="{{ old('recipient_phone', $order->delivery->recipient_phone) }}" class="mt-1 w-full rounded border-gray-300">
                </label>
                <label class="block sm:col-span-2">Пункт выдачи для самовывоза
                    <select name="pickup_point_id" class="mt-1 w-full rounded border-gray-300">
                        <option value="">Выберите пункт выдачи</option>
                        @foreach($pickupPoints as $point)
                            <option value="{{ $point->id }}" @selected((int) $order->delivery->pickup_point_id === $point->id)>{{ $point->name }} — {{ $point->address }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">Индекс
                    <input name="postal_code" value="{{ old('postal_code', $order->delivery->postal_code) }}" class="mt-1 w-full rounded border-gray-300">
                </label>
                <label class="block">Регион
                    <input name="region" value="{{ old('region', $order->delivery->region) }}" class="mt-1 w-full rounded border-gray-300">
                </label>
                <label class="block">Город для курьера
                    <input name="city" value="{{ old('city', $order->delivery->city) }}" class="mt-1 w-full rounded border-gray-300">
                </label>
                <label class="block">Улица
                    <input name="street" value="{{ old('street', $order->delivery->street) }}" class="mt-1 w-full rounded border-gray-300">
                </label>
                <label class="block">Дом
                    <input name="house" value="{{ old('house', $order->delivery->house) }}" class="mt-1 w-full rounded border-gray-300">
                </label>
                <label class="block">Квартира
                    <input name="apartment" value="{{ old('apartment', $order->delivery->apartment) }}" class="mt-1 w-full rounded border-gray-300">
                </label>
                <label class="block sm:col-span-2">Стоимость доставки, ₽
                    <input name="delivery_amount" inputmode="decimal" value="{{ old('delivery_amount') }}" placeholder="По тарифу нового способа; сейчас {{ $order->delivery_amount }} ₽" class="mt-1 w-full rounded border-gray-300">
                </label>
                <p class="text-sm text-gray-600 sm:col-span-2">При смене способа пустая стоимость берётся из тарифа. Если тариф не настроен, введите сумму. Обратный этап доставки корректирует складской резерв.</p>
                <button class="rounded bg-indigo-600 px-4 py-2 text-white sm:col-span-2">Сохранить доставку</button>
            </form>
        </section>

        <section class="rounded bg-white p-4 shadow lg:col-span-2">
            <h2 class="text-lg font-semibold">Оплата</h2>
            <p class="mt-2">Способ заказа: {{ $order->paymentMethodName() }}</p>
            @if($paymentDifference)
                <p class="mt-2 font-medium text-amber-700">{{ $paymentDifference['label'] }}: {{ $paymentDifference['amount'] }} ₽</p>
            @endif
            <form action="{{ route('dashboard.orders.payment-method', $order) }}" method="POST" class="mt-4 flex flex-wrap items-end gap-2">
                @csrf @method('PUT')
                <label>Изменить способ оплаты
                    <select name="method" class="mt-1 block rounded border-gray-300">
                        @foreach($paymentMethods as $option)
                            <option value="{{ $option['value'] }}" @selected($order->payment_method->value === $option['value'])>{{ $option['name'] }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="rounded bg-indigo-600 px-4 py-2 text-white">Сохранить способ</button>
            </form>
            <p class="mt-2 text-sm text-gray-600">Смена способа сохраняет текущий статус оплаты. Новая запись платежа и заявка на возврат не создаются.</p>
            <h3 class="mt-4 font-semibold">Текущая оплата</h3>
            <p class="mt-2">{{ $payment->statusName() }} · {{ $payment->amount }} ₽</p>
            <form action="{{ route('dashboard.orders.payment.status', $order) }}" method="POST" class="mt-2 flex flex-wrap items-end gap-2">
                @csrf @method('PUT')
                <label>Изменить статус оплаты
                    <select name="status" class="mt-1 block rounded border-gray-300">
                        @foreach($paymentStatuses as $option)
                            <option value="{{ $option['value'] }}" @selected($payment->status->value === $option['value'])>{{ $option['name'] }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="rounded bg-indigo-600 px-4 py-2 text-white">Сохранить статус</button>
            </form>
            @if($paymentHistory->isNotEmpty())
                <details class="mt-4 border-t pt-4">
                    <summary class="cursor-pointer font-medium">
                        История оплаты ({{ $paymentHistory->count() }})
                        @if($pendingHistoryRefunds)
                            · Ожидают возврата: {{ $pendingHistoryRefunds }}
                        @endif
                    </summary>
                    <div class="mt-2 divide-y">
                        @foreach($paymentHistory as $change)
                            <div class="py-2 text-sm">
                                <p>{{ $change->description }}</p>
                                <p class="text-gray-500">{{ $change->created_at->format('d.m.Y H:i') }} · {{ $change->actor?->name ?? 'Система' }}</p>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
            <p class="mt-2 text-sm text-gray-600">Ручной статус «оплачено» означает подтверждение получения денег администратором. Система не выполняет списание или возврат через банк.</p>
        </section>
    </div>
@endsection
