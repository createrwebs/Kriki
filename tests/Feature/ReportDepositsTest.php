<?php

namespace Tests\Feature;

use App\Lab\Booking\BookingDeposits;
use App\Lab\Reports\SiteReport;
use App\Livewire\Studio\Options\ProjectOverviewComponent;
use App\Models\Booking;
use App\Models\LabProject;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** The owner's report shows the booking deposits that came in, beside the shop's sales. */
final class ReportDepositsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private LabProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        Mail::fake();
        // Thursday 31 Dec 2026, 10:00 in Bangkok.
        $this->travelTo(CarbonImmutable::parse('2026-12-31 03:00:00'));

        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'คลินิกจัดฟัน', 'project_type' => 'react', 'workspace_status' => 'ready']);
    }

    public function test_the_period_counts_deposits_by_the_day_they_were_paid(): void
    {
        $this->seedDeposits();

        $deposits = app(SiteReport::class)->summary($this->project, '2026-12-25', '2026-12-31')['deposits'];

        $this->assertTrue($deposits['asks_for_deposits']);
        $this->assertSame([80000, 2], [$deposits['received_satang'], $deposits['received']]);
        $this->assertSame(20000, $deposits['previous_received_satang']);
        $this->assertSame([50000, 1], [$deposits['to_check_satang'], $deposits['to_check']], 'paid after the hold ran out: the owner refunds it in Stripe');
        $this->assertSame([50000, 1], [$deposits['waiting_satang'], $deposits['waiting']]);
    }

    public function test_a_site_without_deposits_says_so(): void
    {
        $deposits = app(SiteReport::class)->summary($this->project, '2026-12-25', '2026-12-31')['deposits'];

        $this->assertFalse($deposits['asks_for_deposits']);
        $this->assertSame(0, $deposits['received_satang']);
    }

    public function test_the_overview_shows_the_deposits_card_only_for_a_site_that_takes_deposits(): void
    {
        $this->actingAs($this->owner);
        Livewire::test(ProjectOverviewComponent::class, ['project' => $this->project])
            ->assertDontSee(__('studio.Booking deposits received'));

        $this->seedDeposits();
        Livewire::test(ProjectOverviewComponent::class, ['project' => $this->project])
            ->assertSee(__('studio.Booking deposits received'))
            ->assertSee('฿800')
            ->assertSee(__('studio.:count deposits (:amount) were paid late or for the wrong amount: check them in Stripe', ['count' => 1, 'amount' => '฿500']));
    }

    public function test_the_bookings_csv_has_each_deposit(): void
    {
        $this->seedDeposits();
        $this->actingAs($this->owner);

        $csv = $this->get('/projects/'.$this->project->uuid.'/reports/bookings.csv?from=2026-12-01&to=2027-01-31')->assertOk()->streamedContent();

        $this->assertStringContainsString('มัดจำ,สถานะมัดจำ,วันที่จ่ายมัดจำ', $csv);
        $this->assertStringContainsString(',500.00,paid,"2026-12-30 10:00"', $csv);
        $this->assertStringContainsString(',500.00,late,', $csv);
    }

    public function test_stripe_saying_a_deposit_is_paid_records_when(): void
    {
        $booking = $this->booking('awaiting_deposit', 50000, 'due', null, ['deposit_session' => 'cs_test_1', 'deposit_due_at' => now()->addMinutes(30)]);

        app(BookingDeposits::class)->handle($this->project, 'checkout.session.completed', ['id' => 'cs_test_1', 'payment_status' => 'paid', 'amount_total' => 50000, 'currency' => 'thb']);

        $booking->refresh();
        $this->assertSame('paid', $booking->deposit_status);
        $this->assertSame('2026-12-31 03:00:00', $booking->deposit_paid_at->format('Y-m-d H:i:s'));
    }

    private function seedDeposits(): void
    {
        $this->project->bookingServices()->create(['name' => 'ปรึกษาจัดฟัน', 'duration_min' => 60, 'capacity' => 1, 'active' => true, 'deposit_satang' => 50000]);
        $this->booking('confirmed', 50000, 'paid', '2026-12-30 03:00:00');
        $this->booking('pending', 30000, 'paid', '2026-12-28 03:00:00');
        $this->booking('confirmed', 20000, 'paid', '2026-12-20 03:00:00'); // the week before
        $this->booking('cancelled', 50000, 'late', '2026-12-29 03:00:00');
        $this->booking('awaiting_deposit', 50000, 'due', null, ['created_at' => '2026-12-31 01:00:00', 'deposit_due_at' => '2026-12-31 05:00:00']);
        $this->booking('cancelled', 50000, 'expired', null);

        $other = LabProject::create(['user_id' => $this->owner->id, 'title' => 'อีกร้าน', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->booking('confirmed', 999900, 'paid', '2026-12-30 03:00:00', ['lab_project_id' => $other->id]);
    }

    private function booking(string $status, ?int $deposit, ?string $depositStatus, ?string $paidAt, array $extra = []): Booking
    {
        $at = '2027-01-05 03:00:00';

        return Booking::query()->forceCreate([
            'lab_project_id' => $this->project->id, 'service_name' => 'ปรึกษาจัดฟัน',
            'starts_at' => $at, 'ends_at' => CarbonImmutable::parse($at)->addHour(), 'customer_name' => 'ลูกค้า', 'phone' => '0800000000',
            'status' => $status, 'deposit_satang' => $deposit, 'deposit_status' => $depositStatus, 'deposit_paid_at' => $paidAt,
            'cancel_token_hash' => hash('sha256', Str::random()), 'created_at' => '2026-12-27 03:00:00', 'updated_at' => '2026-12-27 03:00:00',
            ...$extra,
        ]);
    }
}
