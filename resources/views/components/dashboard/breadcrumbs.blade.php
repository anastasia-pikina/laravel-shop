@props(['breadcrumbs' => []])

<nav aria-label="Хлебные крошки" class="my-4">
    <ol class="flex flex-wrap items-center gap-2 text-sm">
        @foreach ($breadcrumbs as $crumb)
            <li class="flex items-center gap-2">
                @unless ($loop->first)
                    <svg class="h-4 w-4 text-gray-400"
                         fill="none"
                         viewBox="0 0 24 24"
                         stroke="currentColor"
                         stroke-width="2"
                         aria-hidden="true">
                        <path stroke-linecap="round"
                              stroke-linejoin="round"
                              d="m9 18 6-6-6-6"/>
                    </svg>
                @endunless

                @if ($loop->last)
                    <span aria-current="page"
                          class="rounded-md bg-indigo-100 px-3 py-1 font-medium text-indigo-800">
                        {{ $crumb['name'] }}
                    </span>
                @else
                    <a href="{{ $crumb['url'] }}"
                       class="text-indigo-600 hover:text-indigo-800 hover:underline transition-colors">
                        {{ $crumb['name'] }}
                    </a>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
