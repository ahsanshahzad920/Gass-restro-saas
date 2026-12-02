<?php

declare(strict_types=1);

namespace App\Filament\Platform\Widgets;

use App\Filament\Platform\Concerns\HasPlatformPermission;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Red banner on the dashboard when no queue worker or no scheduler is running. */
class OpsBanner extends Widget
{
    use HasPlatformPermission;

    protected static ?string $permission = 'dashboard.access';

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.platform.ops-banner';

    /** On a developer machine (APP_ENV=local) the banner can be hidden for a day; never in production. */
    public function dismiss(): void
    {
        if (app()->isLocal()) {
            Cache::put('ops-banner:dismissed:'.auth()->id(), true, now()->addDay());
        }
    }

    /** @return list<string> */
    public function problems(): array
    {
        if (app()->isLocal() && Cache::has('ops-banner:dismissed:'.auth()->id())) {
            return [];
        }
        $out = [];
        $oldest = DB::table('jobs')->min('created_at');
        if ($oldest !== null && (int) $oldest < now()->subMinutes(10)->getTimestamp()) {
            $out[] = __('The queue is not being worked: :n jobs are waiting, the oldest since :t. Emails, webhooks and invoices are not being processed.', [
                'n' => number_format(DB::table('jobs')->count()), 't' => CarbonImmutable::createFromTimestamp((int) $oldest)->diffForHumans(),
            ]);
        }
        $beat = Cache::get('scheduler:heartbeat');
        if ($beat === null || CarbonImmutable::parse((string) $beat)->lt(now()->subMinutes(5))) {
            $out[] = $beat === null ? __('The scheduler has never run on this server.') : __('The scheduler last ran :t.', ['t' => CarbonImmutable::parse((string) $beat)->diffForHumans()]);
        }

        return $out;
    }
}
