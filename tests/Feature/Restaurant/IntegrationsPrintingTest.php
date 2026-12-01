<?php

declare(strict_types=1);

use App\Actions\Orders\PlaceOrder;
use App\Enums\OrderChannel;
use App\Enums\OrderType;
use App\Filament\Restaurant\Resources\PrintAgentResource\ManagePrintAgents;
use App\Filament\Restaurant\Resources\PrinterResource\ManagePrinters;
use App\Models\Branch;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\PrintAgent;
use App\Models\Printer;
use App\Models\PrintJob;

it('IntegrationsPrinting: owner opens the screens, others get 404, agents only see their own jobs', function (): void {
    $setup = function (string $token): array {
        $branch = Branch::query()->firstOrFail();
        $agent = PrintAgent::query()->create(['branch_id' => $branch->id, 'name' => 'PC', 'token_hash' => hash('sha256', $token)]);
        $printer = Printer::query()->create(['branch_id' => $branch->id, 'print_agent_id' => $agent->id, 'name' => 'Kitchen', 'type' => 'kitchen', 'host' => '10.0.0.5', 'is_active' => true]);
        $category = MenuCategory::query()->create(['name' => ['en' => 'Mains']]);
        $dish = MenuItem::query()->create(['menu_category_id' => $category->id, 'name' => ['en' => 'Jollof'], 'price_minor' => 2000, 'is_active' => true]);
        app(PlaceOrder::class)->handle($branch, OrderType::Pickup, OrderChannel::Pos, [['menu_item_id' => $dish->id, 'quantity' => 1]]);

        return [$agent, $printer];
    };

    $other = withAllModules(restaurant('second-place'));
    [$theirAgent, $theirPrinter] = $other->run(fn () => $setup('pa_theirs'));
    $tenant = withAllModules(restaurant());
    $tenant->run(fn () => $setup('pa_ours'));

    moduleSmoke($tenant, $other, ['notification-settings', 'printers', 'print-agents', 'print-queue', 'reservation-settings'],
        [ManagePrinters::class => [$theirPrinter], ManagePrintAgents::class => [$theirAgent]]);

    $this->getJson(central('api/v1/print-agent/jobs'))->assertUnauthorized();
    $jobs = $this->withToken('pa_ours')->getJson(central('api/v1/print-agent/jobs'))->assertOk()->json('jobs');
    expect($jobs)->toHaveCount(1)->and($jobs[0]['content'])->toContain('Jollof');

    $this->withToken('pa_theirs')->postJson(central('api/v1/print-agent/jobs/'.$jobs[0]['id']), ['status' => 'done'])->assertNotFound();
    $this->withToken('pa_ours')->postJson(central('api/v1/print-agent/jobs/'.$jobs[0]['id']), ['status' => 'done'])->assertOk();
    expect($tenant->run(fn () => PrintJob::query()->sole()->status))->toBe('done');
});
