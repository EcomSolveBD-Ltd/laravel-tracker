<?php

declare(strict_types=1);

namespace EcomSolveBD\LaravelTracker;

/**
 * Durable retry for order → EcomSolveBD pushes (no queue worker or database table needed).
 *
 * When EcomSolveBD cannot be reached (restart, server switch, network), the push is kept as a small
 * JSON file under storage/app/ecomsolvebd-outbox and sent again later — from the scheduler (every
 * minute, when `schedule:run` cron is set up) and after the next successful push.
 *
 * One file per order and kind: a newer status for the same order replaces the older one, so an old
 * status is never sent after a newer one. EcomSolveBD applies each order once (same order number =
 * same order) and ignores a status older than the last change it has, so a resend never doubles.
 */
final class OrderOutbox
{
    private const MAX_AGE_SECONDS = 3 * 24 * 3600;

    /** @param array<string,mixed> $payload */
    public static function put(string $kind, string $orderKey, array $payload): void
    {
        try {
            $dir = self::dir();
            if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                return;
            }
            $file = $dir.'/'.$kind.'-'.sha1($orderKey).'.json';
            $row = [
                'kind' => $kind,
                'payload' => $payload,
                'attempts' => 0,
                'next_at' => time() + 30,
                'created_at' => time(),
            ];
            @file_put_contents($file, json_encode($row, JSON_UNESCAPED_SLASHES), LOCK_EX);
        } catch (\Throwable) {
            // never break the store
        }
    }

    /** True when the push should be kept for retry (not reached / server-side error / rate limit). */
    public static function shouldRetry(int $status): bool
    {
        return $status === 0 || $status === 408 || $status === 429 || $status >= 500;
    }

    /** Send what is due. Returns how many were delivered. */
    public static function flush(int $limit = 20): int
    {
        $sent = 0;
        try {
            $dir = self::dir();
            if (! is_dir($dir)) {
                return 0;
            }
            $files = glob($dir.'/*.json') ?: [];
            sort($files);
            foreach (array_slice($files, 0, 200) as $file) {
                if ($sent >= $limit) {
                    break;
                }
                $fh = @fopen($file, 'c+');
                if ($fh === false) {
                    continue;
                }
                // Another request / the scheduler already has it.
                if (! flock($fh, LOCK_EX | LOCK_NB)) {
                    fclose($fh);
                    continue;
                }
                $row = json_decode((string) stream_get_contents($fh), true);
                $done = false;
                if (! is_array($row) || ! isset($row['kind'], $row['payload']) || ! is_array($row['payload'])) {
                    $done = true;
                } elseif ((int) ($row['created_at'] ?? 0) < time() - self::MAX_AGE_SECONDS) {
                    $done = true; // too old — give up
                } elseif ((int) ($row['next_at'] ?? 0) <= time()) {
                    $status = self::send((string) $row['kind'], $row['payload']);
                    if (! self::shouldRetry($status)) {
                        $done = true;
                        if ($status >= 200 && $status < 300) {
                            $sent++;
                        }
                    } else {
                        $row['attempts'] = (int) ($row['attempts'] ?? 0) + 1;
                        $row['next_at'] = time() + min(3600, 30 * (2 ** min($row['attempts'], 7)));
                        ftruncate($fh, 0);
                        rewind($fh);
                        fwrite($fh, (string) json_encode($row, JSON_UNESCAPED_SLASHES));
                    }
                }
                flock($fh, LOCK_UN);
                fclose($fh);
                if ($done) {
                    @unlink($file);
                }
            }
        } catch (\Throwable) {
            // best-effort
        }

        return $sent;
    }

    /** @param array<string,mixed> $payload */
    private static function send(string $kind, array $payload): int
    {
        try {
            if ($kind === 'order') {
                /** @var OrderWebhookPoster $poster */
                $poster = app(OrderWebhookPoster::class);

                return (int) $poster->postOrder($payload)['status'];
            }
            if ($kind === 'status') {
                return (int) OrderStatusOutbound::sendPayload($payload)['status'];
            }
        } catch (\Throwable) {
            return 0;
        }

        return 200; // unknown kind → drop
    }

    private static function dir(): string
    {
        return function_exists('storage_path')
            ? storage_path('app/ecomsolvebd-outbox')
            : sys_get_temp_dir().'/ecomsolvebd-outbox';
    }
}
