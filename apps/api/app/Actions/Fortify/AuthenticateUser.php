<?php

namespace App\Actions\Fortify;

use App\Domain\Identity\Enums\UserStatus;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

/**
 * Custom Fortify credential check. Adds: suspended-account denial,
 * per-user failed-attempt counting with timed lockout, and a login-history
 * row for every outcome. (Fortify's rate limiter still throttles on top.)
 */
class AuthenticateUser
{
    public function __invoke(Request $request): ?User
    {
        $email = Str::lower((string) $request->input(Fortify::username()));
        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();

        if ($user?->isLocked()) {
            throw ValidationException::withMessages([
                'email' => ['This account is temporarily locked. Try again later.'],
            ]);
        }

        if ($user !== null && $user->status === UserStatus::Suspended) {
            throw ValidationException::withMessages([
                'email' => ['This account is suspended. Contact support.'],
            ]);
        }

        $valid = $user !== null
            && Hash::check((string) $request->input('password'), (string) $user->password);

        if (! $valid) {
            if ($user !== null) {
                $this->recordFailure($user, $request);
            }

            return null;
        }

        // System-managed columns are deliberately outside $fillable.
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();
        $this->history($user, $request, true);

        return $user;
    }

    private function recordFailure(User $user, Request $request): void
    {
        $user->increment('failed_login_attempts');
        $this->history($user, $request, false);

        if ($user->failed_login_attempts >= (int) config('skygo.auth.max_attempts', 5)) {
            $user->forceFill([
                'locked_until' => now()->addMinutes((int) config('skygo.auth.lock_minutes', 15)),
            ])->save();
        }
    }

    private function history(User $user, Request $request, bool $success): void
    {
        LoginHistory::query()->create([
            'user_id' => $user->id,
            'success' => $success,
            'via' => $user->isStaff() ? 'staff' : 'customer',
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
