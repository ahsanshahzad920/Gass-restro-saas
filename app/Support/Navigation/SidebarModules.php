<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use App\Filament\Restaurant\Pages\Billing;
use App\Models\Tenant;
use App\Support\Modules\TenantModules;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Turns the panel's live Filament navigation (groups -> items, with visibility, badges and
 * permissions already applied) into the restaurant sidebar's "rail + module panel" shape.
 *
 * Source of truth stays Filament: any new resource shows up automatically in its group, so this
 * only regroups the existing groups into modules and clusters a few long lists into accordions.
 * Nothing is matched on a translated label; the Today split and the accordions key off stable slugs.
 */
final class SidebarModules
{
    /**
     * The modules shown on the rail, in order. `feature` is the module key used to decide the
     * "Add-on" pill when a module has no visible items (plan does not grant it).
     *
     * @var array<string, array{label: string, icon: string, subtitle: string, feature: ?string, pinned?: bool}>
     */
    private const MODULES = [
        'hub' => ['label' => 'Hub', 'icon' => 'lucide-gauge', 'subtitle' => 'Overview', 'feature' => null],
        'service' => ['label' => 'Service', 'icon' => 'lucide-utensils', 'subtitle' => 'Service · Today', 'feature' => 'orders'],
        'bookings' => ['label' => 'Bookings', 'icon' => 'lucide-calendar-clock', 'subtitle' => 'Tables & reservations', 'feature' => 'reservations'],
        'menu' => ['label' => 'Menu', 'icon' => 'lucide-book-open', 'subtitle' => 'Your menu', 'feature' => 'catalog'],
        'customers' => ['label' => 'Customers', 'icon' => 'lucide-users', 'subtitle' => 'Customers & marketing', 'feature' => 'growth'],
        'inventory' => ['label' => 'Inventory', 'icon' => 'lucide-warehouse', 'subtitle' => 'Stock', 'feature' => 'inventory'],
        'hr' => ['label' => 'HR', 'icon' => 'lucide-briefcase', 'subtitle' => 'Staff & payroll', 'feature' => 'hr'],
        'finance' => ['label' => 'Finance', 'icon' => 'lucide-wallet', 'subtitle' => 'Money', 'feature' => null],
        'website' => ['label' => 'Website', 'icon' => 'lucide-globe', 'subtitle' => 'Your online presence', 'feature' => 'website'],
        'team' => ['label' => 'Team & settings', 'icon' => 'lucide-settings-2', 'subtitle' => 'Team & settings', 'feature' => null, 'pinned' => true],
    ];

    /** Filament group label => module key (for every group except Today, which is split by slug). */
    private const GROUP_MODULE = [
        'Menu' => 'menu',
        'Customers & Marketing' => 'customers',
        'Inventory' => 'inventory',
        'HR' => 'hr',
        'Finance' => 'finance',
        'Floor' => 'bookings',
        'Website' => 'website',
        'Team & Settings' => 'team',
    ];

    /**
     * The platform (/admin) rail modules, in order. `rail` is the short label shown on the rail;
     * `label` is the full name used in the tooltip and the module-panel header.
     *
     * @var array<string, array{label: string, rail: string, icon: string, subtitle: string, feature: ?string}>
     */
    private const PLATFORM_MODULES = [
        'overview' => ['label' => 'Overview', 'rail' => 'Overview', 'icon' => 'lucide-gauge', 'subtitle' => 'Platform overview', 'feature' => null],
        'restaurants' => ['label' => 'Restaurants', 'rail' => 'Tenants', 'icon' => 'lucide-store', 'subtitle' => 'Restaurants & demo requests', 'feature' => null],
        'billing' => ['label' => 'Billing', 'rail' => 'Billing', 'icon' => 'lucide-wallet', 'subtitle' => 'Plans, subscriptions & payments', 'feature' => null],
        'communication' => ['label' => 'Communication', 'rail' => 'Comms', 'icon' => 'lucide-megaphone', 'subtitle' => 'Announcements & contact', 'feature' => null],
        'website' => ['label' => 'Website', 'rail' => 'Website', 'icon' => 'lucide-globe', 'subtitle' => 'Landing & marketing', 'feature' => null],
        'reports' => ['label' => 'Reports', 'rail' => 'Reports', 'icon' => 'lucide-chart-pie', 'subtitle' => 'Revenue & growth', 'feature' => null],
        'users' => ['label' => 'Users & Access', 'rail' => 'Users', 'icon' => 'lucide-shield-check', 'subtitle' => 'Admins & roles', 'feature' => null],
        'system' => ['label' => 'System', 'rail' => 'System', 'icon' => 'lucide-server-cog', 'subtitle' => 'Settings, health & backups', 'feature' => null],
    ];

    /** Platform Filament group label => module key. Ungrouped items (the dashboard) go to Overview. */
    private const PLATFORM_GROUP_MODULE = [
        'Restaurants' => 'restaurants',
        'Billing' => 'billing',
        'Communication' => 'communication',
        'Website' => 'website',
        'Reports' => 'reports',
        'Users & Access' => 'users',
        'System' => 'system',
    ];

    /**
     * Accordion clusters per module: label, icon and the slugs (or slug prefixes ending in `/`)
     * that belong to the cluster. Items not matched stay top-level, in navigation order.
     *
     * @var array<string, array<string, array{label: string, icon: string, slugs: list<string>}>>
     */
    private const CLUSTERS = [
        'bookings' => [
            'floor' => ['label' => 'Floor', 'icon' => 'lucide-layout-grid', 'slugs' => ['floors', 'zones', 'tables', 'table-merges', 'table-blocks']],
        ],
        'customers' => [
            'loyalty' => ['label' => 'Loyalty', 'icon' => 'lucide-award', 'slugs' => ['loyalty', 'loyalty-tiers', 'loyalty-rewards', 'loyalty-gifts', 'loyalty-promotions', 'loyalty-transactions']],
            'giftcards' => ['label' => 'Gift cards', 'icon' => 'lucide-gift', 'slugs' => ['gift-cards', 'gift-card-batches', 'gift-card-transactions']],
        ],
        // The HR module has many screens; cluster them so only Dashboard and My HR stay top-level.
        'hr' => [
            'people' => ['label' => 'People', 'icon' => 'lucide-users', 'slugs' => ['hr/employees', 'hr/departments', 'hr/designations', 'hr/document-types']],
            'time' => ['label' => 'Time', 'icon' => 'lucide-clock', 'slugs' => ['hr/shifts', 'hr/shift-assignments', 'hr/attendances', 'hr/overtime-requests', 'hr/geofences', 'hr/attendance-policies', 'hr/holidays']],
            'leave' => ['label' => 'Leave', 'icon' => 'lucide-palmtree', 'slugs' => ['hr/leave-requests', 'hr/leave-balances', 'hr/leave-types', 'hr/leave-policies', 'hr/leave-approval-rules']],
            'payroll' => ['label' => 'Payroll', 'icon' => 'lucide-calculator', 'slugs' => ['hr/payroll-runs', 'hr/payroll-periods', 'hr/payslips', 'hr/payment-batches', 'hr/pay-components', 'hr/salary-structures', 'hr/salary-profiles', 'hr/tax-policies', 'hr/social-security-policies']],
            'tips' => ['label' => 'Tips', 'icon' => 'lucide-coins', 'slugs' => ['hr/gratuity-policies', 'hr/gratuity-batches']],
        ],
        'finance' => [
            'reports' => ['label' => 'Reports', 'icon' => 'lucide-chart-pie', 'slugs' => ['reports/']],
        ],
        'website' => [
            'blog' => ['label' => 'Blog', 'icon' => 'lucide-newspaper', 'slugs' => ['website/posts', 'website/post-categories']],
        ],
        'team' => [
            'members' => ['label' => 'Team', 'icon' => 'lucide-users', 'slugs' => ['staff', 'roles', 'activity', 'sign-ins']],
            'account' => ['label' => 'Account & billing', 'icon' => 'lucide-credit-card', 'slugs' => ['billing', 'online-payments']],
            'delivery' => ['label' => 'Delivery & channels', 'icon' => 'lucide-truck', 'slugs' => ['delivery-zones', 'delivery', 'delivery-apps', 'notification-settings']],
            'printing' => ['label' => 'Hardware & printing', 'icon' => 'lucide-printer', 'slugs' => ['print-agents', 'printers', 'print-queue']],
            'settings' => ['label' => 'Restaurant settings', 'icon' => 'lucide-sliders-horizontal', 'slugs' => ['settings', 'localization', 'storage', 'exports', 'backups', 'branches', 'ai-assistant-settings', 'reservation-settings', 'taxes', 'reasons']],
        ],
    ];

    /**
     * Build the ordered modules for the current panel and tenant.
     *
     * @return array{modules: list<array<string, mixed>>, activeModule: ?string}
     */
    public static function build(): array
    {
        $panel = Filament::getCurrentPanel();
        $tenant = Filament::getTenant();
        $isPlatform = $panel?->getId() === 'platform';
        $modulesDef = $isPlatform ? self::PLATFORM_MODULES : self::MODULES;
        $clustersMap = $isPlatform ? [] : self::CLUSTERS;

        // Collect raw items per module key, preserving navigation order.
        $raw = array_fill_keys(array_keys($modulesDef), []);
        $extra = []; // unknown groups => their own module so nothing is lost

        foreach (Filament::getNavigation() as $group) {
            $groupLabel = self::text($group->getLabel());

            foreach ($group->getItems() as $item) {
                $slug = self::slug($item, $panel);
                $moduleKey = self::moduleFor($groupLabel, $slug, $isPlatform);

                if (! array_key_exists($moduleKey, $raw) && ! array_key_exists($moduleKey, $extra)) {
                    $extra[$moduleKey] = ['label' => $groupLabel ?: 'More', 'icon' => 'lucide-square-dashed', 'subtitle' => '', 'feature' => null, 'items' => []];
                }

                if (array_key_exists($moduleKey, $extra)) {
                    $extra[$moduleKey]['items'][] = [$slug, $item];
                } else {
                    $raw[$moduleKey][] = [$slug, $item];
                }
            }
        }

        $modules = [];
        $activeModule = null;

        foreach ($modulesDef as $key => $def) {
            $built = self::assemble($key, $def, $raw[$key], $tenant, $clustersMap);
            if ($built === null) {
                continue;
            }
            if ($built['active']) {
                $activeModule = $key;
            }
            $modules[] = $built;
        }

        foreach ($extra as $key => $def) {
            $built = self::assemble($key, $def, $def['items'], $tenant, $clustersMap);
            if ($built === null) {
                continue;
            }
            if ($built['active']) {
                $activeModule = $key;
            }
            // Keep pinned (team) last.
            $modules[] = $built;
        }

        // Pinned modules sink to the end of the rail.
        usort($modules, fn (array $a, array $b): int => ((int) ($a['pinned'] ?? false)) <=> ((int) ($b['pinned'] ?? false)));

        return ['modules' => $modules, 'activeModule' => $activeModule ?? ($modules[0]['key'] ?? null)];
    }

    /**
     * @param  array<string, mixed>  $def
     * @param  list<array{0: string, 1: NavigationItem}>  $rawItems
     * @return array<string, mixed>|null  null => hide the module
     */
    private static function assemble(string $key, array $def, array $rawItems, ?object $tenant, array $clustersMap = []): ?array
    {
        $clusters = $clustersMap[$key] ?? [];
        $entries = []; // ordered: leaves and cluster placeholders
        $clusterPos = []; // cluster key => index in $entries
        $active = false;

        foreach ($rawItems as [$slug, $item]) {
            $view = self::itemView($item, $slug);
            $active = $active || $view['active'];

            $clusterKey = self::clusterFor($slug, $clusters);
            if ($clusterKey === null) {
                $entries[] = ['type' => 'item'] + $view;

                continue;
            }

            if (! isset($clusterPos[$clusterKey])) {
                $clusterPos[$clusterKey] = count($entries);
                $entries[] = ['type' => 'cluster', 'key' => $key.'-'.$clusterKey, 'label' => __($clusters[$clusterKey]['label']), 'icon' => $clusters[$clusterKey]['icon'], 'open' => false, 'children' => []];
            }
            $i = $clusterPos[$clusterKey];
            $entries[$i]['children'][] = $view;
            $entries[$i]['open'] = $entries[$i]['open'] || $view['active'];
        }

        if ($entries === []) {
            // No visible items: offer an upgrade entry when the plan does not grant the feature.
            $feature = $def['feature'] ?? null;
            if ($feature !== null && $tenant instanceof Tenant && ! app(TenantModules::class)->entitled($tenant, $feature)) {
                return [
                    'key' => $key, 'label' => __($def['label']), 'rail' => __($def['rail'] ?? $def['label']),
                    'icon' => $def['icon'], 'subtitle' => __($def['subtitle'] ?: ''),
                    'pinned' => $def['pinned'] ?? false, 'active' => false, 'addon' => true,
                    'addonUrl' => self::billingUrl(), 'entries' => [], 'itemCount' => 0,
                ];
            }

            return null;
        }

        return [
            'key' => $key, 'label' => __($def['label']), 'rail' => __($def['rail'] ?? $def['label']),
            'icon' => $def['icon'], 'subtitle' => __($def['subtitle'] ?: ''),
            'pinned' => $def['pinned'] ?? false, 'active' => $active, 'addon' => false, 'addonUrl' => null,
            'entries' => $entries, 'itemCount' => self::countLeaves($entries),
        ];
    }

    /** @param array<string, mixed> $view */
    private static function countLeaves(array $entries): int
    {
        $n = 0;
        foreach ($entries as $e) {
            $n += $e['type'] === 'cluster' ? count($e['children']) : 1;
        }

        return $n;
    }

    /** @return array<string, mixed> */
    private static function itemView(NavigationItem $item, string $slug): array
    {
        return [
            'label' => self::text($item->getLabel()),
            'url' => $item->getUrl(),
            'icon' => $item->getIcon(),
            'active' => $item->isActive(),
            'badge' => $item->getBadge(),
            'badgeColor' => $item->getBadgeColor(),
            'newTab' => $item->shouldOpenUrlInNewTab(),
            'slug' => $slug,
        ];
    }

    private static function moduleFor(?string $groupLabel, string $slug, bool $isPlatform = false): string
    {
        if ($isPlatform) {
            // Ungrouped platform items (the dashboard) sit under Overview; the rest map by group.
            return $groupLabel === null || $groupLabel === ''
                ? 'overview'
                : (self::PLATFORM_GROUP_MODULE[$groupLabel] ?? 'overview');
        }

        if ($groupLabel === 'Today') {
            return match (true) {
                in_array($slug, ['hub', 'getting-started'], true) => 'hub',
                in_array($slug, ['reservations', 'waitlist', 'reservation-analytics'], true) => 'bookings',
                default => 'service', // pos, kds, orders and any future Today item
            };
        }

        return self::GROUP_MODULE[$groupLabel] ?? ('group-'.\Illuminate\Support\Str::slug((string) $groupLabel));
    }

    /** @param array<string, array{label: string, icon: string, slugs: list<string>}> $clusters */
    private static function clusterFor(string $slug, array $clusters): ?string
    {
        foreach ($clusters as $key => $cluster) {
            foreach ($cluster['slugs'] as $match) {
                if (str_ends_with($match, '/') ? str_starts_with($slug, $match) : $slug === $match) {
                    return $key;
                }
            }
        }

        return null;
    }

    /** The item's path under /manage/{tenant}/, e.g. "website/posts"; "" for external links. */
    private static function slug(NavigationItem $item, object $panel): string
    {
        $url = (string) $item->getUrl();
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        if ($path === '') {
            return '';
        }

        $segments = explode('/', $path);
        $prefix = trim((string) $panel->getPath(), '/'); // "manage"
        $i = array_search($prefix, $segments, true);
        if ($i === false) {
            return '';
        }

        // Drop "manage" and the tenant slug that follows it.
        return implode('/', array_slice($segments, $i + 2));
    }

    private static function billingUrl(): ?string
    {
        try {
            return Billing::getUrl();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function text(string|Htmlable|null $value): string
    {
        return $value instanceof Htmlable ? strip_tags($value->toHtml()) : (string) $value;
    }
}
