<a
    {{ $attributes->merge([
        'class' => 'bg-indigo-600 text-white px-4 py-2 rounded-md !no-underline hover:bg-indigo-700',
    ]) }}
    href="{{ $href }}">
    {{ $slot }}
</a>
