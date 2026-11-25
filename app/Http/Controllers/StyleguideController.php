<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Design\DesignTokens;
use Illuminate\Contracts\View\View;

class StyleguideController extends Controller
{
    public function preview(): View
    {
        return view('styleguide.preview', ['tokens' => DesignTokens::load()]);
    }
}
