<?php

declare(strict_types=1);

namespace App\Http\Controllers\Panel;

use App\Actions\Domains\AddCustomDomain;
use App\Http\Controllers\Controller;
use App\Jobs\CheckCustomDomain;
use App\Models\Domain;
use App\Rules\CustomHostname;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DomainController extends Controller
{
    public function index(): View
    {
        return view('panel.domains', [
            'domains' => Domain::query()->orderBy('id')->get(),
            'cname' => config('dinein.dns.cname_target'),
            'ips' => config('dinein.dns.ips'),
        ]);
    }

    public function store(Request $request, AddCustomDomain $add): RedirectResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:255', new CustomHostname]]);
        $add->handle(tenant(), $data['domain']);

        return back()->with('notice', __('Domain added. Create the DNS records below, and we will check them automatically.'));
    }

    public function check(Domain $domain): RedirectResponse
    {
        CheckCustomDomain::dispatch($domain->id);

        return back()->with('notice', __('Checking :domain. This can take a minute.', ['domain' => $domain->domain]));
    }

    public function primary(Domain $domain): RedirectResponse
    {
        abort_unless($domain->isVerified(), 422);

        DB::transaction(function () use ($domain): void {
            Domain::query()->where('is_primary', true)->update(['is_primary' => false]);
            $domain->forceFill(['is_primary' => true])->save();
        });

        return back()->with('notice', __(':domain is now your main address.', ['domain' => $domain->domain]));
    }

    public function destroy(Domain $domain): RedirectResponse
    {
        activity('domains')->performedOn($domain)->event('domain.removed')->withProperties(['domain' => $domain->domain])->log('Custom domain removed');
        $domain->delete();

        return back()->with('notice', __('Domain removed.'));
    }
}
