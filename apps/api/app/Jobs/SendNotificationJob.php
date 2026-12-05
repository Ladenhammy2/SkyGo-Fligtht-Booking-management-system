<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Notifications\Contracts\SmsGateway;
use App\Domain\Notifications\Enums\OutboxStatus;
use App\Models\NotificationLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Claim-then-send outbox delivery — retries bounded, state is durable. */
class SendNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $notificationId) {}

    public function handle(SmsGateway $sms): void
    {
        // claim: only one worker flips queued → claimed
        $claimed = DB::table('notifications')
            ->where('id', $this->notificationId)
            ->where('status', OutboxStatus::Queued->value)
            ->update([
                'status' => OutboxStatus::Claimed->value,
                'claimed_by' => config('hostname', 'worker'),
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => now('UTC'),
            ]);
        if ($claimed === 0) {
            return;
        }

        $n = NotificationLog::query()->withoutGlobalScopes()->findOrFail($this->notificationId);

        try {
            if ($n->channel === 'sms') {
                $sms->send($n->recipient, $n->body);
            } else {
                Mail::raw($n->body, function ($m) use ($n): void {
                    $m->to($n->recipient)->subject($n->subject ?? 'SkyGo notification');
                });
            }
            $n->update(['status' => OutboxStatus::Sent, 'sent_at' => now('UTC'), 'last_error' => null]);
        } catch (\Throwable $e) {
            $n->update([
                'status' => $this->attempts() >= $this->tries ? OutboxStatus::Failed : OutboxStatus::Queued,
                'last_error' => mb_substr($e->getMessage(), 0, 2000),
                'claimed_by' => null,
            ]);
            throw $e; // let the queue count the attempt
        }
    }
}
