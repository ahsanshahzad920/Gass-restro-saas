<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Actions\Impersonation\StartImpersonation;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Facade;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

/**
 * Behaves like a real browser: cookies are kept per host, and every request starts with fresh
 * guards and session drivers, as a new PHP process would.
 */
final class Browser
{
    /** @var array<string, array<string, string>> */
    public array $jar = [];

    public function __construct(private readonly TestCase $test)
    {
        config(['session.driver' => 'database']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $server
     */
    public function send(string $method, string $url, array $data = [], array $server = []): TestResponse
    {
        tenancy()->end();
        Auth::forgetGuards();
        app('session')->forgetDrivers();

        // These keep the session store of the previous request.
        foreach (['session.store', 'redirect', ResponseFactory::class, StartSession::class] as $instance) {
            app()->forgetInstance($instance);
        }

        // Routes cache their controller, and Fortify controllers hold a guard.
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }

        Facade::clearResolvedInstances();

        $host = (string) parse_url($url, PHP_URL_HOST);
        $response = $this->test->call(
            $method, $url, isset($server['CONTENT_TYPE']) ? [] : $data, $this->jar[$host] ?? [], [], $server,
            isset($server['CONTENT_TYPE']) ? json_encode($data, JSON_THROW_ON_ERROR) : null,
        );

        foreach ($response->headers->getCookies() as $cookie) {
            assert($cookie instanceof Cookie);

            if ($cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() < time()) {
                unset($this->jar[$host][$cookie->getName()]);
            } else {
                $this->jar[$host][$cookie->getName()] = (string) $cookie->getValue();
            }
        }

        return $response;
    }

    public function get(string $url): TestResponse
    {
        return $this->send('GET', $url);
    }

    /** @param array<string, mixed> $data */
    /**
     * "Sign in as owner" inside this browser's session, exactly as the Platform panel action does
     * (StartImpersonation). The action's own form checks are covered by a Livewire test.
     */
    public function impersonate(User $admin, Tenant $tenant, string $reason = 'Support ticket 12'): void
    {
        $host = (string) parse_url(central(), PHP_URL_HOST);
        $name = (string) config('session.cookie');
        $value = $this->jar[$host][$name] ?? throw new \RuntimeException('Sign in first.');
        $id = CookieValuePrefix::remove(Crypt::decrypt($value, false));

        Auth::forgetGuards();
        app('session')->forgetDrivers();
        $store = app('session')->driver();
        $store->setId($id);
        $store->start();
        app()->instance('session.store', $store);
        $request = Request::create(central('admin'));
        $request->setLaravelSession($store);

        app(StartImpersonation::class)->handle($request, $admin, $tenant, $reason);
        $store->save();
        // Like the panel action's redirect: the cookie now carries the regenerated or same session id.
        $this->jar[$host][$name] = Crypt::encrypt(CookieValuePrefix::create($name, app('encrypter')->getKey()).$store->getId(), false);
    }

    public function post(string $url, array $data = []): TestResponse
    {
        return $this->send('POST', $url, $data);
    }

    public function copyCookies(string $from, string $to): void
    {
        $this->jar[$to] = $this->jar[$from];
    }
}
