<?php

declare(strict_types=1);

use App\Actions\Pos\RegisterSessions;
use App\Filament\Restaurant\Resources\CashMovementResource\ManageCashMovements;
use App\Filament\Restaurant\Resources\PosSessionResource\ManagePosSessions;
use App\Filament\Restaurant\Resources\RegisterResource\ManageRegisters;
use App\Models\Branch;
use App\Models\Register;

it('Pos: owner opens every screen, other restaurants stay hidden, the table QR page orders into the kitchen', function (): void {
    $other = withAllModules(restaurant('second-place'));
    $foreign = $other->run(function () use ($other): array {
        $register = Register::query()->create(['branch_id' => Branch::query()->value('id'), 'name' => 'Theirs']);
        $session = app(RegisterSessions::class)->open($register, 1000, $other->owner);
        $move = app(RegisterSessions::class)->move($session, 'in', 500, null, null, $other->owner);

        return [ManageRegisters::class => [$register], ManagePosSessions::class => [$session], ManageCashMovements::class => [$move]];
    });
    $tenant = withAllModules(restaurant());

    moduleSmoke($tenant, $other, ['registers', 'register-sessions', 'cash-movements', 'pos', 'kds'], $foreign);
    $this->get(site($tenant, 'order'))->assertOk();
});
