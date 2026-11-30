<?php

namespace App\View\Components;

use Illuminate\View\View;

class ButtonLayout
{
    public function __construct(
        public string $href = '',
        public string $message = '',
    ) {}

    public function render(): View
    {
        return view('layouts.button');
    }
}
