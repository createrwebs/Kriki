<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Lab\Shop\ShopStripe;
use App\Models\LabProject;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Receives the events a shop owner's Stripe account sends for this site's checkout sessions. */
final class SiteStripeWebhookController extends Controller
{
    public function __invoke(Request $request, LabProject $project, ShopStripe $stripe): Response
    {
        $payload = $request->getContent();
        if (! $stripe->signatureValid($project, $payload, (string) $request->header('Stripe-Signature', ''))) {
            return response('Invalid signature.', 400);
        }
        $event = json_decode($payload, true);
        if (! is_array($event)) return response('Invalid payload.', 400);

        $stripe->handle($project, $event);

        return response('ok', 200);
    }
}
