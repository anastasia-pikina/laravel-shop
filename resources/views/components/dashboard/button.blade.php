@props([
    'color' => 'bg-indigo-600 hover:bg-indigo-700',
    'padding' => 'px-4 py-2',
    'text' => 'text-sm'
])
<button
    {{ $attributes->merge([
        'class' => "text-white rounded-md cursor-pointer
                    {$color} {$padding} {$text}",
    ]) }}
>
    {{ $slot }}
</button>
