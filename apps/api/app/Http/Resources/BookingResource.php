<?php

namespace App\Http\Resources;

use App\Models\Booking;
use Illuminate\Http\Request;

/** @mixin Booking */
class BookingResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pnr' => $this->pnr,
            'access_token' => $this->when(
                $request->user() === null, // guests need it to re-fetch; staff views don't
                $this->access_token,
            ),
            'status' => $this->status->value,
            'payment_status' => $this->payment_status->value,
            'payment_method' => $this->payment_method,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'pax' => $this->pax,
            'currency_code' => $this->currency_code,
            'total_minor' => $this->total_minor,
            'hold_expires_at' => $this->hold_expires_at?->toISOString(),
            'hold_seconds_left' => $this->isHoldActive()
                ? max(0, now('UTC')->diffInSeconds($this->hold_expires_at, false))
                : 0,
            'passengers' => $this->whenLoaded('passengers', fn () => $this->passengers->map(fn ($p) => [
                'id' => $p->id,
                'seq' => $p->seq, 'type' => $p->type->value, 'title' => $p->title,
                'first_name' => $p->first_name, 'last_name' => $p->last_name,
                'dob' => $p->dob?->toDateString(), 'document_no' => $p->document_no,
                'assistance' => $p->assistance,
            ])->all()),
            'segments' => $this->whenLoaded('segments', fn () => $this->segments->map(fn ($s) => [
                'id' => $s->id, 'leg' => $s->leg,
                'flight' => new FlightResource($s->flight),
                'booking_class' => new BookingClassResource($s->bookingClass),
                'fare_minor' => $s->fare_minor,
                'hold' => $s->hold ? [
                    'id' => $s->hold->id, 'status' => $s->hold->status->value,
                    'expires_at' => $s->hold->expires_at->toISOString(),
                    'seats' => $s->hold->relationLoaded('seats')
                        ? $s->hold->seats->map(fn ($fs) => [
                            'id' => $fs->id, 'number' => $fs->seatNumber(),
                            'cabin' => $fs->cabin?->value, 'seat_type' => $fs->seat_type?->value,
                        ])->all()
                        : [],
                ] : null,
            ])->all()),
            'ancillaries' => $this->whenLoaded('ancillaries', fn () => $this->ancillaries->map(fn ($a) => [
                'id' => $a->id, 'ancillary_id' => $a->ancillary_id,
                'name' => $a->ancillary?->name, 'code' => $a->ancillary?->code,
                'category' => $a->ancillary?->category?->value,
                'booking_segment_id' => $a->booking_segment_id,
                'booking_passenger_id' => $a->booking_passenger_id,
                'status' => $a->status->value, 'emd_number' => $a->emd_number,
                'qty' => $a->qty, 'unit_minor' => $a->unit_minor,
                'total_minor' => $a->total_minor, 'meta' => $a->meta,
            ])->all()),
            'status_events' => $this->whenLoaded('statusEvents', fn () => $this->statusEvents->map(fn ($e) => [
                'from' => $e->from_status, 'to' => $e->to_status,
                'reason' => $e->reason, 'at' => $e->created_at?->toISOString(),
            ])->all()),
            'branch_id' => $this->branch_id,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
