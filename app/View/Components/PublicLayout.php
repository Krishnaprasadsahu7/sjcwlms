<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * The public site shell (landing page, certificate verification): the light navbar
 * and footer, with no app sidebar or profile banner.
 */
class PublicLayout extends Component
{
    /**
     * @param  string|null  $title  page title, shown before the college name
     * @param  bool  $noindex  ask search engines not to index the page
     */
    public function __construct(public ?string $title = null, public bool $noindex = false) {}

    public function render(): View
    {
        return view('layouts.public');
    }
}
