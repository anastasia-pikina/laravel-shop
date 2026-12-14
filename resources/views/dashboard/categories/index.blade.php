@extends('dashboard.layouts.master')
@section('content')
    @php
        /** @var \App\Models\ProductCategory|null $currentCategory */
            $createCategoryUrl = route('dashboard.categories.create', [
                'parent_category_id' => $currentCategory?->id,
            ]);

            $createProductUrl = route('dashboard.products.create', [
                'category_id' => $currentCategory?->id,
                'return_to_category' => 1,
            ]);
    @endphp
    <div class="flex justify-between items-center">
        <h1 class="text-2xl font-bold text-gray-800">Категории</h1>
        <div class="flex gap-2">
            <x-dashboard.button_a :href="$createCategoryUrl">
                {{ __('dashboard/categories.actions.create') }}
            </x-dashboard.button_a>

            @php
                $createProductUrl = route('dashboard.products.create', [
                    'category_id' => $currentCategory?->id,
                    'return_to_category' => 1,
                ]);
            @endphp

            <x-dashboard.button_a :href="$createProductUrl">
                {{ __('dashboard/products.actions.create') }}
            </x-dashboard.button_a>
        </div>
    </div>
    @if (session('error'))
        <x-dashboard.error>
            {{ session('error') }}
        </x-dashboard.error>
    @endif
    @if(count($breadcrumbs) > 0)
        <nav aria-label="breadcrumb" class="mt-4">
            <ol class="flex items-center gap-2">
                <li>
                    <a href="{{ route('dashboard.categories.index', request()->only('per_page')) }}"
                       class="hover:text-indigo-600">
                        Корневые
                    </a>
                </li>

                @foreach($breadcrumbs as $crumb)
                    @if($loop->last)
                        <li class="text-gray-900 font-medium">
                            {{ $crumb['name'] }}
                        </li>
                    @else
                        <li>
                            <a href="{{ $crumb['url'] }}"
                               class="hover:text-indigo-600">
                                {{ $crumb['name'] }}
                            </a>
                        </li>
                    @endif
                @endforeach
            </ol>
        </nav>
    @endif

    @if($categories->count())
        <h2 class="text-lg font-semibold text-gray-800 mt-6">Подкатегории</h2>
        <div class="overflow-x-auto mt-2">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">#</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Заголовок</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Код</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Действия</th>
                </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                @foreach($categories as $category)
                    <tr>
                        <td class="px-4 py-3 whitespace-nowrap">{{ $category->id }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <a href="{{ $category->getDashboardUrl(request()->only('per_page')) }}" class="text-indigo-600 hover:underline">{{ $category->name }}</a>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">{{ $category->code }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <div class="flex items-center gap-2">
                            <x-dashboard.button_a
                                href="{{route('dashboard.categories.edit', $category)}}"
                                padding="px-3 py-1"
                                text="text-xs">
                                {{ __('dashboard/categories.actions.edit') }}
                            </x-dashboard.button_a>
                            <form action="{{ route('dashboard.categories.destroy', $category) }}" method="POST" class="inline-block">
                                @csrf @method('DELETE')
                                <x-dashboard.button
                                    href="route('dashboard.categories.edit', $category)"
                                    onclick="return confirm('{{ __('dashboard/categories.confirm.delete') }}')"
                                    padding="px-3 py-1"
                                    color="bg-red-600 hover:bg-red-700"
                                    text="text-xs"
                                >
                                    {{ __('dashboard/categories.actions.delete') }}
                                </x-dashboard.button>
                            </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $categories->links() }}</div>
    @endif
    <h2 class="text-lg font-semibold text-gray-800 mt-6">Товары</h2>
    <div class="overflow-x-auto mt-2">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
            <tr>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">#</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Заголовок</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Изображение</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Цена</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Действия</th>
            </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
            @forelse($products as $product)
                <tr>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $product->id }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $product->name }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if($product->image_url)
                            <img
                                class="my-1 max-h-[60px]"
                                src="{{ $product->image_url }}"
                                alt="{{ $product->name }}"
                            >
                        @endif
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $product->price }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        <x-dashboard.button_a
                            href="{{ route('dashboard.products.edit', $product) }}"
                            padding="px-3 py-1"
                            text="text-xs">
                            {{ __('dashboard/products.actions.edit') }}
                        </x-dashboard.button_a>
                        <form action="{{ route('dashboard.products.destroy', $product) }}" method="POST" class="inline-block">
                            @csrf @method('DELETE')
                            <input type="hidden" name="return_to_category" value="1">
                            <x-dashboard.button
                                href="route('dashboard.products.delete', $product)"
                                onclick="return confirm('{{ __('dashboard/products.confirm.delete') }}')"
                                padding="px-3 py-1"
                                color="bg-red-600 hover:bg-red-700"
                                text="text-xs"
                            >
                                {{ __('dashboard/products.actions.delete') }}
                            </x-dashboard.button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="px-4 py-3 text-center text-gray-500">Нет товаров в этой категории</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $products->links() }}</div>
@endsection
