<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $category = $this->route('category');

        return [
            'name' => 'required|string|max:255',
            'code' => [
                'required',
                'string',
                'max:255',
                Rule::unique('product_categories', 'code')
                    ->ignore($category),
            ],
            'parent_category_id' => [
                'bail',
                'nullable',
                'integer',
                'exists:product_categories,id',
                Rule::notIn($category?->getDescendantIds() ?? []),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Поле "Название" обязательно для заполнения.',
            'code.required' => 'Поле "Символьный код" обязательно для заполнения.',
            'code.unique' => 'Категория с таким символьным кодом уже существует.',
            'parent_category_id.exists' => 'Выбранная родительская категория не существует.',
            'parent_category_id.not_in' => 'Нельзя выбрать саму категорию или её потомка в качестве родительской.',
        ];
    }
}
