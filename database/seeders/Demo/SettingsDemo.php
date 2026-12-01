<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Branch;
use App\Models\MenuCategory;
use App\Models\NotificationChannel;
use App\Models\PrintAgent;
use App\Models\Printer;
use App\Support\Settings\TenantSettings;

/**
 * Printing at Fitzroy (agent token "pa_demo_fitzroy" for trying the agent API), SMS and WhatsApp on the
 * log driver so texts can be tried without accounts, and booking hours.
 */
final class SettingsDemo
{
    public static function run(): void
    {
        if (PrintAgent::query()->exists()) {
            return;
        }

        $fitzroy = Branch::query()->where('is_default', true)->firstOrFail();
        $agent = PrintAgent::query()->create(['branch_id' => $fitzroy->id, 'name' => 'Kitchen PC', 'token_hash' => hash('sha256', 'pa_demo_fitzroy')]);
        $grill = MenuCategory::query()->get()->filter(fn ($c) => in_array($c->getTranslation('name', 'en'), ['Big plates', 'From the coals', 'Small plates'], true))->modelKeys();
        Printer::query()->create(['branch_id' => $fitzroy->id, 'print_agent_id' => $agent->id, 'name' => 'Front counter', 'type' => 'receipt', 'connection' => 'network', 'host' => '192.168.1.50', 'port' => 9100, 'paper_mm' => 80, 'is_active' => true]);
        Printer::query()->create(['branch_id' => $fitzroy->id, 'print_agent_id' => $agent->id, 'name' => 'Kitchen', 'type' => 'kitchen', 'connection' => 'network', 'host' => '192.168.1.51', 'port' => 9100, 'paper_mm' => 80, 'category_ids' => array_values($grill), 'is_active' => true]);
        Printer::query()->create(['branch_id' => $fitzroy->id, 'print_agent_id' => $agent->id, 'name' => 'Bar', 'type' => 'kitchen', 'connection' => 'usb', 'paper_mm' => 58, 'category_ids' => MenuCategory::query()->get()->filter(fn ($c) => $c->getTranslation('name', 'en') === 'Drinks')->modelKeys(), 'is_active' => true]);

        foreach (['sms', 'whatsapp'] as $channel) {
            NotificationChannel::query()->updateOrCreate(['channel' => $channel], ['driver' => 'log', 'is_enabled' => true, 'config' => []]);
        }

        foreach (Branch::query()->get() as $branch) {
            app(TenantSettings::class)->set('reservations.hours', [['days' => [2, 3, 4, 5, 6, 7], 'from' => '17:00', 'until' => '21:30'], ['days' => [6, 7], 'from' => '11:30', 'until' => '14:30']], $branch);
        }
    }
}
