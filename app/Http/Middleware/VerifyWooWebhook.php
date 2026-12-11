<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accepts a WooCommerce webhook only if X-WC-Webhook-Signature equals
 * base64(HMAC-SHA256(raw body, webhook secret)).
 */
class VerifyWooWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret    = (string) config('services.woocommerce.webhook_secret');
        $signature = (string) $request->header('X-WC-Webhook-Signature');

        if ($secret === '' || $signature === '') {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $expected = base64_encode(hash_hmac('sha256', $request->getContent(), $secret, true));

        if (!hash_equals($expected, $signature)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}
