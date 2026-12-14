<div
    {{ $attributes->merge([
    'class' => "mb-4 mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700",
]) }}
>
    {{ $slot }}
</div>
