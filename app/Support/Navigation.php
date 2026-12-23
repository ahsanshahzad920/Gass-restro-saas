<?php

declare(strict_types=1);

namespace App\Support;

final class Navigation
{
    /** @return list<array{label: string, url: string, active: bool}> */
    public static function admin(): array
    {
        // Backups and two-factor resets now live inside the Platform panel (Backups page / Users list).
        return [
            ['label' => __('← Platform'), 'url' => url('admin'), 'active' => false],
        ];
    }
}
