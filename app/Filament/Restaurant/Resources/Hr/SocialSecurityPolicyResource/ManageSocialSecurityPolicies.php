<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\SocialSecurityPolicyResource;

use App\Filament\Restaurant\Resources\Hr\SocialSecurityPolicyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSocialSecurityPolicies extends ManageRecords
{
    protected static string $resource = SocialSecurityPolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
