<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Payments\Services\PaymentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public webhook inbox — signature-verified, raw-stored, acked fast.
 * No auth: providers call this; verification is the signature itself.
 */
class WebhookController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function store(string $provider, Request $request): JsonResponse
    {
        $status = $this->payments->handleWebhook($provider, $request);

        return response()->json(['ok' => true], $status);
    }
}
