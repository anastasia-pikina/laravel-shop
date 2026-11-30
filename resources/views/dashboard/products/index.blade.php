@extends('dashboard.layouts.master')
@section('content')
    <div class="flex justify-between items-center">
        <h1 class="text-2xl font-bold text-gray-800">{{ __('dashboard/products.title') }}</h1>
        <a href="{{ route('dashboard.products.create') }}" class="bg-indigo-600 text-white px-4 py-2 rounded-md !no-underline hover:bg-indigo-700">
            {{ __('dashboard/products.create') }}
        </a>
    </div>
    <div class="overflow-x-auto mt-6">
        @if (session('error'))
            <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ session('error') }}
            </div>
        @endif
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
            <tr>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">#</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Заголовок</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Изображение</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Цена</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Категория</th>
                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Действия</th>
            </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
            @foreach($products as $product)
                <tr>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $product->id }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        <a href="{{ route('dashboard.products.edit', $product) }}">{{ $product->name }}</a>
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @if($product->image_url)
                        <img class="my-1" src="{{ $product->image_url }}" alt="{{ $product->name }}">
                        @endif
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $product->price }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $product->category->name }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        <form action="{{ route('dashboard.products.destroy', $product) }}" method="POST" class="inline-block">
                            @csrf @method('DELETE')
                            <button class="bg-red-600 text-white px-3 py-1 rounded-md text-xs hover:bg-red-700" onclick="return confirm('{{__('dashboard/products.confirm.delete') }}')">
                                {{ __('dashboard/common.actions.delete') }}
                            </button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $products->links() }}</div>
@endsection
