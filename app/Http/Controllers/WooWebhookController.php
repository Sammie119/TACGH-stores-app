<?php

namespace App\Http\Controllers;

use App\Services\WooCommerce\OnlineShop;
use App\Services\WooCommerce\OrderImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives WooCommerce order webhooks (order created / updated).
 * The signature is checked by the VerifyWooWebhook middleware.
 * Always answers 200 once the signature is valid: problems are stored on the
 * online order for staff, so WooCommerce does not disable the webhook.
 */
class WooWebhookController extends Controller
{
    public function __invoke(Request $request, OrderImporter $importer): JsonResponse
    {
        $order = $request->json()->all();

        // WooCommerce's test ping ("webhook_id=…") has no order in it
        if (empty($order['id']) || !OnlineShop::enabled()) {
            return response()->json(['received' => true]);
        }

        $online = $importer->import($order);

        return response()->json([
            'received' => true,
            'recorded' => (bool) $online?->sale_id,
        ]);
    }
}
