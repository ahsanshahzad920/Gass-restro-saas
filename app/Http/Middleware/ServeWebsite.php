<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\OnlineMenu;
use App\Support\Website\Catalog;
use App\Support\Website\Website;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public website pages. Off: the visitor goes to the default online menu. On: the theme, site and
 * catalog are shared with the views, and guest pages are cached per restaurant, content version,
 * theme, language and address. Any content or theme change starts a new cache generation.
 */
final readonly class ServeWebsite
{
    private const int TTL = 600;

    public function __construct(private Website $website) {}

    public function handle(Request $request, Closure $next): Response
    {
        $site = $this->website->site();
        $previewing = $this->website->previewing();

        if (! $site->is_published && ! $previewing) {
            $menu = OnlineMenu::query()->where('is_default', true)->where('is_active', true)->value('slug');

            return redirect($menu !== null ? route('tenant.online-menu', $menu) : route('tenant.order'));
        }

        $theme = $this->website->theme($site);
        View::share(['site' => $site, 'theme' => $theme, 'website' => $this->website, 'catalog' => app(Catalog::class)]);

        $cacheable = $request->isMethod('GET') && ! $previewing && auth('customer')->guest()
            && $request->session()->get('_flash.old', []) === [] && ! $request->session()->has('errors')
            && (int) $request->session()->get('site.cart_count', 0) === 0
            && array_diff(array_keys($request->query()), ['lang']) === [];

        if (! $cacheable) {
            return $next($request);
        }

        $key = $this->website->cacheKey($theme, $request->getRequestUri(), $site);
        if (is_string($html = Cache::get($key))) {
            return response($html)->header('Content-Type', 'text/html; charset=UTF-8')->header('X-Website-Cache', 'hit');
        }

        $response = $next($request);

        if ($response->getStatusCode() === 200 && str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            Cache::put($key, (string) $response->getContent(), self::TTL);
            $response->headers->set('X-Website-Cache', 'miss');
        }

        return $response;
    }
}
