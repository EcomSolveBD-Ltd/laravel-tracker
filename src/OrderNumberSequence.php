<?php

declare(strict_types=1);

namespace EcomSolveBD\LaravelTracker;

use Illuminate\Database\Eloquent\Model;

/**
 * Store order numbers that follow your own pattern: `1001` → `1002`, `SR02` → `SR03`,
 * `INV-0099` → `INV-0100`, `SR99` → `SR100`.
 *
 * With `ECOMSOLVEBD_ORDER_NUMBER_PREFIX=SR` only numbers like `SR…` count (older random numbers
 * are skipped) and the first one is `ECOMSOLVEBD_ORDER_NUMBER_START` (default `SR01`).
 * Your own checkout can call `OrderNumberSequence::next()` too, so every order shares one sequence.
 */
final class OrderNumberSequence
{
    /** `SR02` → `SR03`; null when the value does not end in digits after a letters-only prefix. */
    public static function after(string $latest): ?string
    {
        $s = ltrim(trim($latest), '#');
        if (! preg_match('/^(.*?)(\d{1,15})$/', $s, $m)) {
            return null;
        }
        $prefix = $m[1];
        $digits = $m[2];
        if ($prefix !== '' && ! preg_match('/^[A-Za-z]+(?:[-_\/][A-Za-z]+)*[-_\/]?$/', $prefix)) {
            return null;
        }
        $next = (string) (((int) $digits) + 1);

        return $prefix . str_pad($next, strlen($digits), '0', STR_PAD_LEFT);
    }

    /**
     * The next free order number for this store, or null when the latest order has no pattern
     * (and no prefix is configured) — the caller then keeps its own numbering.
     */
    public static function next(): ?string
    {
        try {
            $modelClass = (string) config('ecomsolvebd.order_model', 'App\\Models\\Order');
            if (! class_exists($modelClass) || ! is_subclass_of($modelClass, Model::class)) {
                return null;
            }
            $column = (string) config('ecomsolvebd.order_number_column', 'order_number');
            /** @var Model $probe */
            $probe = new $modelClass();
            $prefix = trim((string) config('ecomsolvebd.order_create.number_prefix', ''));

            $candidate = null;
            if ($prefix !== '') {
                // Newest order whose number is PREFIX + digits (random / older numbers ignored).
                $rows = $modelClass::query()
                    ->where($column, 'like', $prefix . '%')
                    ->orderByDesc($probe->getKeyName())
                    ->limit(50)
                    ->pluck($column);
                $best = null;
                foreach ($rows as $value) {
                    $v = (string) $value;
                    if (preg_match('/^' . preg_quote($prefix, '/') . '(\d{1,15})$/', $v, $m)) {
                        if ($best === null || (int) $m[1] > (int) $best[1]) {
                            $best = [$v, $m[1]];
                        }
                    }
                }
                if ($best !== null) {
                    $candidate = self::after($best[0]);
                } else {
                    $start = trim((string) config('ecomsolvebd.order_create.number_start', ''));
                    $candidate = $start !== '' ? $start : $prefix . '01';
                }
            } else {
                $latest = trim((string) $modelClass::query()->orderByDesc($probe->getKeyName())->value($column));
                $candidate = $latest !== '' ? self::after($latest) : null;
            }
            if ($candidate === null) {
                return null;
            }

            for ($i = 0; $i < 50; $i++) {
                if (! $modelClass::query()->where($column, $candidate)->exists()) {
                    return $candidate;
                }
                $candidate = self::after($candidate);
                if ($candidate === null) {
                    return null;
                }
            }
        } catch (\Throwable $e) {
            // Any query problem → caller keeps its own number; creating an order must still work.
        }

        return null;
    }
}
