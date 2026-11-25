<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Design\Color;
use App\Support\Design\DesignTokens;
use App\Support\Design\SiteTheme;
use App\Support\Design\TemplatePreset;
use App\Support\Media\FocalPoint;
use App\Support\Money\MoneyFormat;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class StyleguideController extends Controller
{
    public const array PAGES = ['foundations', 'components', 'menu', 'orders', 'charts'];

    public function show(Request $request, string $page = 'foundations'): View
    {
        abort_unless(in_array($page, self::PAGES, true), 404);

        return view("styleguide.{$page}", ['page' => $page] + match ($page) {
            'foundations' => ['tokens' => DesignTokens::load()],
            'menu' => $this->menu($request),
            'orders', 'charts' => ['usd' => new MoneyFormat('USD', 'en_US'), 'pkr' => new MoneyFormat('PKR', 'en_PK')],
            default => [],
        });
    }

    /** Lets the optimistic example succeed or fail on purpose. */
    public function echo(Request $request): Response
    {
        return response('', $request->boolean('fail') ? 500 : 204);
    }

    /** @return array<string, mixed> */
    private function menu(Request $request): array
    {
        $preset = is_array(config('site-presets.'.$request->query('preset', 'default'))) ? (string) $request->query('preset', 'default') : 'default';
        $pick = fn (string $name): ?string => Color::isHex('#'.$request->query($name)) ? '#'.$request->query($name) : null;
        $photo = fn (string $file, string $alt, int $width, int $x, int $y): array => ['src' => asset("images/samples/{$file}.webp"), 'alt' => $alt, 'width' => $width, 'focal' => new FocalPoint($x, $y)];

        return [
            'theme' => SiteTheme::resolve(TemplatePreset::named($preset), ['primary' => $pick('primary'), 'accent' => $pick('accent')]),
            'preset' => $preset,
            'usd' => new MoneyFormat('USD', 'en_US'),
            'aud' => new MoneyFormat('AUD', 'en_AU'),
            'pkr' => new MoneyFormat('PKR', 'en_PK'),
            'kwd' => new MoneyFormat('KWD', 'en_KW'),
            'photos' => [
                'burger' => $photo('burger', 'Cheeseburger with lettuce and fries', 960, 37, 74),
                'grill' => $photo('grill', 'Chicken fillets on a ridged grill', 960, 62, 52),
                'cake' => $photo('cake-tall', 'Chocolate cake with one slice cut', 560, 50, 82),
                'rice' => $photo('rice', 'Spiced rice with fried fish on a leaf', 900, 52, 52),
                'tiny' => $photo('salad-tiny', 'Tomato and sweetcorn salad', 140, 45, 40),
                'broken' => ['src' => asset('images/samples/missing.webp'), 'alt' => '', 'width' => 900, 'focal' => new FocalPoint],
            ],
            'extras' => [
                'Green chilli butter' => 150, 'Charred lime' => 0, 'Extra flatbread' => 250, 'Smoked aubergine relish with pomegranate and toasted walnuts' => 375,
                'Pickled red onion' => 0, 'House slaw' => 300, 'Garlic yoghurt' => 125, 'Crispy potatoes with paprika salt' => 450, 'Grilled halloumi' => 525,
                'Fried egg' => 200, 'Extra hot' => 0, 'No onion' => 0, 'Add a second half chicken' => 1450, 'Bottle of spring water' => 275,
            ],
        ];
    }
}
