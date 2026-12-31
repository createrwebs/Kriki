<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Lab\LabProjectAccess;
use App\Lab\Reports\SiteReport;
use App\Models\Booking;
use App\Models\LabProject;
use App\Models\Order;
use App\Models\SiteFormEntry;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Orders, bookings or form messages for one site and date range, as a CSV file that opens in Excel with Thai text intact. */
final class ProjectReportCsvController extends Controller
{
    public function __invoke(Request $request, LabProject $project, string $kind, SiteReport $report): StreamedResponse
    {
        try {
            LabProjectAccess::assertOwner($project, $request->user());
        } catch (AuthorizationException) {
            abort(403);
        }
        abort_unless(in_array($kind, ['orders', 'bookings', 'messages'], true), 404);

        $tz = $report->timezone($project);
        $today = CarbonImmutable::now($tz)->format('Y-m-d');
        $input = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = $input['from'] ?? CarbonImmutable::now($tz)->subDays(29)->format('Y-m-d');
        $to = $input['to'] ?? $today;
        [$start, $end] = $report->bounds($project, $from, $to);
        $local = fn ($time) => $time ? CarbonImmutable::parse($time)->setTimezone($tz)->format('Y-m-d H:i') : '';
        $baht = fn (int $satang) => number_format($satang / 100, 2, '.', '');

        [$header, $rows] = match ($kind) {
            'orders' => [
                ['เลขที่', 'วันที่สั่ง', 'สถานะ', 'ชื่อผู้รับ', 'เบอร์โทร', 'อีเมล', 'ที่อยู่', 'รายการ', 'ยอดสินค้า', 'ค่าจัดส่ง', 'ยอดรวม', 'วันที่จ่าย', 'เลขพัสดุ'],
                $project->orders()->with('items')->where('created_at', '>=', $start)->where('created_at', '<', $end)->orderBy('created_at')->lazy()
                    ->map(fn (Order $o) => [
                        $o->number, $local($o->created_at), $o->status, $o->customer['name'] ?? '', $o->customer['phone'] ?? '', $o->customer['email'] ?? '',
                        $o->shipping_address, $o->items->map(fn ($i) => $i->name.($i->choice ? ' ('.$i->choice.')' : '').' x'.$i->qty)->implode('; '),
                        $baht($o->subtotal_satang), $baht($o->shipping_satang), $baht($o->total_satang), $local($o->paid_at), $o->tracking_number ?? '',
                    ]),
            ],
            'bookings' => [
                ['เวลานัด', 'บริการ', 'ชื่อ', 'เบอร์โทร', 'อีเมล', 'หมายเหตุ', 'สถานะ', 'จองเมื่อ', 'มัดจำ', 'สถานะมัดจำ', 'วันที่จ่ายมัดจำ'],
                $project->bookings()->where('starts_at', '>=', $start)->where('starts_at', '<', $end)->orderBy('starts_at')->lazy()
                    ->map(fn (Booking $b) => [
                        $local($b->starts_at), $b->service_name, $b->customer_name, $b->phone, $b->email ?? '', $b->note ?? '', $b->status, $local($b->created_at),
                        $b->deposit_satang === null ? '' : $baht($b->deposit_satang), $b->deposit_status ?? '', $local($b->deposit_paid_at),
                    ]),
            ],
            'messages' => [
                ['วันที่', 'ฟอร์ม', 'ข้อมูล', 'สถานะ'],
                $project->formEntries()->where('created_at', '>=', $start)->where('created_at', '<', $end)->orderBy('created_at')->lazy()
                    ->map(fn (SiteFormEntry $e) => [$local($e->created_at), $e->form_title, collect($e->data)->map(fn ($f) => $f['label'].': '.$f['value'])->implode(' | '), $e->status]),
            ],
        };

        $name = $kind.'-'.$from.'-'.$to.'.csv';

        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header, escape: '');
            foreach ($rows as $row) fputcsv($out, array_map([self::class, 'safe'], $row), escape: '');
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** Stops a value a visitor typed from running as a spreadsheet formula. */
    public static function safe(mixed $value): string
    {
        $text = (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$text : $text;
    }
}
