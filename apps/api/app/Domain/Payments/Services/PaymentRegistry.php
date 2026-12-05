<?php

declare(strict_types=1);

namespace App\Domain\Payments\Services;

use App\Domain\Payments\Contracts\PaymentProvider;
use App\Domain\Payments\Providers\FakePayment;
use App\Domain\Payments\Providers\HostedCardPayment;
use App\Domain\Payments\Providers\MomoPayment;
use App\Domain\Payments\Providers\OfflinePayment;
use Illuminate\Support\Str;

/** Provider registry — resolves rails by key and filters by market. */
class PaymentRegistry
{
    /** @var array<string, PaymentProvider> */
    private array $providers;

    public function __construct()
    {
        $all = [
            new OfflinePayment,
            new FakePayment,
            new MomoPayment,
            new HostedCardPayment,
        ];
        $enabled = (array) config('payments.enabled', []);

        $this->providers = collect($all)
            ->filter(fn (PaymentProvider $p) => in_array($p->key(), $enabled, true))
            ->keyBy(fn (PaymentProvider $p) => $p->key())
            ->all();
    }

    public function get(string $key): ?PaymentProvider
    {
        return $this->providers[$key] ?? null;
    }

    /**
     * Methods a guest may choose for this market.
     *
     * @return list<array{key: string, method: string, label: string}>
     */
    public function methodsFor(string $currency, ?string $country): array
    {
        $out = [];
        foreach ($this->providers as $p) {
            if (! $p->supports($currency, $country)) {
                continue;
            }
            $out[] = [
                'key' => $p->key(),
                'method' => $p->method(),
                'label' => Str::headline($p->method()),
            ];
        }

        return $out;
    }
}
