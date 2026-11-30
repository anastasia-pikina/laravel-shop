@extends('dashboard.layouts.master')
@section('content')
    <h1 class="text-2xl font-bold text-gray-800">Редактировать запись</h1>
    <form action="{{ route('dashboard.reviews.update', $review) }}" method="POST" class="max-w-lg mt-6 space-y-4">
        @csrf
        @method('PUT')
        @if (session('error'))
            <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ session('error') }}
            </div>
        @endif
        <div>
            <label for="text" class="block text-sm font-medium text-gray-700">Отзыв</label>
            <textarea class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" id="text" name="text" resize-y>{{old('text', $review->text)}}</textarea>
            @error('text')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700" for="is_confirmed">Подтвержден</label>
            <input type="hidden" name="is_confirmed" value="0">
            <label class="inline-flex items-center mt-1">
                <input type="checkbox" id="is_confirmed" name="is_confirmed" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" value="1" @checked(old('is_confirmed', $review->is_confirmed)) />
            </label>
            @error('is_confirmed')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
        <button type="submit" class="bg-green-600 text-white px-4 py-2 rounded-md hover:bg-green-700">Обновить</button>
        <button type="submit"
                form="delete-review-form"
                class="bg-red-600 text-white px-4 py-2 hover:bg-red-700">
            Удалить отзыв
        </button>
    </form>
    <form id="delete-review-form"
          action="{{ route('dashboard.reviews.destroy', $review) }}"
          method="POST"
          onsubmit="return confirm('Вы действительно хотите удалить отзыв?')">
        @csrf
        @method('DELETE')
    </form>
@endsection
