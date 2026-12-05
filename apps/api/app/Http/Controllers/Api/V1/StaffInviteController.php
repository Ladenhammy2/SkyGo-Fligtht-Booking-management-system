<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Http\Controllers\Controller;
use App\Http\Requests\AcceptStaffInviteRequest;
use App\Http\Requests\StoreStaffInviteRequest;
use App\Http\Resources\StaffInviteResource;
use App\Models\StaffInvite;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffInviteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $invites = StaffInvite::query()
            ->with('inviter:id,name')
            ->orderByDesc('created_at')
            ->paginate((int) $request->integer('per_page', 25));

        return StaffInviteResource::collection($invites)->response();
    }

    public function store(StoreStaffInviteRequest $request): JsonResponse
    {
        $validated = $request->validated();
        /** @var User $user */
        $user = $request->user();

        // One live invite per email per company.
        $existing = StaffInvite::query()
            ->where('email', Str::lower($validated['email']))
            ->whereNull('accepted_at')
            ->get()
            ->first(fn (StaffInvite $i): bool => $i->isPending());

        if ($existing !== null) {
            throw ValidationException::withMessages([
                'email' => ['An active invite already exists for this email.'],
            ]);
        }

        ['plain' => $plain, 'invite' => $invite] = StaffInvite::issue([
            'company_id' => app(CompanyContext::class)->companyId(),
            'branch_id' => $validated['branch_id'] ?? null,
            'email' => Str::lower($validated['email']),
            'name' => $validated['name'] ?? null,
            'role' => $validated['role'],
            'invited_by' => $user->id,
        ]);
        AuditWriter::record('staff.invited', $invite);

        return response()->json([
            'data' => array_merge(
                (new StaffInviteResource($invite))->toArray($request),
                ['invite_url' => $this->inviteUrl($plain)],
            ),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ], 201);
    }

    public function destroy(StaffInvite $invite): JsonResponse
    {
        if (! $invite->isPending()) {
            throw ValidationException::withMessages([
                'invite' => ['Only pending invites can be revoked.'],
            ]);
        }

        AuditWriter::record('staff.invite_revoked', $invite);
        $invite->delete();

        return response()->json(['data' => ['message' => 'Invite revoked.']]);
    }

    /** Rotate the token + extend expiry; returns the fresh link. */
    public function resend(StaffInvite $invite): JsonResponse
    {
        if (! $invite->isPending()) {
            throw ValidationException::withMessages([
                'invite' => ['This invite is no longer pending.'],
            ]);
        }

        $plain = Str::random(48);
        $invite->update([
            'token' => hash('sha256', $plain),
            'expires_at' => now()->addDays(7),
        ]);
        AuditWriter::record('staff.invite_resent', $invite);

        return response()->json([
            'data' => [
                'invite' => (new StaffInviteResource($invite))->resolve(),
                'invite_url' => $this->inviteUrl($plain),
            ],
        ]);
    }

    /** Public: converts a pending invite into a staff account. */
    public function accept(AcceptStaffInviteRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $invite = StaffInvite::findByToken($validated['token']);

        if ($invite === null || ! $invite->isPending()) {
            throw ValidationException::withMessages([
                'token' => ['This invite is invalid, expired, or already used.'],
            ]);
        }

        $user = DB::transaction(function () use ($invite, $validated): User {
            // Re-check inside the transaction to defeat double-accept races.
            $fresh = StaffInvite::query()->whereKey($invite->id)->lockForUpdate()->first();
            if ($fresh === null || ! $fresh->isPending()) {
                throw ValidationException::withMessages([
                    'token' => ['This invite is invalid, expired, or already used.'],
                ]);
            }

            /** @var User $user */
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $invite->email,
                'password' => $validated['password'],
                'type' => UserType::Staff,
                'status' => UserStatus::Active,
                'company_id' => $invite->company_id,
                'branch_id' => $invite->branch_id,
                'password_changed_at' => now(),
            ]);
            $user->assignRole($invite->role);

            $fresh->update(['accepted_at' => now()]);

            return $user;
        });

        AuditWriter::record('staff.invite_accepted', $invite, null, ['user_id' => $user->id]);

        return response()->json([
            'data' => [
                'message' => 'Invite accepted. You can now sign in.',
                'email' => $user->email,
            ],
        ], 201);
    }

    private function inviteUrl(string $plain): string
    {
        return rtrim((string) config('skygo.urls.admin'), '/').'/invite?token='.$plain;
    }
}
