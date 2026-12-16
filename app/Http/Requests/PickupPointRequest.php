<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PickupPointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $pickupPoint = $this->route('pickup_point');

        return [
            'code' => [
                'required',
                'string',
                'max:255',
                Rule::unique('pickup_points', 'code')->ignore($pickupPoint),
            ],
            'name' => 'required|string|max:255',
            'address' => 'required|string|max:255',
            'is_active' => [
                $pickupPoint !== null ? 'required' : 'sometimes',
                'boolean',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Поле "Название" обязательно для заполнения.',
            'address.required' => 'Поле "Адрес" обязательно для заполнения.',
            'code.required' => 'Поле "Код" обязательно для заполнения.',
            'code.unique' => 'Точки самовывоза с таким символьным кодом уже существует.',
        ];
    }
}
