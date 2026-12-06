<?php

namespace App\Domain\Pricing\Listeners;

use App\Domain\Identity\Events\ApprovalApproved;
use App\Models\Ancillary;
use App\Models\AncillaryPrice;
use App\Models\Discount;
use App\Models\Fare;
use App\Models\FareFamily;
use App\Models\PromoCode;
use App\Models\TaxRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Executes staged pricing payloads once the checker approves them.
 * Actions: pricing.<resource>.upsert / .delete
 * Payload: {attributes: {...}} or {id: n} for deletes; upserts carry id.
 */
class ApplyPricingApproval
{
    /** @var array<string, class-string<Model>> */
    private const MAP = [
        'fare_family' => FareFamily::class,
        'fare' => Fare::class,
        'tax_rule' => TaxRule::class,
        'discount' => Discount::class,
        'promo_code' => PromoCode::class,
        'ancillary' => Ancillary::class,
        'ancillary_price' => AncillaryPrice::class,
    ];

    public function handle(ApprovalApproved $event): void
    {
        $action = $event->request->action;
        if (! str_starts_with($action, 'pricing.')) {
            return;
        }
        [, $resource, $verb] = array_pad(explode('.', $action, 3), 3, '');
        $model = self::MAP[$resource] ?? null;
        if ($model === null) {
            throw ValidationException::withMessages([
                'action' => ["Unknown pricing approval action {$action}."],
            ]);
        }

        $payload = $event->request->payload;
        DB::transaction(function () use ($model, $verb, $payload): void {
            if ($verb === 'delete') {
                $row = $model::query()->withoutGlobalScopes()
                    ->whereKey($payload['id'])->firstOrFail();
                $row->delete();

                return;
            }
            if ($verb === 'bulk-upsert') {
                foreach (($payload['attributes']['rows'] ?? []) as $row) {
                    $row['company_id'] = $payload['company_id'] ?? ($row['company_id'] ?? null);
                    $model::query()->withoutGlobalScopes()->updateOrCreate(
                        [
                            'route_id' => $row['route_id'],
                            'fare_family_id' => $row['fare_family_id'],
                            'pax_type' => $row['pax_type'],
                            'trip_type' => $row['trip_type'],
                            'travel_from' => $row['travel_from'],
                        ],
                        $row,
                    );
                }

                return;
            }
            $attrs = $payload['attributes'] ?? [];
            // the requester's company context was captured at staging time
            $attrs['company_id'] = $payload['company_id'] ?? ($attrs['company_id'] ?? null);
            if ($model === AncillaryPrice::class) {
                unset($attrs['company_id']); // child of ancillary — no company column
            }
            $prices = null;
            if ($model === Ancillary::class && array_key_exists('prices', $attrs)) {
                $prices = $attrs['prices'];
                unset($attrs['prices']);
            }
            $id = $payload['id'] ?? null;
            if ($id !== null) {
                $model::query()->withoutGlobalScopes()->whereKey($id)->update($attrs);
                $row = $model::query()->withoutGlobalScopes()->findOrFail($id);
            } else {
                $row = $model::query()->withoutGlobalScopes()->create($attrs);
            }
            // ancillary upserts carry their price list as children — replace
            if ($prices !== null && $row instanceof Ancillary) {
                $row->prices()->delete();
                foreach ($prices as $p) {
                    $row->prices()->create($p);
                }
            }
        });
    }
}
