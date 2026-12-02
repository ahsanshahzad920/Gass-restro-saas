<?php

declare(strict_types=1);

namespace App\Support;

final class Navigation
{
    /** @return list<array{label: string, url: string, active: bool}> */
    public static function admin(): array
    {
        return [
            ['label' => __('← Platform'), 'url' => url('admin'), 'active' => false],
            ['label' => __('Two-factor resets'), 'url' => route('admin.users'), 'active' => request()->routeIs('admin.users*')],
            ['label' => __('Backups'), 'url' => route('admin.backups'), 'active' => request()->routeIs('admin.backups*')],
        ];
    }
}
