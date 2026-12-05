<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Services;

use App\Jobs\SendNotificationJob;
use App\Models\Booking;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;

/**
 * Outbox notifications — queueFor() writes durable `notifications`
 * rows; SendNotificationJob claims + delivers them. Template bodies
 * interpolate {{var}} placeholders.
 */
class NotificationService
{
    /**
     * Queue the standard booking notifications (email always, SMS when a
     * phone exists and an sms template is defined).
     *
     * @param  array<string, string>  $vars
     */
    public function queueBooking(Booking $booking, string $key, array $vars = []): void
    {
        $vars += [
            'pnr' => (string) $booking->pnr,
            'email' => (string) $booking->contact_email,
            'total' => number_format($booking->total_minor / 100, 2).' '.$booking->currency_code,
        ];

        $this->queue($booking->company_id, 'email', (string) $booking->contact_email, $key, $vars, $booking->id);

        if ($booking->contact_phone) {
            $this->queue($booking->company_id, 'sms', (string) $booking->contact_phone, $key, $vars, $booking->id);
        }
    }

    /** @param  array<string, string>  $vars */
    public function queue(int $companyId, string $channel, string $recipient, string $key, array $vars = [], ?int $bookingId = null): ?NotificationLog
    {
        $tpl = NotificationTemplate::query()->withoutGlobalScopes()
            ->where(function ($q) use ($companyId): void {
                $q->where('company_id', $companyId)->orWhereNull('company_id');
            })
            ->where('key', $key)->where('channel', $channel)->where('active', true)
            ->orderByRaw('company_id IS NULL') // company template wins over global
            ->first();

        if ($tpl === null) {
            return null; // no template → nothing to send (log stays clean)
        }

        $row = NotificationLog::query()->create([
            'company_id' => $companyId,
            'booking_id' => $bookingId,
            'channel' => $channel,
            'recipient' => $recipient,
            'template_key' => $key,
            'subject' => $tpl->subject !== null ? $this->render($tpl->subject, $vars) : null,
            'body' => $this->render($tpl->body, $vars),
            'payload' => $vars,
            'status' => 'queued',
        ]);

        SendNotificationJob::dispatch($row->id);

        return $row;
    }

    /** @param  array<string, string>  $vars */
    private function render(string $template, array $vars): string
    {
        return preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/',
            fn (array $m) => $vars[$m[1]] ?? $m[0],
            $template,
        ) ?? $template;
    }
}
