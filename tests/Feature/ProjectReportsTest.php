<?php

namespace Tests\Feature;

use App\Lab\Reports\SiteReport;
use App\Livewire\Studio\Options\ProjectOverviewComponent;
use App\Models\LabProject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

final class ProjectReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private LabProject $project;
    private LabProject $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        // Thursday 31 Dec 2026, 10:00 in Bangkok.
        $this->travelTo(CarbonImmutable::parse('2026-12-31 03:00:00'));

        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'ร้านขนมไทย', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->other = LabProject::create(['user_id' => $this->owner->id, 'title' => 'อีกร้าน', 'project_type' => 'react', 'workspace_status' => 'ready']);

        // This week (last 7 days = 25-31 Dec): two paid sales, one unpaid, one cancelled.
        $this->order($this->project, 'paid', 35000, '2026-12-30 05:00:00', paidAt: '2026-12-30 05:10:00');
        $this->order($this->project, 'shipped', 15000, '2026-12-26 02:00:00', paidAt: '2026-12-26 02:30:00', name: 'ขนมชั้น');
        $this->order($this->project, 'awaiting_payment', 99900, '2026-12-31 01:00:00');
        $this->order($this->project, 'cancelled', 50000, '2026-12-29 01:00:00');
        // The week before (18-24 Dec): one paid sale.
        $this->order($this->project, 'paid', 20000, '2026-12-20 03:00:00', paidAt: '2026-12-20 03:00:00');
        // Another site's sale never counts here.
        $this->order($this->other, 'paid', 777700, '2026-12-30 05:00:00', paidAt: '2026-12-30 05:00:00');

        $service = $this->project->bookingServices()->create(['name' => 'ทำเล็บ', 'duration_min' => 60, 'capacity' => 1, 'active' => true]);
        foreach ([['confirmed', '2026-12-30 03:00:00'], ['cancelled', '2026-12-29 03:00:00'], ['attended', '2026-12-27 03:00:00'], ['confirmed', '2026-12-10 03:00:00']] as [$status, $at]) {
            $this->project->bookings()->forceCreate([
                'lab_project_id' => $this->project->id, 'booking_service_id' => $service->id, 'service_name' => 'ทำเล็บ',
                'starts_at' => $at, 'ends_at' => CarbonImmutable::parse($at)->addHour(), 'customer_name' => 'ลูกค้า '.$status, 'phone' => '0800000000',
                'status' => $status, 'cancel_token_hash' => hash('sha256', Str::random()), 'created_at' => $at, 'updated_at' => $at,
            ]);
        }
        $this->project->formEntries()->forceCreate(['lab_project_id' => $this->project->id, 'section_id' => (string) Str::uuid(), 'form_title' => 'ติดต่อ', 'data' => [['id' => 'a', 'label' => 'ชื่อ', 'value' => 'สมศรี']], 'status' => 'new', 'created_at' => '2026-12-30 01:00:00', 'updated_at' => '2026-12-30 01:00:00']);
    }

    public function test_the_last_seven_days_add_up_and_compare_with_the_week_before(): void
    {
        $report = app(SiteReport::class)->summary($this->project, '2026-12-25', '2026-12-31');

        $this->assertSame(50000, $report['sales_satang']);
        $this->assertSame(20000, $report['previous_sales_satang']);
        $this->assertSame(2, $report['paid_orders']);
        $this->assertSame(['awaiting_payment' => 1, 'paid' => 1, 'shipped' => 1, 'cancelled' => 1], $report['orders_by_status']);
        $this->assertSame(['confirmed' => 1, 'attended' => 1, 'cancelled' => 1], $report['bookings_by_status']);
        $this->assertSame(1, $report['messages']);
        $this->assertSame(['ขนมชั้น' => 15000, 'ขนมเปียกปูน' => 35000], collect($report['top_products'])->pluck('satang', 'name')->sortKeys()->all());
        $this->assertCount(7, $report['daily_sales']);
        $this->assertSame(['2026-12-26' => 15000, '2026-12-30' => 35000], array_filter(array_column($report['daily_sales'], 'satang', 'date')));
    }

    public function test_the_owner_sees_the_overview_and_picks_a_range(): void
    {
        $this->actingAs($this->owner);

        Livewire::test(ProjectOverviewComponent::class, ['project' => $this->project])
            ->assertSet('range', '7d')
            ->assertSee('฿500')
            ->set('range', '30d')
            ->assertSee('฿700')
            ->set('range', 'custom')
            ->set('from', '2026-12-31')
            ->set('to', '2026-12-01')
            ->assertHasErrors('to');
    }

    public function test_csv_exports_open_in_excel_with_thai_text_and_only_this_site(): void
    {
        $this->actingAs($this->owner);
        $csv = $this->get('/projects/'.$this->project->uuid.'/reports/orders.csv?from=2026-12-01&to=2026-12-31')
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('ขนมเปียกปูน', $csv);
        $this->assertStringNotContainsString('7777', $csv);
        $this->assertSame(6, substr_count(trim($csv), "\n") + 1, 'header and five orders');

        $bookings = $this->get('/projects/'.$this->project->uuid.'/reports/bookings.csv?from=2026-12-25&to=2026-12-31')->assertOk()->streamedContent();
        $this->assertSame(4, substr_count(trim($bookings), "\n") + 1, 'header and three bookings');
        $messages = $this->get('/projects/'.$this->project->uuid.'/reports/messages.csv?from=2026-12-25&to=2026-12-31')->assertOk()->streamedContent();
        $this->assertStringContainsString('สมศรี', $messages);
        $this->get('/projects/'.$this->project->uuid.'/reports/nothing.csv')->assertNotFound();
    }

    public function test_someone_else_cannot_see_the_numbers(): void
    {
        $stranger = User::forceCreate(['name' => 'X', 'email' => 'x@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->actingAs($stranger)->get('/projects/'.$this->project->uuid.'/overview')->assertForbidden();
        $this->actingAs($stranger)->get('/projects/'.$this->project->uuid.'/reports/orders.csv')->assertForbidden();
    }

    private function order(LabProject $project, string $status, int $total, string $createdAt, ?string $paidAt = null, string $name = 'ขนมเปียกปูน'): void
    {
        $order = $project->orders()->forceCreate([
            'lab_project_id' => $project->id, 'number' => strtoupper(Str::random(8)), 'status' => $status,
            'subtotal_satang' => $total, 'shipping_satang' => 0, 'total_satang' => $total,
            'customer' => ['name' => 'ผู้ซื้อ', 'phone' => '0800000000', 'email' => null], 'shipping_address' => 'กทม',
            'idempotency_key' => (string) Str::uuid(), 'access_token_hash' => hash('sha256', Str::random()),
            'paid_at' => $paidAt, 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
        $order->items()->create(['name' => $name, 'unit_price_satang' => $total, 'qty' => 1]);
    }
}
