<?php

declare(strict_types=1);

namespace App\Filament\Restaurant\Resources\Hr\LeaveApprovalRuleResource;

use App\Filament\Restaurant\Resources\Hr\LeaveApprovalRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageLeaveApprovalRules extends ManageRecords
{
    protected static string $resource = LeaveApprovalRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
