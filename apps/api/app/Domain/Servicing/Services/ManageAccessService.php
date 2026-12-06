<?php

declare(strict_types=1);

namespace App\Domain\Servicing\Services;

use App\Domain\Notifications\Services\NotificationService;
use App\Models\Booking;
use App\Models\BookingOtp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Guest servicing access: pnr+surname is the knowledge credential
 * (uniform errors, strict throttle at the route); sensitive actions
 * additionally need an email-OTP-verified manage_token — or a signed-in
 * customer who owns the booking.
 */
class ManageAccessService
{
    public const OTP_TTL_MINUTES = 10;

    public const MANAGE_TTL_MINUTES = 60;

    private const MAX_OTP_ATTEMPTS = 5;

    public function __construct(private NotificationService $notifications) {}

    /**
     * Uniform lookup — caller returns the same 404 regardless of which
     * factor was wrong (enumeration resistance).
     */
    public function lookup(string $pnr, string $surname): ?Booking
    {
        $booking = Booking::query()->withoutGlobalScopes()
            ->where('pnr', strtoupper(trim($pnr)))
            ->with('passengers')
            ->first();
        if ($booking === null) {
            return null;
        }

        $match = $booking->passengers
            ->contains(fn ($p) => Str::lower((string) $p->last_name) === Str::lower(trim($surname)));

        return $match ? $booking : null;
    }

    /**
     * Step-up auth for sensitive actions: true when the caller holds the
     * guest access_token AND (owns the booking or carries a verified
     * manage_token).
     */
    public function assertActionScope(Booking $booking, Request $request): void
    {
        $user = $request->user();
        if ($user !== null && $booking->user_id === $user->id) {
            return; // owner — authenticated is enough
        }

        $presented = (string) $request->query('manage_token', $request->input('manage_token', ''));
        abort_unless(
            $presented !== ''
            && $booking->manage_token_hash !== null
            && hash_equals((string) $booking->manage_token_hash, hash('sha256', $presented))
            && $booking->manage_token_expires_at !== null
            && $booking->manage_token_expires_at->isFuture(),
            403, 'Sensitive changes need a verification code — request one by email.'
        );
    }

    /** Issue a 6-digit code to the booking contact (uniform response upstream). */
    public function sendOtp(Booking $booking): void
    {
        BookingOtp::query()->where('booking_id', $booking->id)
            ->whereNull('consumed_at')->update(['consumed_at' => now('UTC')]);

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        BookingOtp::query()->create([
            'booking_id' => $booking->id,
            'code_hash' => hash('sha256', $code),
            'expires_at' => now('UTC')->addMinutes(self::OTP_TTL_MINUTES),
        ]);

        $this->notifications->queue(
            $booking->company_id, 'email', (string) $booking->contact_email,
            'manage_otp', ['pnr' => $booking->pnr, 'code' => $code],
            $booking->id,
        );
    }

    /** Verify a code → mint a manage_token (returned once, hash stored). */
    public function verifyOtp(Booking $booking, string $code): ?string
    {
        $otp = BookingOtp::query()->where('booking_id', $booking->id)
            ->whereNull('consumed_at')->latest('id')->first();
        if ($otp === null || $otp->expires_at->isPast() || $otp->attempts >= self::MAX_OTP_ATTEMPTS) {
            return null;
        }

        if (! hash_equals($otp->code_hash, hash('sha256', $code))) {
            $otp->increment('attempts');

            return null;
        }

        $otp->update(['consumed_at' => now('UTC')]);
        $token = Str::random(48);
        $booking->update([
            'manage_token_hash' => hash('sha256', $token),
            'manage_token_expires_at' => now('UTC')->addMinutes(self::MANAGE_TTL_MINUTES),
        ]);

        return $token;
    }
}
