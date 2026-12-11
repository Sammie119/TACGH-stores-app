<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Online shop: WooCommerce order webhooks (signature checked by woo.webhook)
Route::post('/online-shop/webhook', \App\Http\Controllers\WooWebhookController::class)
    ->middleware('woo.webhook')
    ->name('online-shop.webhook');
