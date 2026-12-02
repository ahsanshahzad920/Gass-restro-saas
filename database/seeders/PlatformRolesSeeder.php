<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Support\Platform\AccessManager;
use App\Support\Platform\PermissionRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * System platform roles and their starting permissions. A role's permissions are only seeded while it
 * has none, so changes made on Platform › Roles are never overwritten.
 */
class PlatformRolesSeeder extends Seeder
{
    /** @return array<string, array{string, list<string>}> role => [description, permission keys] */
    public static function matrix(): array
    {
        $keys = app(PermissionRegistry::class)->keys();
        $views = array_values(array_filter($keys, fn (string $k): bool => preg_match('/\.(view_any|view|access)$/', $k) === 1 || str_starts_with($k, 'widgets.')));
        $widgets = array_values(array_filter($keys, fn (string $k): bool => str_starts_with($k, 'widgets.')));

        return [
            'finance' => ['Billing: subscriptions, payments and refunds, coupons and reports', [
                'dashboard.access', ...$widgets, 'tenants.view_any', 'plans.view_any', 'plan_features.view_any',
                'subscriptions.view_any', 'subscriptions.cancel', 'subscriptions.resume', 'subscriptions.swap', 'subscriptions.sync', 'subscriptions.record_offline',
                'payments.view_any', 'payments.refund', 'payments.retry', 'invoices.resend',
                'coupons.view_any', 'coupons.manage', 'reports.view', 'reports.export', 'webhooks.view_any',
            ]],
            'support' => ['Restaurants, trials, announcements and the audit log', [
                'dashboard.access', 'widgets.platform_stats', 'widgets.signups_chart', 'widgets.plan_mix_chart',
                'tenants.view_any', 'tenants.impersonate', 'tenants.extend_trial',
                'subscriptions.view_any', 'payments.view_any',
                'announcements.view_any', 'announcements.create', 'announcements.update', 'announcements.send', 'audit_log.view',
                'tenants.view', 'contact_requests.view_any', 'contact_requests.update', 'sent_emails.view_any',
            ]],
            'content-editor' => ['Landing page, blog, FAQ and pages (drafts), announcement drafts', [
                'landing.view_any', 'landing.create', 'landing.update', 'faqs.view_any', 'faqs.create', 'faqs.update', 'faqs.delete',
                'testimonials.view_any', 'testimonials.create', 'testimonials.update', 'testimonials.delete',
                'posts.view_any', 'posts.create', 'posts.update', 'posts.delete', 'pages.view_any', 'pages.create', 'pages.update',
                'announcements.view_any', 'announcements.create', 'announcements.update',
            ]],
            'auditor' => ['Read-only: every list and page, reports and the audit log', [...$views, 'reports.view', 'audit_log.view', 'system_health.view']],
        ];
    }

    public function run(): void
    {
        self::apply(false);
    }

    /** $force re-applies the defaults to the system roles (used once when the defaults change). */
    public static function apply(bool $force): void
    {
        $manager = app(AccessManager::class);
        $manager->syncPermissions();

        Role::query()->updateOrCreate(['name' => User::SUPER_ADMIN, 'guard_name' => 'web', 'tenant_id' => User::PLATFORM_TEAM], ['description' => 'Every permission. Cannot be edited.', 'is_system' => true]);

        foreach (self::matrix() as $name => [$description, $keys]) {
            $role = Role::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web', 'tenant_id' => User::PLATFORM_TEAM]);
            $role->forceFill(['description' => $role->getAttribute('description') ?? $description, 'is_system' => true])->save();
            if ($force || $manager->roleKeys($role) === []) {
                $manager->syncRolePermissions($role, array_values(array_unique($keys)), null);
            }
        }
    }
}
