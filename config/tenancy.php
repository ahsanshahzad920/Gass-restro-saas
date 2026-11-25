<?php

declare(strict_types=1);

use App\Models\Domain;
use App\Models\Tenant;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;

return [
    'tenant_model' => Tenant::class,

    // Tenants use auto-increment keys. A bigint keeps every composite index small.
    'id_generator' => null,

    'domain_model' => Domain::class,

    // Unused: hosts are resolved by App\Support\Tenancy\HostResolver from config/dinein.php.
    'central_domains' => [],

    /*
     * Single database tenancy: rows are scoped by App\Models\Concerns\BelongsToTenant, so there is
     * no database bootstrapper. Cache keys come from TenantCache and file paths from
     * TenantPathGenerator, which work with every driver.
     */
    'bootstrappers' => [
        QueueTenancyBootstrapper::class,
    ],

    'database' => [
        'central_connection' => env('DB_CONNECTION', 'mysql'),
        'template_tenant_connection' => null,
        'prefix' => 'tenant',
        'suffix' => '',
        'managers' => [],
    ],

    'cache' => [
        'tag_base' => 'tenant',
    ],

    'filesystem' => [
        'suffix_base' => 'tenant',
        'disks' => [],
        'root_override' => [],
        'suffix_storage_path' => false,
        'asset_helper_tenancy' => false,
    ],

    'redis' => [
        'prefix_base' => 'tenant',
        'prefixed_connections' => [],
    ],

    'features' => [],

    'routes' => false,

    'migration_parameters' => [
        '--force' => true,
    ],

    'seeder_parameters' => [
        '--class' => 'DatabaseSeeder',
    ],
];
