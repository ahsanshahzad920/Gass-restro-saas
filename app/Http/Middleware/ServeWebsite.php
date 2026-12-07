<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\TenantSite;
use App\Support\Modules\TenantModules;
use App\Support\Website\Catalog;
use App\Support\Website\Website;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public website pages. Module off: the visitor goes to the online order page. On: the theme, site and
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

        // Website module off: every page leads to the online order page, except the booking form, which
        // works whenever the Reservations module is on. Module on: the site is always served; an
        // unpublished one is kept out of search engines until the owner publishes it.
        $tenant = tenant();
        $on = fn (string $module): bool => $tenant instanceof Tenant && app(TenantModules::class)->enabled($tenant, $module);
        if (! $on('website') && ! $previewing) {
            if (! $request->routeIs('tenant.site.reservations')) {
                return redirect()->route('tenant.site.menu');
            }
            abort_unless($on('reservations'), 404);
        }

        $response = $this->serve($request, $next, $site, $previewing);
        if (! $site->is_published) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    private function serve(Request $request, Closure $next, TenantSite $site, bool $previewing): Response
    {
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
