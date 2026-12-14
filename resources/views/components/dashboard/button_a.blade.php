@props([
    'href',
    'padding' => 'px-4 py-2',
    'text' => 'text-sm',
    'color' => 'bg-indigo-600 hover:bg-indigo-700',
])
<a
    href="{{ $href }}"
    {{ $attributes->merge([
        'class' => "inline-flex items-center justify-center
                    bg-indigo-600 hover:bg-indigo-700
                    text-white text-sm rounded-md no-underline
                    {$color} {$padding} {$text}",
    ]) }}
>
    {{ $slot }}
</a>

