<?php

declare(strict_types=1);

namespace App\Enums;

enum TenantPermission: string
{
    case MenuView = 'menu.view';
    case MenuManage = 'menu.manage';
    case OrdersView = 'orders.view';
    case OrdersManage = 'orders.manage';
    case OrdersRefund = 'orders.refund';
    case KitchenUse = 'kitchen.use';
    case PosUse = 'pos.use';
    case TablesManage = 'tables.manage';
    case ReservationsManage = 'reservations.manage';
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case CouponsManage = 'coupons.manage';
    case ReviewsModerate = 'reviews.moderate';
    case ReportsView = 'reports.view';
    case StaffManage = 'staff.manage';
    case SiteManage = 'site.manage';
    case DomainsManage = 'domains.manage';
    case PaymentsManage = 'payments.manage';
    case BillingManage = 'billing.manage';
    case SettingsManage = 'settings.manage';

    public function isOwnerOnly(): bool
    {
        return match ($this) {
            self::BillingManage, self::PaymentsManage, self::DomainsManage, self::SettingsManage => true,
            default => false,
        };
    }
}
