<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Identity\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Staff queue for GDPR-style privacy requests. `export` requests self-serve
 * inline; `erasure` requests queue here for identity scrub after retention —
 * bookings' financial records are kept, identity fields are anonymized.
 */
class AdminPrivacyRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rows = PrivacyRequest::query()
            ->with('user:id,name,email,status')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->orderBy('status')->orderByDesc('id')
            ->paginate((int) $request->query('per_page', 25))
            ->withQueryString();

        return JsonResource::collection($rows)->response();
    }

    public function update(PrivacyRequest $privacyRequest, Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'processing', 'completed', 'rejected'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $terminal = in_array($data['status'], ['completed', 'rejected'], true);

        if ($data['status'] === 'completed' && $privacyRequest->type === 'erasure') {
            $user = $privacyRequest->user;
            if ($user !== null) {
                $this->scrubIdentity($user);
            }
        }

        $privacyRequest->update([
            'status' => $data['status'],
            'note' => $data['note'] ?? $privacyRequest->note,
            'processed_by' => $request->user()?->id,
            'processed_at' => $terminal ? now('UTC') : null,
        ]);

        return response()->json(['data' => $privacyRequest->refresh()->load('user:id,name,email,status')]);
    }

    /**
     * Identity scrub: anonymize PII, kill credentials + sessions, drop saved
     * travellers. Bookings/financial records are retained (legal record).
     */
    private function scrubIdentity(User $user): void
    {
        $user->update([
            'name' => 'Erased user',
            'email' => 'erased-'.$user->id.'@erased.invalid',
            'phone' => null,
            'password' => Hash::make(Str::random(64)),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'remember_token' => null,
            'notification_prefs' => null,
            'status' => UserStatus::Suspended,
        ]);
        $user->tokens()->delete();
        $user->travellers()->delete();
    }
}
