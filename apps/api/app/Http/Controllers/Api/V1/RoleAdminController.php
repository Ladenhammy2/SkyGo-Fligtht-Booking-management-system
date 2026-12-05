<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RoleResource;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleAdminController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = Role::query()
            ->with('permissions:id,name')
            ->orderBy('name')
            ->get();

        // Role::users() resolves its model via the *default* guard — under
        // a sanctum-authed request that guard has no provider (NULL → crash).
        // Count through the pivot table directly instead.
        $counts = DB::table(config('permission.table_names.model_has_roles', 'model_has_roles'))
            ->selectRaw('role_id, COUNT(*) as c')
            ->groupBy('role_id')
            ->pluck('c', 'role_id');

        foreach ($roles as $role) {
            $role->setAttribute('users_count', (int) ($counts[$role->id] ?? 0));
        }

        return RoleResource::collection($roles)->response();
    }

    /** Full permission catalogue, grouped by entity for the matrix UI. */
    public function permissions(): JsonResponse
    {
        $permissions = Permission::query()->orderBy('name')->pluck('name')
            ->groupBy(fn (string $name): string => explode('.', $name)[0]);

        return response()->json(['data' => $permissions]);
    }

    public function updatePermissions(Request $request, Role $role): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($role->name === 'super-admin') {
            throw new AuthorizationException('The super-admin role is immutable.');
        }

        $validated = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', Rule::in(Permission::query()->pluck('name'))],
        ]);

        $role->syncPermissions($validated['permissions']);

        return (new RoleResource($role->refresh()->load('permissions:id,name')))->response();
    }
}
