<?php

declare(strict_types=1);

namespace App\Support\Dashboard;

use App\Filament\Restaurant\Concerns\Money;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use Illuminate\Database\Eloquent\Builder;

/** Gift card analytics: cards, liability, sold and redeemed value, sales over time, mix, expiring cards. */
final class GiftCardWidgets
{
    /** @return Builder<GiftCardTransaction> */
    private static function txns(DashboardFilters $f): Builder
    {
        return GiftCardTransaction::query()->whereBetween('created_at', [$f->from->startOfDay(), $f->until->endOfDay()]);
    }

    public static function kind(GiftCardTransaction $t): string
    {
        return match (true) {
            $t->type === 'issue' => __('Purchase'),
            $t->type === 'redeem' => __('Redeem'),
            $t->type === 'adjust' && $t->amount_minor > 0 => __('Recharge'),
            $t->type === 'expire' => __('Expired'),
            default => __('Adjustment'),
        };
    }

    /** @return list<Widget> */
    public static function all(): array
    {
        $kpi = fn (string $key, string $label, string $format, callable $value, ?callable $previous = null) => new Widget($key, __($label), 'kpi',
            fn (DashboardFilters $f): array => ['value' => $value($f), 'previous' => $previous ? $previous($f->previous()) : null, 'format' => $format], 1, true);

        return [
            $kpi('cards_total', 'Total cards', 'number', fn () => GiftCard::query()->count()),
            $kpi('liability', 'Outstanding balance (liability)', 'money', fn () => (int) GiftCard::query()->where('status', 'active')->sum('balance_minor')),
            $kpi('sold_value', 'Sold value', 'money', $sold = fn (DashboardFilters $f) => (int) self::txns($f)->where('type', 'issue')->sum('amount_minor'), $sold),
            $kpi('redeemed_value', 'Redeemed value', 'money', $redeemed = fn (DashboardFilters $f) => (int) -self::txns($f)->where('type', 'redeem')->sum('amount_minor'), $redeemed),
            new Widget('gift_sales_over_time', __('Sales over time'), 'bars', function (DashboardFilters $f): array {
                $byDay = self::txns($f)->where('type', 'issue')->get()->groupBy(fn ($t) => $t->created_at?->toDateString());
                $labels = [];
                $values = [];
                for ($i = 0; $i < min($f->days(), 31); $i++) {
                    $labels[] = $f->from->addDays($i)->format('j M');
                    $values[] = (int) ($byDay->get($f->from->addDays($i)->toDateString())?->sum('amount_minor') ?? 0);
                }

                return ['labels' => $labels, 'series' => [__('Sold') => $values], 'money' => true];
            }, 2, true),
            new Widget('gift_mix', __('Transaction mix'), 'split', fn (DashboardFilters $f): array => [
                'parts' => self::txns($f)->get()->groupBy(fn ($t) => self::kind($t))->map->count()->all(),
            ], 1, true),
            new Widget('gift_latest', __('Latest transactions'), 'list', fn (DashboardFilters $f): array => [
                'rows' => GiftCardTransaction::query()->with('giftCard')->latest()->limit(8)->get()
                    ->map(fn ($t) => [$t->giftCard?->code.' · '.self::kind($t), Money::format($t->amount_minor)])->all(),
            ], 1, true),
            new Widget('gift_expiring', __('Cards expiring soon'), 'list', fn (DashboardFilters $f): array => [
                'rows' => GiftCard::query()->where('status', 'active')->where('balance_minor', '>', 0)->whereNotNull('expires_on')
                    ->whereBetween('expires_on', [now()->toDateString(), now()->addDays(60)->toDateString()])->orderBy('expires_on')->limit(10)->get()
                    ->map(fn ($c) => [$c->code.' · '.$c->expires_on?->format('j M Y'), Money::format($c->balance_minor)])->all(),
                'empty' => __('No cards expire in the next 60 days.'),
            ], 1, true),
        ];
    }
}
