<?php

namespace Tests\Feature\Enums;

use App\Enums\NotificationRefType;
use App\Enums\NotificationType;
use App\Enums\SystemRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class NotificationTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_types_have_the_contracts_labels_and_targets(): void
    {
        $schemas = Yaml::parseFile(base_path('docs/openapi.yml'))['components']['schemas'];
        $contract = $schemas['NotificationType'];

        $this->assertSame($contract['enum'], array_column(NotificationType::cases(), 'value'));
        $this->assertSame($schemas['NotificationRefType']['enum'], array_column(NotificationRefType::cases(), 'value'));

        foreach (NotificationType::cases() as $type) {
            $target = $contract['x-targets'][$type->value];

            $this->assertSame($contract['x-enum-labels'][$type->value], $type->label(), $type->value);
            $this->assertSame($target['ref_type'], $type->refType()?->value, $type->value);
            $this->assertSame($target['screens'], implode(' · ', $type->screens()), $type->value);
        }
    }

    public function test_the_screen_follows_the_recipients_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $rep = User::factory()->rep()->create();
        $agent = User::factory()->withRole(SystemRole::Agent)->create();
        $executive = User::factory()->withRole(SystemRole::Executive)->create();
        $accountant = User::factory()->withRole(SystemRole::Accounting)->create();
        $monitor = User::factory()->withRole(SystemRole::Monitoring)->create();
        $salesManager = User::factory()->withRole(SystemRole::SalesManager)->create();
        $worker = User::factory()->withRole(SystemRole::WarehouseWorker)->create();

        $this->assertSame('R20', NotificationType::BatchSuspended->screenFor($rep));
        $this->assertSame('A04', NotificationType::BatchSuspended->screenFor($agent));
        $this->assertSame('W18', NotificationType::BatchSuspended->screenFor($worker));
        $this->assertSame('E06', NotificationType::MonthClosingWaiting->screenFor($executive));
        $this->assertSame('I12', NotificationType::MonthClosingWaiting->screenFor($accountant));
        $this->assertSame('S12', NotificationType::SiteMessageNew->screenFor($monitor));
        $this->assertSame('M11', NotificationType::SiteMessageNew->screenFor($salesManager));
        $this->assertSame('G07', NotificationType::TaskAssigned->screenFor($agent));
    }
}
