@extends('dashboard.layouts.master')
@section('content')
    <h1 class="text-2xl font-bold text-gray-800">{{ __('dashboard/products.edit_title') }}</h1>
    <form action="{{ route('dashboard.products.update', $product) }}" method="POST" enctype="multipart/form-data"
          class="max-w-lg mt-6 space-y-4">
        @csrf
        @method('PUT')
        @if (session('error'))
            <x-dashboard.error>
                {{ session('error') }}
            </x-dashboard.error>
        @endif
        <div>
            <label for="name" class="block text-sm font-medium text-gray-700">Название</label>
            <input type="text"
                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                   id="name" name="name" value="{{old('name', $product->name)}}">
            @error('name')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label for="image" class="block text-sm font-medium text-gray-700">
                Изображение
            </label>

            <input
                class="mt-1 block w-full text-sm text-gray-600
               file:mr-4 file:py-2 file:px-4 file:rounded-md
               file:border-0 file:bg-indigo-50 file:text-indigo-700
               hover:file:bg-indigo-100"
                type="file"
                name="image"
                id="image"
                accept="image/*"
            >

            @error('image')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
            @enderror

            <input
                type="hidden"
                name="remove_image"
                id="remove_image"
                value="{{ old('remove_image', 0) }}"
            >

            @isset($product->image_url)
                <div
                    id="image-preview"
                    @class([
                        'relative inline-block my-2',
                        'hidden' => old('remove_image'),
                    ])
                >
                    <img
                        class="max-h-40 rounded-md"
                        src="{{ $product->image_url }}"
                        alt="{{ $product->name }}"
                    >

                    <button
                        type="button"
                        id="remove-image-button"
                        class="absolute top-1 right-1 w-6 h-6
                       flex items-center justify-center
                       rounded-full bg-red-500 text-white
                       hover:bg-red-600 shadow"
                        title="Удалить изображение"
                        aria-label="Удалить изображение"
                    >
                        &times;
                    </button>
                </div>

                <div
                    id="image-removed"
                    @class([
                        'my-2 text-sm',
                        'hidden' => !old('remove_image'),
                    ])
                >
            <span class="text-gray-500">
                Изображение будет удалено.
            </span>

                    <button
                        type="button"
                        id="restore-image-button"
                        class="text-indigo-600 hover:underline"
                    >
                        Отменить
                    </button>
                </div>
            @endisset
        </div>
        <div>
            <label for="description" class="block text-sm font-medium text-gray-700">Контент</label>
            <textarea
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                id="description" name="description" rows="5">{{old('description', $product->description)}}</textarea>
            @error('description')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label for="price" class="block text-sm font-medium text-gray-700">Цена</label>
            <input type="text"
                   class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                   id="price" name="price" value="{{old('price', $product->price)}}">
            @error('price')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label for="category_id" class="block text-sm font-medium text-gray-700">Категория</label>
            <select
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                name="category_id" id="category_id">
                <option value="">не выбрано</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}"
                            @if($category->id === (int) old('category_id', $product->category_id)) selected @endif>{{ $category->name }}</option>
                @endforeach
            </select>
            @error('category_id')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <input type="hidden" name="is_active" value="0">
            <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active))>
                Активен в каталоге</label>
        </div>
        <x-dashboard.button
            type="submit"
            padding="px-4 py-2"
            color="bg-green-600 hover:bg-green-700"
            text="text-base"
        >
            {{ __('dashboard/common.actions.update') }}
        </x-dashboard.button>
        <x-dashboard.button
            type="submit"
            form="delete-review-form"
            padding="px-4 py-2"
            color="bg-red-600 hover:bg-red-700"
            text="text-base"
        >
            {{ __('dashboard/common.actions.delete') }}
        </x-dashboard.button>
    </form>
    <form id="delete-review-form"
          action="{{ route('dashboard.products.destroy', $product) }}"
          method="POST"
          onsubmit="return confirm('{{ __('dashboard/products.confirm.delete') }}')">
        @csrf
        @method('DELETE')
    </form>
    <div class="max-w-lg mt-8 rounded bg-white p-4 shadow">
        <h2 class="text-xl font-semibold">Остаток</h2>
        <p class="mt-2">Артикул: {{ $product->sku }}</p>
        <p>На складе: {{ $product->inventory?->on_hand ?? 0 }}, резерв: {{ $product->inventory?->reserved ?? 0 }}</p>
        <form action="{{ route('dashboard.inventory.adjust', $product) }}" method="POST" class="mt-4 flex gap-2">
            @csrf
            <input name="delta" type="number" required placeholder="Изменение (+/-)" class="rounded border-gray-300">
            <button class="rounded bg-indigo-600 px-4 py-2 text-white">Применить</button>
        </form>
        @error('quantity') <p class="text-red-600">{{ $message }}</p> @enderror
        @error('delta') <p class="text-red-600">{{ $message }}</p> @enderror
    </div>
    <script>
        const imageInput = document.getElementById('image');
        const removeInput = document.getElementById('remove_image');
        const preview = document.getElementById('image-preview');
        const removed = document.getElementById('image-removed');

        const removeButton = document.getElementById('remove-image-button');
        const restoreButton = document.getElementById('restore-image-button');

        function setImageRemoved(isRemoved) {
            removeInput.value = isRemoved ? '1' : '0';

            preview?.classList.toggle('hidden', isRemoved);
            removed?.classList.toggle('hidden', !isRemoved);
        }

        removeButton?.addEventListener('click', () => {
            imageInput.value = '';
            setImageRemoved(true);
        });

        restoreButton?.addEventListener('click', () => {
            setImageRemoved(false);
        });

        imageInput.addEventListener('change', () => {
            if (imageInput.files.length > 0) {
                setImageRemoved(false);
            }
        });
    </script>
@endsection
