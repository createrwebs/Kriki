<?php

namespace App\Lab\Reports;

use App\Models\Booking;
use App\Models\LabProject;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The numbers a site owner sees for one Builder site over a date range:
 * sales, orders, booking deposits, bookings and form messages. Dates are whole days in the site's time zone.
 */
final class SiteReport
{
    /** Orders that count as money received. */
    public const SOLD = ['paid', 'shipped'];

    public function timezone(LabProject $project): string
    {
        return $project->bookingSettings?->timezone ?? 'Asia/Bangkok';
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} start of $from and start of the day after $to, as UTC */
    public function bounds(LabProject $project, string $from, string $to): array
    {
        $tz = $this->timezone($project);

        return [
            CarbonImmutable::createFromFormat('!Y-m-d', $from, $tz)->utc(),
            CarbonImmutable::createFromFormat('!Y-m-d', $to, $tz)->addDay()->utc(),
        ];
    }

    public function summary(LabProject $project, string $from, string $to): array
    {
        [$start, $end] = $this->bounds($project, $from, $to);
        $previousStart = $start->subSeconds($end->getTimestamp() - $start->getTimestamp());
        $tz = $this->timezone($project);

        $sold = fn (CarbonImmutable $a, CarbonImmutable $b) => Order::query()->where('lab_project_id', $project->id)
            ->whereIn('status', self::SOLD)->where('paid_at', '>=', $a)->where('paid_at', '<', $b);

        $paid = $sold($start, $end)->get(['id', 'total_satang', 'paid_at']);
        $daily = [];
        for ($day = CarbonImmutable::createFromFormat('!Y-m-d', $from, $tz); $day->format('Y-m-d') <= $to; $day = $day->addDay()) {
            $daily[$day->format('Y-m-d')] = 0;
        }
        foreach ($paid as $order) {
            $key = $order->paid_at->setTimezone($tz)->format('Y-m-d');
            if (isset($daily[$key])) $daily[$key] += $order->total_satang;
        }

        $ordersByStatus = Order::query()->where('lab_project_id', $project->id)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $bookingsByStatus = Booking::query()->where('lab_project_id', $project->id)
            ->where('starts_at', '>=', $start)->where('starts_at', '<', $end)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $topProducts = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.lab_project_id', $project->id)->whereIn('orders.status', self::SOLD)
            ->where('orders.paid_at', '>=', $start)->where('orders.paid_at', '<', $end)
            ->groupBy('order_items.name')
            ->selectRaw('order_items.name as name, sum(order_items.unit_price_satang * order_items.qty) as satang, sum(order_items.qty) as qty')
            ->orderByDesc('satang')->limit(5)->get()
            ->map(fn ($row) => ['name' => $row->name, 'satang' => (int) $row->satang, 'qty' => (int) $row->qty])->all();

        return [
            'from' => $from,
            'deposits' => $this->deposits($project, $start, $end, $previousStart),
            'to' => $to,
            'sales_satang' => (int) $paid->sum('total_satang'),
            'previous_sales_satang' => (int) $sold($previousStart, $start)->sum('total_satang'),
            'paid_orders' => $paid->count(),
            'orders_by_status' => $this->ordered($ordersByStatus->all(), Order::STATUSES),
            'bookings_by_status' => $this->ordered($bookingsByStatus->all(), Booking::STATUSES),
            'messages' => $project->formEntries()->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            'top_products' => $topProducts,
            'daily_sales' => array_map(fn ($date, $satang) => ['date' => $date, 'satang' => $satang], array_keys($daily), $daily),
        ];
    }

    /**
     * Booking deposits: what was received in the period (by when Stripe said it was paid), the same for the
     * period before, deposits paid too late or for the wrong amount (the owner settles those in Stripe),
     * and deposits still due on bookings made in the period.
     */
    private function deposits(LabProject $project, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $previousStart): array
    {
        $paidIn = fn (CarbonImmutable $a, CarbonImmutable $b) => Booking::query()->where('lab_project_id', $project->id)
            ->where('deposit_paid_at', '>=', $a)->where('deposit_paid_at', '<', $b);
        $received = $paidIn($start, $end)->where('deposit_status', 'paid')->selectRaw('count(*) as n, coalesce(sum(deposit_satang), 0) as satang')->first();
        $toCheck = $paidIn($start, $end)->whereIn('deposit_status', ['late', 'mismatch'])->selectRaw('count(*) as n, coalesce(sum(deposit_satang), 0) as satang')->first();
        $waiting = Booking::query()->where('lab_project_id', $project->id)->where('status', 'awaiting_deposit')->where('deposit_status', 'due')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('count(*) as n, coalesce(sum(deposit_satang), 0) as satang')->first();

        return [
            'asks_for_deposits' => $project->bookingServices()->where('deposit_satang', '>', 0)->exists()
                || Booking::query()->where('lab_project_id', $project->id)->whereNotNull('deposit_satang')->exists(),
            'received_satang' => (int) $received->satang,
            'received' => (int) $received->n,
            'previous_received_satang' => (int) $paidIn($previousStart, $start)->where('deposit_status', 'paid')->sum('deposit_satang'),
            'to_check_satang' => (int) $toCheck->satang,
            'to_check' => (int) $toCheck->n,
            'waiting_satang' => (int) $waiting->satang,
            'waiting' => (int) $waiting->n,
        ];
    }

    /** Keeps the statuses that have rows, in the order the app lists them. */
    private function ordered(array $counts, array $statuses): array
    {
        $result = [];
        foreach ($statuses as $status) {
            if (($counts[$status] ?? 0) > 0) $result[$status] = (int) $counts[$status];
        }

        return $result;
    }
}
