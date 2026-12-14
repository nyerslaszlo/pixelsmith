<?php

namespace App\Http\Controllers;

use App\Services\Generations\ProcessPixelforgeWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;

/**
 * @phpstan-import-type ProviderEvent from ProcessPixelforgeWebhook
 */
class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, ProcessPixelforgeWebhook $process): JsonResponse
    {
        $secret = (string) config('pixelforge.webhook_secret');

        if ($secret === '') {
            return response()->json(['message' => 'Webhook verification is not configured.'], 503);
        }

        $signature = [];

        foreach (explode(',', $request->header('Pixelforge-Signature', '')) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $signature[$key] = $value;
        }

        /** @var array<string, string> $signature */
        $timestamp = $signature['t'] ?? '';
        $provided = $signature['v1'] ?? '';
        $expected = hash_hmac(
            'sha256',
            $timestamp.'.'.$request->getContent(),
            $secret,
        );

        if (! ctype_digit($timestamp)
            || abs(now()->unix() - (int) $timestamp) > (int) config('pixelforge.webhook_tolerance_seconds')
            || ! hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        try {
            $event = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return response()->json(['message' => 'Malformed webhook payload.'], 400);
        }

        if (! is_array($event)
            || ! isset($event['id'], $event['type'])
            || ! is_string($event['id'])
            || ! is_string($event['type'])
            || $request->header('Pixelforge-Event-Id') !== $event['id']
            || $request->header('Pixelforge-Event-Type') !== $event['type']) {
            return response()->json(['message' => 'Webhook event headers do not match the payload.'], 400);
        }

        /** @var ProviderEvent $event */
        $process->process(
            $event,
            (int) $timestamp,
            $request->header('Pixelforge-Delivery-Attempt') === null
                ? null
                : (int) $request->header('Pixelforge-Delivery-Attempt'),
        );

        return response()->json(['received' => true]);
    }
}
