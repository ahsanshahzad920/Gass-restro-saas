<?php

declare(strict_types=1);

namespace App\Support\Reports;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\LoyaltyGift;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyPromotion;
use App\Models\LoyaltyReward;
use App\Models\LoyaltyTier;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Support\Branches\LocalTime;
use Illuminate\Database\Eloquent\Collection;

/** Loyalty reports. Members are customers who have earned points at least once. */
final class LoyaltyReports
{
    /** @return Collection<int, LoyaltyTransaction> */
    private static function txns(ReportFilters $f): Collection
    {
        return LoyaltyTransaction::query()->whereBetween('created_at', $f->between())->get();
    }

    /** @return Collection<int, Customer> */
    private static function members(): Collection
    {
        return Customer::query()->where('lifetime_points', '>', 0)->get();
    }

    private static function rate(int $part, int $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }

    /** @return list<Report> */
    public static function all(): array
    {
        $g = 'loyalty';
        $m = 'growth';
        $tierName = fn (?int $id): string => $id ? (string) LoyaltyTier::query()->whereKey($id)->value('name') : __('No tier');

        return [
            new Report('l_summary', $g, __('Program summary'), ['program' => [__('Program'), 'text'], 'members' => [__('Members'), 'number'], 'earned' => [__('Earned'), 'number'], 'redeemed' => [__('Redeemed'), 'number'], 'expired' => [__('Expired'), 'number'], 'balance' => [__('Points outstanding'), 'number']],
                fn (ReportFilters $f): array => LoyaltyProgram::query()->get()->map(function ($p) use ($f) {
                    $t = self::txns($f)->where('loyalty_program_id', $p->id);

                    return ['program' => $p->name, 'members' => self::members()->count(), 'earned' => (int) $t->where('type', 'earn')->sum('points'), 'redeemed' => (int) -$t->where('type', 'redeem')->sum('points'),
                        'expired' => (int) -$t->where('type', 'expire')->sum('points'), 'balance' => (int) Customer::query()->sum('points_balance')];
                })->all(), null, $m),
            new Report('l_points', $g, __('Points earned, redeemed and expired'), ['day' => [__('Day'), 'text'], 'earned' => [__('Earned'), 'number'], 'redeemed' => [__('Redeemed'), 'number'], 'expired' => [__('Expired'), 'number'], 'adjusted' => [__('Adjusted'), 'number']],
                fn (ReportFilters $f): array => self::txns($f)->groupBy(fn ($t) => $t->created_at->toDateString())->map(fn ($t, $d) => ['day' => $d, 'earned' => (int) $t->where('type', 'earn')->sum('points'),
                    'redeemed' => (int) -$t->where('type', 'redeem')->sum('points'), 'expired' => (int) -$t->where('type', 'expire')->sum('points'), 'adjusted' => (int) $t->where('type', 'adjust')->sum('points')])->sortKeys()->values()->all(),
                Report::bars('day', 'earned', 'Earned'), $m),
            new Report('l_balance', $g, __('Points balance'), ['name' => [__('Customer'), 'text'], 'balance' => [__('Balance'), 'number'], 'lifetime' => [__('Lifetime'), 'number'], 'tier' => [__('Tier'), 'text']],
                fn (): array => self::members()->sortByDesc('points_balance')->map(fn ($c) => ['name' => $c->name, 'balance' => (int) $c->points_balance, 'lifetime' => (int) $c->lifetime_points, 'tier' => $tierName($c->loyalty_tier_id)])->values()->all(), null, $m),
            new Report('l_redemption_rate', $g, __('Redemption rate'), ['earned' => [__('Earned'), 'number'], 'redeemed' => [__('Redeemed'), 'number'], 'rate' => [__('Redemption rate'), 'percent']],
                fn (ReportFilters $f): array => [['earned' => $e = (int) self::txns($f)->where('type', 'earn')->sum('points'), 'redeemed' => $r = (int) -self::txns($f)->where('type', 'redeem')->sum('points'), 'rate' => self::rate($r, $e)]], null, $m),
            new Report('l_lifecycle', $g, __('Points lifecycle'), ['day' => [__('Day'), 'text'], 'earned' => [__('Earned'), 'number'], 'spent' => [__('Spent or expired'), 'number'], 'outstanding' => [__('Outstanding after'), 'number']],
                function (ReportFilters $f): array {
                    $running = (int) LoyaltyTransaction::query()->where('created_at', '<', $f->from->startOfDay())->sum('points');
                    $byDay = self::txns($f)->groupBy(fn ($t) => $t->created_at->toDateString());
                    $rows = [];
                    foreach ($f->days() as $d) {
                        $t = $byDay->get($d, collect());
                        $running += (int) $t->sum('points');
                        $rows[] = ['day' => $d, 'earned' => (int) $t->where('points', '>', 0)->sum('points'), 'spent' => (int) -$t->where('points', '<', 0)->sum('points'), 'outstanding' => $running];
                    }

                    return $rows;
                }, Report::bars('day', 'outstanding', 'Outstanding'), $m),
            new Report('l_last_activity', $g, __('Last activity'), ['name' => [__('Customer'), 'text'], 'last' => [__('Last points activity'), 'text'], 'balance' => [__('Balance'), 'number']],
                fn (): array => self::members()->map(fn ($c) => ['name' => $c->name, 'last' => (string) LoyaltyTransaction::query()->where('customer_id', $c->id)->max('created_at'), 'balance' => (int) $c->points_balance])
                    ->sortByDesc('last')->values()->all(), null, $m),
            new Report('l_inactive', $g, __('Inactive members'), ['name' => [__('Customer'), 'text'], 'last' => [__('Last activity'), 'text'], 'balance' => [__('Unused points'), 'number']],
                fn (ReportFilters $f): array => self::members()->filter(fn ($c) => ! LoyaltyTransaction::query()->where('customer_id', $c->id)->where('created_at', '>=', $f->until->subDays(60))->exists())
                    ->map(fn ($c) => ['name' => $c->name, 'last' => (string) LoyaltyTransaction::query()->where('customer_id', $c->id)->max('created_at'), 'balance' => (int) $c->points_balance])->values()->all(), null, $m),
            new Report('l_no_redemptions', $g, __('Members with no redemptions'), ['name' => [__('Customer'), 'text'], 'balance' => [__('Balance'), 'number'], 'lifetime' => [__('Lifetime'), 'number']],
                fn (): array => self::members()->filter(fn ($c) => ! LoyaltyTransaction::query()->where('customer_id', $c->id)->where('type', 'redeem')->exists())
                    ->map(fn ($c) => ['name' => $c->name, 'balance' => (int) $c->points_balance, 'lifetime' => (int) $c->lifetime_points])->values()->all(), null, $m),
            new Report('l_top_customers', $g, __('Top customers by points'), ['name' => [__('Customer'), 'text'], 'lifetime' => [__('Lifetime points'), 'number'], 'tier' => [__('Tier'), 'text'], 'spent' => [__('Spent'), 'money']],
                fn (): array => self::members()->sortByDesc('lifetime_points')->take(50)->map(fn ($c) => ['name' => $c->name, 'lifetime' => (int) $c->lifetime_points, 'tier' => $tierName($c->loyalty_tier_id), 'spent' => (int) $c->total_spent_minor])->values()->all(), null, $m),
            new Report('l_by_tier', $g, __('Customers by tier'), ['tier' => [__('Tier'), 'text'], 'members' => [__('Members'), 'number'], 'points' => [__('Points outstanding'), 'number']],
                fn (): array => self::members()->groupBy(fn ($c) => $tierName($c->loyalty_tier_id))->map(fn ($c, $t) => ['tier' => $t, 'members' => $c->count(), 'points' => (int) $c->sum('points_balance')])->values()->all(), null, $m),
            new Report('l_tier_redemption', $g, __('Redemption rate per tier'), ['tier' => [__('Tier'), 'text'], 'earned' => [__('Earned'), 'number'], 'redeemed' => [__('Redeemed'), 'number'], 'rate' => [__('Rate'), 'percent']],
                fn (ReportFilters $f): array => self::members()->groupBy(fn ($c) => $tierName($c->loyalty_tier_id))->map(function ($c, $t) use ($f) {
                    $tx = self::txns($f)->whereIn('customer_id', $c->modelKeys());

                    return ['tier' => $t, 'earned' => $e = (int) $tx->where('type', 'earn')->sum('points'), 'redeemed' => $r = (int) -$tx->where('type', 'redeem')->sum('points'), 'rate' => self::rate($r, $e)];
                })->values()->all(), null, $m),
            new Report('l_rewards', $g, __('Rewards: most, least and never redeemed'), ['name' => [__('Reward'), 'text'], 'type' => [__('Type'), 'text'], 'tier' => [__('Tier'), 'text'], 'program' => [__('Program'), 'text'], 'redeemed' => [__('Redeemed'), 'number'], 'points' => [__('Points spent'), 'number']],
                fn (ReportFilters $f): array => LoyaltyReward::query()->with(['minTier', 'program'])->get()->map(function ($r) use ($f) {
                    $gifts = LoyaltyGift::query()->where('loyalty_reward_id', $r->id)->whereBetween('created_at', $f->between());

                    return ['name' => $r->name, 'type' => __(ucfirst(str_replace('_', ' ', $r->type))), 'tier' => $r->minTier->name ?? __('Everyone'), 'program' => $r->program?->name, 'redeemed' => (clone $gifts)->count(), 'points' => (int) (clone $gifts)->sum('points_spent')];
                })->sortByDesc('redeemed')->values()->all(), Report::bars('name', 'redeemed', 'Redeemed', false, 12), $m),
            new Report('l_rewards_by_type', $g, __('Rewards by type'), ['type' => [__('Type'), 'text'], 'rewards' => [__('Rewards'), 'number'], 'redeemed' => [__('Redeemed'), 'number']],
                fn (ReportFilters $f): array => LoyaltyReward::query()->get()->groupBy('type')->map(fn ($r, $t) => ['type' => __(ucfirst(str_replace('_', ' ', (string) $t))), 'rewards' => $r->count(),
                    'redeemed' => LoyaltyGift::query()->whereIn('loyalty_reward_id', $r->modelKeys())->whereBetween('created_at', $f->between())->count()])->values()->all(), null, $m),
            new Report('l_rewards_by_tier', $g, __('Rewards by tier and program'), ['program' => [__('Program'), 'text'], 'tier' => [__('Tier'), 'text'], 'rewards' => [__('Rewards'), 'number'], 'redeemed' => [__('Redeemed'), 'number']],
                fn (ReportFilters $f): array => LoyaltyReward::query()->with(['minTier', 'program'])->get()->groupBy(fn ($r) => $r->program?->name.'|'.($r->minTier->name ?? __('Everyone')))
                    ->map(fn ($r, $k) => ['program' => explode('|', (string) $k)[0], 'tier' => explode('|', (string) $k)[1] ?? '', 'rewards' => $r->count(),
                        'redeemed' => LoyaltyGift::query()->whereIn('loyalty_reward_id', $r->modelKeys())->whereBetween('created_at', $f->between())->count()])->values()->all(), null, $m),
            new Report('l_gifts', $g, __('Gifts available, used and expired'), ['status' => [__('Status'), 'text'], 'gifts' => [__('Gifts'), 'number'], 'points' => [__('Points spent'), 'number']],
                fn (ReportFilters $f): array => LoyaltyGift::query()->whereBetween('created_at', $f->between())->get()->groupBy('status')
                    ->map(fn ($g, $s) => ['status' => __(ucfirst((string) $s)), 'gifts' => $g->count(), 'points' => (int) $g->sum('points_spent')])->values()->all(), null, $m),
            new Report('l_gift_usage', $g, __('Gift usage rate'), ['customer' => [__('Customer'), 'text'], 'gifts' => [__('Gifts'), 'number'], 'used' => [__('Used'), 'number'], 'unused' => [__('Unused'), 'number'], 'rate' => [__('Usage rate'), 'percent']],
                fn (ReportFilters $f): array => LoyaltyGift::query()->with('customer')->whereBetween('created_at', $f->between())->get()->groupBy('customer_id')
                    ->map(fn ($g) => ['customer' => $g->first()->customer?->name, 'gifts' => $g->count(), 'used' => $g->where('status', 'used')->count(), 'unused' => $g->where('status', 'available')->count(), 'rate' => self::rate($g->where('status', 'used')->count(), $g->count())])->values()->all(), null, $m),
            new Report('l_redemptions', $g, __('Redemptions by status and program'), ['program' => [__('Program'), 'text'], 'status' => [__('Status'), 'text'], 'count' => [__('Redemptions'), 'number'], 'average' => [__('Average points'), 'number']],
                fn (ReportFilters $f): array => LoyaltyGift::query()->with('reward.program')->whereBetween('created_at', $f->between())->get()->groupBy(fn ($g) => $g->reward?->program?->name.'|'.$g->status)
                    ->map(fn ($g, $k) => ['program' => explode('|', (string) $k)[0], 'status' => __(ucfirst(explode('|', (string) $k)[1] ?? '')), 'count' => $g->count(), 'average' => (int) round((float) $g->avg('points_spent'))])->values()->all(), null, $m),
            new Report('l_promotions', $g, __('Promotions usage and impact'), ['name' => [__('Promotion'), 'text'], 'type' => [__('Type'), 'text'], 'active' => [__('Active'), 'text'], 'period' => [__('Runs'), 'text'], 'orders' => [__('Orders earning while it ran'), 'number'], 'points' => [__('Points earned while it ran'), 'number']],
                fn (ReportFilters $f): array => LoyaltyPromotion::query()->get()->map(function ($p) use ($f) {
                    $from = max($f->from->startOfDay(), $p->starts_at ?? $f->from->startOfDay());
                    $until = min($f->until->endOfDay(), $p->ends_at ?? $f->until->endOfDay());
                    $earn = LoyaltyTransaction::query()->where('type', 'earn')->whereBetween('created_at', [$from, $until]);

                    return ['name' => $p->name, 'type' => __(ucfirst(str_replace('_', ' ', $p->type))), 'active' => $p->is_active ? __('Yes') : __('No'),
                        'period' => (LocalTime::of($p->starts_at)?->format('d M') ?? '…').' – '.(LocalTime::of($p->ends_at)?->format('d M') ?? '…'), 'orders' => $p->is_active ? (clone $earn)->count() : 0, 'points' => $p->is_active ? (int) (clone $earn)->sum('points') : 0];
                })->all(), null, $m),
            new Report('l_aov', $g, __('Order value: loyalty vs other customers'), ['group' => [__('Customers'), 'text'], 'orders' => [__('Orders'), 'number'], 'revenue' => [__('Revenue'), 'money'], 'average' => [__('Average order'), 'money']],
                function (ReportFilters $f): array {
                    $members = self::members()->modelKeys();
                    $rows = [];
                    foreach ([__('Loyalty members') => fn ($q) => $q->whereIn('customer_id', $members), __('Everyone else') => fn ($q) => $q->where(fn ($w) => $w->whereNull('customer_id')->orWhereNotIn('customer_id', $members ?: [0]))] as $label => $scope) {
                        $q = $scope($f->orders());
                        $n = (clone $q)->count();
                        $rows[] = ['group' => $label, 'orders' => $n, 'revenue' => $sum = (int) (clone $q)->sum('total_minor'), 'average' => $n ? intdiv($sum, $n) : 0];
                    }

                    return $rows;
                }, null, $m),
            new Report('l_before_after', $g, __('Revenue before and after joining'), ['name' => [__('Customer'), 'text'], 'joined' => [__('Joined'), 'text'], 'before' => [__('Spent before'), 'money'], 'after' => [__('Spent after'), 'money']],
                fn (): array => self::members()->map(function ($c) {
                    $joined = LoyaltyTransaction::query()->where('customer_id', $c->id)->min('created_at');
                    $orders = Order::query()->where('customer_id', $c->id)->where('status', OrderStatus::Completed);

                    return ['name' => $c->name, 'joined' => substr((string) $joined, 0, 10), 'before' => (int) (clone $orders)->where('placed_at', '<', $joined)->sum('total_minor'), 'after' => (int) (clone $orders)->where('placed_at', '>=', $joined)->sum('total_minor')];
                })->values()->all(), null, $m),
            new Report('l_free_items', $g, __('Free items cost'), ['reward' => [__('Reward'), 'text'], 'used' => [__('Used'), 'number'], 'cost' => [__('Food cost'), 'money'], 'value' => [__('Menu value'), 'money']],
                fn (ReportFilters $f): array => LoyaltyGift::query()->with('reward.menuItem')->where('status', 'used')->whereBetween('used_at', $f->between())->get()
                    ->filter(fn ($g) => $g->reward?->type === 'free_item')->groupBy('loyalty_reward_id')
                    ->map(fn ($g) => ['reward' => $g->first()->reward?->name, 'used' => $g->count(), 'cost' => $g->count() * (int) ($g->first()->reward?->menuItem->cost_minor ?? 0), 'value' => $g->count() * (int) ($g->first()->reward?->menuItem->price_minor ?? 0)])->values()->all(), null, $m),
        ];
    }
}
