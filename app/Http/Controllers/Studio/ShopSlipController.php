<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Lab\LabProjectAccess;
use App\Models\LabProject;
use App\Models\OrderPayment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shows the shop owner a transfer slip a buyer sent. Slips are kept off the public disk. */
final class ShopSlipController extends Controller
{
    public function __invoke(Request $request, LabProject $project, OrderPayment $payment): StreamedResponse
    {
        try {
            LabProjectAccess::assertOwner($project, $request->user());
        } catch (AuthorizationException) {
            abort(403);
        }
        abort_unless($payment->order?->lab_project_id === $project->id && filled($payment->slip_path), 404);
        abort_unless(Storage::disk('local')->exists($payment->slip_path), 404);

        return Storage::disk('local')->response($payment->slip_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
