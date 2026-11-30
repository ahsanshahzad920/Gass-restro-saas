<?php

declare(strict_types=1);

namespace App\Enums;

enum TenantRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Kitchen = 'kitchen';
    case Cashier = 'cashier';
    case Waiter = 'waiter';
    case Inventory = 'inventory';
    case Accountant = 'accountant';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Manager => __('Manager'),
            self::Kitchen => __('Kitchen'),
            self::Cashier => __('Cashier'),
            self::Waiter => __('Waiter'),
            self::Inventory => __('Inventory'),
            self::Accountant => __('Accountant'),
        };
    }

    /** @return list<TenantPermission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => TenantPermission::cases(),
            self::Manager => self::managerPermissions(),
            self::Kitchen => [TenantPermission::MenuView, TenantPermission::OrdersView, TenantPermission::KitchenUse],
            self::Cashier => [TenantPermission::MenuView, TenantPermission::OrdersView, TenantPermission::OrdersManage, TenantPermission::PosUse, TenantPermission::CustomersView],
            self::Waiter => [TenantPermission::MenuView, TenantPermission::OrdersView, TenantPermission::OrdersManage, TenantPermission::PosUse, TenantPermission::TablesManage, TenantPermission::ReservationsManage],
            self::Inventory => [TenantPermission::MenuView],
            self::Accountant => [TenantPermission::OrdersView, TenantPermission::CustomersView, TenantPermission::ReportsView],
        };
    }

    /** @return list<TenantPermission> */
    private static function managerPermissions(): array
    {
        $permissions = [];

        foreach (TenantPermission::cases() as $permission) {
            if (! $permission->isOwnerOnly()) {
                $permissions[] = $permission;
            }
        }

        return $permissions;
    }

    /**
     * Ownership is transferred, never invited.
     *
     * @return list<self>
     */
    public static function invitable(): array
    {
        return [self::Manager, self::Kitchen, self::Cashier, self::Waiter, self::Inventory, self::Accountant];
    }
}
