<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SyncRolesRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Staff user administration. User has no global company scope (auth must
 * find users cross-tenant), so listing filters explicitly by context.
 */
class UserAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $companyId = app(CompanyContext::class)->companyId();

        $users = User::query()
            ->with(['roles:id,name', 'branch:id,name'])
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->when($request->filled('search'), fn ($q) => $q->where(function ($qq) use ($request): void {
                $term = '%'.$request->string('search')->trim().'%';
                $qq->where('name', 'like', $term)->orWhere('email', 'like', $term);
            }))
            ->when($request->filled('type'), fn ($q) => $q->where('type', (string) $request->string('type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->string('status')))
            ->when($request->filled('role'), fn ($q) => $q->role((string) $request->string('role')))
            ->orderBy('name')
            ->paginate((int) $request->integer('per_page', 25));

        return UserResource::collection($users)->response();
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->guardCompanyMembership($actor, $user);

        $validated = $request->validated();

        if (array_key_exists('status', $validated)) {
            if (! $actor->can('users.suspend')) {
                throw new AuthorizationException('Missing permission: users.suspend');
            }
            if ($user->id === $actor->id) {
                throw ValidationException::withMessages([
                    'status' => ['You cannot change your own status.'],
                ]);
            }
        }

        $user->update($validated);

        return (new UserResource($user->refresh()->load('roles')))->response();
    }

    public function syncRoles(SyncRolesRequest $request, User $user): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->guardCompanyMembership($actor, $user);

        $roles = $request->validated('roles', []);

        // super-admin can only be granted/revoked by a super-admin.
        if (! $actor->isSuperAdmin()
            && ($user->hasRole('super-admin') || in_array('super-admin', $roles, true))) {
            throw new AuthorizationException('Only a super-admin can touch the super-admin role.');
        }

        $user->syncRoles($roles);

        return (new UserResource($user->refresh()->load('roles')))->response();
    }

    public function rolesIndex(): JsonResponse
    {
        return response()->json([
            'data' => Role::query()->orderBy('name')->pluck('name'),
        ]);
    }

    private function guardCompanyMembership(User $actor, User $target): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        if ($target->company_id !== $actor->company_id) {
            throw new AuthorizationException('User belongs to another company.');
        }
    }
}
