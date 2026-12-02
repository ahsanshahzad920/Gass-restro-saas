<?php

declare(strict_types=1);

namespace App\Support\Platform;

use Filament\Facades\Filament;

/**
 * Every permission of the Platform panel, generated from the code: each Platform Resource declares its
 * module and the abilities it uses, each Page and Widget its own key, plus the sensitive custom actions
 * below. Stored in the spatie "permissions" table as "platform.{module}.{ability}". Labels come from
 * lang/en/platform_permissions.php, so the UI never shows raw keys.
 */
final class PermissionRegistry
{
    public const string PREFIX = 'platform.';

    /** Module => matrix card (in this order). */
    public const array GROUPS = [
        'dashboard' => 'Dashboard', 'widgets' => 'Dashboard',
        'tenants' => 'Tenants',
        'plans' => 'Plans', 'plan_features' => 'Plans',
        'subscriptions' => 'Subscriptions',
        'payments' => 'Payments', 'invoices' => 'Payments',
        'coupons' => 'Coupons',
        'gateways' => 'Gateways', 'webhooks' => 'Gateways',
        'landing' => 'Website', 'faqs' => 'Website', 'testimonials' => 'Website', 'posts' => 'Website', 'pages' => 'Website', 'legal_pages' => 'Website',
        'announcements' => 'Communication', 'emails' => 'Communication', 'email_templates' => 'Communication', 'sent_emails' => 'Communication', 'contact_requests' => 'Communication',
        'settings' => 'Settings',
        'users' => 'Users & Access', 'roles' => 'Users & Access', 'permissions' => 'Users & Access', 'audit_log' => 'Users & Access',
        'reports' => 'Reports',
        'system_health' => 'System',
    ];

    /** Custom actions that are not plain CRUD. */
    public const array CUSTOM = [
        'tenants.impersonate', 'tenants.suspend', 'tenants.extend_trial', 'tenants.change_plan', 'tenants.give_comp_plan', 'tenants.export_data', 'tenants.delete',
        'subscriptions.cancel', 'subscriptions.resume', 'subscriptions.swap', 'subscriptions.sync', 'subscriptions.record_offline',
        'payments.refund', 'payments.retry', 'invoices.resend',
        'plans.sync_gateways', 'coupons.manage',
        'gateways.view_keys', 'gateways.update', 'gateways.test', 'webhooks.reprocess',
        'settings.update', 'legal_pages.publish', 'announcements.send', 'emails.send_test',
        'users.manage', 'users.reset_2fa', 'users.impersonate', 'roles.manage',
        'reports.export',
    ];

    /** Shown with a red "Sensitive" tag and confirmed before they are switched on. */
    public const array SENSITIVE = [
        'tenants.impersonate', 'tenants.suspend', 'tenants.delete', 'tenants.export_data', 'tenants.give_comp_plan',
        'payments.refund', 'gateways.view_keys', 'gateways.update', 'settings.update',
        'users.manage', 'users.reset_2fa', 'users.impersonate', 'roles.manage', 'webhooks.reprocess',
    ];

    /** @var array<string, array{key: string, module: string, ability: string, group: string, label: string, module_label: string, description: string|null, sensitive: bool, crud: bool}>|null */
    private ?array $all = null;

    /** @return array<string, array{key: string, module: string, ability: string, group: string, label: string, module_label: string, description: string|null, sensitive: bool, crud: bool}> */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $keys = [];
        $panel = Filament::getPanel('platform');

        foreach ($panel->getResources() as $resource) {
            if (method_exists($resource, 'permissionModule')) {
                foreach ($resource::permissionAbilities() as $ability) {
                    $keys[$resource::permissionModule().'.'.$ability] = true;
                }
            }
        }
        foreach ([...$panel->getPages(), ...$panel->getWidgets()] as $class) {
            if (method_exists($class, 'permissionKey') && ($key = call_user_func([$class, 'permissionKey'])) !== null) {
                $keys[$key] = true;
            }
        }
        foreach (self::CUSTOM as $key) {
            $keys[$key] = true;
        }

        $order = array_flip(array_keys(self::GROUPS));
        // Read as one array: the keys contain dots.
        $customs = (array) trans('platform_permissions.custom');
        $items = [];
        foreach (array_keys($keys) as $key) {
            [$module, $ability] = explode('.', $key, 2);
            $custom = $customs[$key] ?? null;
            $hasCustom = is_array($custom);
            $items[$key] = [
                'key' => $key,
                'module' => $module,
                'ability' => $ability,
                'group' => self::GROUPS[$module] ?? 'System',
                'module_label' => __('platform_permissions.modules.'.$module) !== 'platform_permissions.modules.'.$module ? __('platform_permissions.modules.'.$module) : str($module)->headline()->toString(),
                'label' => $hasCustom ? (string) $custom[0] : $this->abilityLabel($ability),
                'description' => $hasCustom ? ($custom[1] ?? null) : null,
                'sensitive' => in_array($key, self::SENSITIVE, true),
                'crud' => ! $hasCustom,
            ];
        }

        uasort($items, fn (array $a, array $b): int => [array_search($a['group'], array_values(array_unique(self::GROUPS)), true), $order[$a['module']] ?? 99, $a['crud'] ? 0 : 1, $a['key']]
            <=> [array_search($b['group'], array_values(array_unique(self::GROUPS)), true), $order[$b['module']] ?? 99, $b['crud'] ? 0 : 1, $b['key']]);

        return $this->all = $items;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->all());
    }

    /** "Tenants → Log in as restaurant owner" */
    public function label(string $key): string
    {
        $p = $this->all()[$key] ?? null;

        return $p === null ? $key : $p['module_label'].' → '.$p['label'];
    }

    /** @return array<string, array<string, list<array{key: string, module: string, ability: string, group: string, label: string, module_label: string, description: string|null, sensitive: bool, crud: bool}>>> group => module => permissions */
    public function grouped(): array
    {
        $out = [];
        foreach ($this->all() as $p) {
            $out[$p['group']][$p['module_label']][] = $p;
        }

        return $out;
    }

    public static function db(string $key): string
    {
        return self::PREFIX.$key;
    }

    private function abilityLabel(string $ability): string
    {
        $label = __('platform_permissions.abilities.'.$ability);

        return $label !== 'platform_permissions.abilities.'.$ability ? $label : str($ability)->headline()->toString();
    }
}
