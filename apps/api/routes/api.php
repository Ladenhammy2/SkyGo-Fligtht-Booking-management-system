<?php

use App\Http\Controllers\Api\V1\ApprovalController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\ContextController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\RoleAdminController;
use App\Http\Controllers\Api\V1\StaffInviteController;
use App\Http\Controllers\Api\V1\UserAdminController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/health', HealthController::class)->name('health');

    // Public: invite acceptance (findByToken bypasses company scope —
    // the token IS the authorization).
    Route::post('/staff-invites/accept', [StaffInviteController::class, 'accept'])
        ->name('staff-invites.accept');

    Route::middleware('auth:sanctum')->group(function (): void {
        // Self
        Route::get('/me', [MeController::class, 'show'])->name('me');
        Route::get('/me/sessions', [MeController::class, 'sessions'])->name('me.sessions');
        Route::delete('/me/sessions/{token}', [MeController::class, 'revokeSession'])
            ->name('me.sessions.revoke');
        Route::get('/me/login-history', [MeController::class, 'loginHistory'])
            ->name('me.login-history');

        // Context switcher (top bar)
        Route::get('/context/options', [ContextController::class, 'options'])
            ->name('context.options');
        Route::post('/context/switch', [ContextController::class, 'switch'])
            ->name('context.switch');

        // Staff invites
        Route::middleware('permission:staff.invite')->group(function (): void {
            Route::get('/staff-invites', [StaffInviteController::class, 'index'])
                ->name('staff-invites.index');
            Route::post('/staff-invites', [StaffInviteController::class, 'store'])
                ->name('staff-invites.store');
        });
        Route::delete('/staff-invites/{invite}', [StaffInviteController::class, 'destroy'])
            ->middleware('permission:staff.revoke')->name('staff-invites.destroy');
        Route::post('/staff-invites/{invite}/resend', [StaffInviteController::class, 'resend'])
            ->middleware('permission:staff.invite')->name('staff-invites.resend');

        // Users & roles
        Route::get('/users', [UserAdminController::class, 'index'])
            ->middleware('permission:users.view')->name('users.index');
        Route::patch('/users/{user}', [UserAdminController::class, 'update'])
            ->middleware('permission:users.update')->name('users.update');
        Route::put('/users/{user}/roles', [UserAdminController::class, 'syncRoles'])
            ->middleware('permission:roles.manage')->name('users.roles.sync');
        Route::get('/users/roles', [UserAdminController::class, 'rolesIndex'])
            ->middleware('permission:roles.view')->name('users.roles.index');

        Route::get('/roles', [RoleAdminController::class, 'index'])
            ->middleware('permission:roles.view')->name('roles.index');
        Route::get('/roles/permissions', [RoleAdminController::class, 'permissions'])
            ->middleware('permission:roles.view')->name('roles.permissions');
        Route::put('/roles/{role}/permissions', [RoleAdminController::class, 'updatePermissions'])
            ->middleware('permission:roles.manage')->name('roles.permissions.update');

        // Tenancy
        Route::get('/companies', [CompanyController::class, 'index'])
            ->middleware('permission:companies.view')->name('companies.index');
        Route::post('/companies', [CompanyController::class, 'store'])
            ->middleware('permission:companies.manage')->name('companies.store');
        Route::get('/companies/{company}', [CompanyController::class, 'show'])
            ->middleware('permission:companies.view')->name('companies.show');
        Route::patch('/companies/{company}', [CompanyController::class, 'update'])
            ->middleware('permission:companies.manage')->name('companies.update');

        Route::get('/branches', [BranchController::class, 'index'])
            ->middleware('permission:branches.view')->name('branches.index');
        Route::post('/branches', [BranchController::class, 'store'])
            ->middleware('permission:branches.manage')->name('branches.store');
        Route::patch('/branches/{branch}', [BranchController::class, 'update'])
            ->middleware('permission:branches.manage')->name('branches.update');
        Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])
            ->middleware('permission:branches.manage')->name('branches.destroy');

        // Audit & approvals
        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('permission:audit.view')->name('audit-logs.index');

        Route::get('/approvals', [ApprovalController::class, 'index'])
            ->middleware('permission:approvals.view')->name('approvals.index');
        Route::post('/approvals', [ApprovalController::class, 'store'])
            ->middleware('permission:approvals.request')->name('approvals.store');
        Route::post('/approvals/{approval}/approve', [ApprovalController::class, 'approve'])
            ->middleware('permission:approvals.act')->name('approvals.approve');
        Route::post('/approvals/{approval}/reject', [ApprovalController::class, 'reject'])
            ->middleware('permission:approvals.act')->name('approvals.reject');
        Route::post('/approvals/{approval}/cancel', [ApprovalController::class, 'cancel'])
            ->middleware('permission:approvals.request')->name('approvals.cancel');
    });
});
