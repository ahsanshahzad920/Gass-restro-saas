<?php

declare(strict_types=1);

use App\Enums\MembershipStatus;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Branches\BranchAccess;
use Illuminate\Support\Facades\Broadcast;

// POS, KDS and order board updates: only active staff of that restaurant with access to that branch.
Broadcast::channel('tenant.{tenantId}.branch.{branchId}.orders', function (User $user, int $tenantId, int $branchId): bool {
    if (! Membership::withoutTenancy()->where('tenant_id', $tenantId)->where('user_id', $user->id)->where('status', MembershipStatus::Active)->exists()) {
        return false;
    }

    $tenant = Tenant::query()->find($tenantId);

    return $tenant instanceof Tenant && (bool) $tenant->run(fn () => ($branch = Branch::query()->find($branchId)) !== null && app(BranchAccess::class)->allows($user, $branch));
});
