<?php

declare(strict_types=1);

namespace EcomSolveBD\LaravelTracker\Http;

use EcomSolveBD\LaravelTracker\OrderStatusOutbound;
use EcomSolveBD\LaravelTracker\WebhookSignature;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Inbound: EcomSolveBD Order details → "Edit order ID" → this store's order / invoice number.
 * POST /ecomsolvebd/order-renumber  { orderNumber: current, newOrderNumber: wanted }
 * 409 duplicate = another order already has the wanted number (nothing changes).
 */
final class OrderRenumberInboundController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('ecomsolvebd.webhook_secret', '');
        $raw = $request->getContent();
        $sig = $request->header('x-esb-signature')
            ?? $request->header('x-webhook-signature')
            ?? '';

        if ($secret === '' || ! WebhookSignature::isValid($raw, $secret, $sig)) {
            return response()->json(['ok' => false, 'error' => 'invalid_signature'], 401);
        }

        /** @var array<string, mixed> $data */
        $data = json_decode($raw, true) ?? [];
        $current = trim((string) ($data['orderNumber'] ?? $data['order_number'] ?? ''));
        $wanted = ltrim(trim((string) ($data['newOrderNumber'] ?? $data['new_order_number'] ?? '')), '#');
        if ($current === '') {
            return response()->json(['ok' => false, 'error' => 'order_number_required'], 422);
        }
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/', $wanted)) {
            return response()->json(['ok' => false, 'error' => 'invalid_order_number'], 422);
        }

        $modelClass = (string) config('ecomsolvebd.order_model', 'App\\Models\\Order');
        if (! class_exists($modelClass) || ! is_subclass_of($modelClass, Model::class)) {
            return response()->json(['ok' => false, 'error' => 'order_model_missing'], 500);
        }
        $numberColumn = (string) config('ecomsolvebd.order_number_column', 'order_number');

        /** @var Model|null $order */
        $order = $modelClass::query()->where($numberColumn, $current)->first();
        if ($order === null) {
            return response()->json(['ok' => false, 'error' => 'order_not_found'], 404);
        }
        if ($wanted === $current) {
            return response()->json(['ok' => true, 'orderNumber' => $wanted, 'displayOrderNumber' => $wanted]);
        }

        $taken = $modelClass::query()
            ->where($numberColumn, $wanted)
            ->where($order->getKeyName(), '!=', $order->getKey())
            ->exists();
        if ($taken) {
            return response()->json(['ok' => false, 'error' => 'duplicate'], 409);
        }

        OrderStatusOutbound::$suppressOutbound = true;
        try {
            $order->setAttribute($numberColumn, $wanted);
            if (method_exists($order, 'saveQuietly')) {
                $order->saveQuietly();
            } else {
                $order->save();
            }
        } catch (\Illuminate\Database\QueryException $e) {
            // Unique index won a race with another order.
            return response()->json(['ok' => false, 'error' => 'duplicate'], 409);
        } finally {
            OrderStatusOutbound::$suppressOutbound = false;
        }

        return response()->json([
            'ok' => true,
            'orderNumber' => $wanted,
            'displayOrderNumber' => $wanted,
        ]);
    }
}
