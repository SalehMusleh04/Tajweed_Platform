<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Services\StripeCheckout;
use Illuminate\Http\Request;

class StripeWebhookController extends Controller
{
    public function webhook(Request $request, StripeCheckout $stripe)
    {
        $stripe->webhook($request->getContent(),$request->header('Stripe-Signature',''));
        return response()->noContent();
    }
}
