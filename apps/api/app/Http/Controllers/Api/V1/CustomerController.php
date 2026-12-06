<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CustomerTraveller;
use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Customer self-service: profile, saved travellers, notification prefs,
 * privacy requests (GDPR-style export/erasure). Trips ride the existing
 * /me/bookings endpoint — no duplication here.
 */
class CustomerController extends Controller
{
    /** PATCH /me/profile — name/phone/locale. */
    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = Validator::validate($request->all(), [
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'locale' => ['nullable', 'string', 'max:10'],
        ]);
        $user->fill($data)->save();

        return response()->json(['data' => $user->refresh()]);
    }

    /** PUT /me/notification-prefs — opaque pref map, validated shallowly. */
    public function updatePrefs(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = Validator::validate($request->all(), [
            'marketing' => ['nullable', 'boolean'],
            'booking_updates' => ['nullable', 'boolean'],
            'disruption_alerts' => ['nullable', 'boolean'],
            'promos' => ['nullable', 'boolean'],
        ]);
        $user->notification_prefs = array_merge($user->notification_prefs ?? [], $data);
        $user->save();

        return response()->json(['data' => $user->notification_prefs]);
    }

    // ─── saved travellers ─────────────────────────────────────────────────

    public function travellers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $user->travellers()->orderBy('last_name')->orderBy('first_name')->get(),
        ]);
    }

    public function storeTraveller(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $this->validateTraveller($request);
        $data['user_id'] = $user->id;
        $data['company_id'] = $user->company_id;
        $row = CustomerTraveller::query()->withoutGlobalScopes()->create($data);

        return response()->json(['data' => $row], 201);
    }

    public function updateTraveller(Request $request, int $traveller): JsonResponse
    {
        $row = $this->ownTraveller($request, $traveller);
        $row->update($this->validateTraveller($request, true));

        return response()->json(['data' => $row->refresh()]);
    }

    public function destroyTraveller(Request $request, int $traveller): JsonResponse
    {
        $this->ownTraveller($request, $traveller)->delete();

        return response()->json(['data' => null]);
    }

    // ─── privacy ─────────────────────────────────────────────────────────

    public function privacyRequests(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $user->privacyRequests()->orderByDesc('id')->get(),
        ]);
    }

    /**
     * POST /me/privacy-requests — {type: export|erasure, note?}.
     * Export returns the request AND the export payload inline (the data
     * is the user's own); erasure queues for staff processing — bookings
     * hold financial records, so erasure = identity scrub after retention.
     */
    public function storePrivacyRequest(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = Validator::validate($request->all(), [
            'type' => ['required', Rule::in(PrivacyRequest::TYPES)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $dup = $user->privacyRequests()
            ->where('type', $data['type'])
            ->whereIn('status', ['pending', 'processing'])
            ->exists();
        abort_if($dup, 422, 'A '.$data['type'].' request is already in flight.');

        $payload = null;
        if ($data['type'] === 'export') {
            $payload = ['export' => $this->exportData($user)];
        }

        $row = PrivacyRequest::query()->withoutGlobalScopes()->create([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'type' => $data['type'],
            'status' => $data['type'] === 'export' ? 'completed' : 'pending',
            'payload' => $payload,
            'note' => $data['note'] ?? null,
            'processed_at' => $data['type'] === 'export' ? now('UTC') : null,
        ]);

        return response()->json(['data' => $row], 201);
    }

    // ─── internals ────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function validateTraveller(Request $request, bool $patch = false): array
    {
        $req = $patch ? 'sometimes' : 'required';

        return Validator::validate($request->all(), [
            'type' => [$req, 'in:ADT,CHD,INF'],
            'title' => ['nullable', 'string', 'max:10'],
            'first_name' => [$req, 'string', 'max:60'],
            'last_name' => [$req, 'string', 'max:60'],
            'dob' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'string', 'max:10'],
            'document_no' => ['nullable', 'string', 'max:40'],
            'document_expiry' => ['nullable', 'date', 'after:today'],
        ]);
    }

    private function ownTraveller(Request $request, int $id): CustomerTraveller
    {
        /** @var User $user */
        $user = $request->user();

        return $user->travellers()->withoutGlobalScopes()->whereKey($id)->firstOrFail();
    }

    /**
     * The export payload: identity + travellers + trips + request log.
     *
     * @return array<string, mixed>
     */
    private function exportData(User $user): array
    {
        $bookings = DB::table('bookings')->where('user_id', $user->id)
            ->get(['pnr', 'status', 'payment_status', 'contact_email', 'created_at']);

        return [
            'user' => [
                'name' => $user->name, 'email' => $user->email,
                'phone' => $user->phone, 'locale' => $user->locale,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'notification_prefs' => $user->notification_prefs,
            'travellers' => $user->travellers()->withoutGlobalScopes()
                ->get(['type', 'title', 'first_name', 'last_name', 'dob', 'document_no'])->toArray(),
            'bookings' => $bookings->toArray(),
        ];
    }
}
