<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    /**
     * @param  bool  $wide  a full-width working page (the certificate designer): no side menu
     *                      or profile banner; the menu opens from the navbar at every width.
     */
    public function __construct(public bool $wide = false) {}

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.app');
    }
}
