<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use Illuminate\Database\Seeder;

/** Global default notification templates (company_id null). */
class NotificationTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['booking_confirmed', 'email',
                'Your SkyGo booking {{pnr}} is confirmed',
                "Hello,\n\nYour booking {{pnr}} is confirmed and ticketed.\nTotal paid: {{total}}.\n\nYou can retrieve your itinerary and e-ticket any time with your PNR.\n\n— SkyGo Airways"],
            ['booking_confirmed', 'sms',
                null,
                'SkyGo: booking {{pnr}} confirmed & ticketed. Total {{total}}.'],
            ['payment_receipt', 'email',
                'Payment received for {{pnr}}',
                "We received your payment of {{total}} for booking {{pnr}}.\nYour receipt is attached to your booking documents.\n\n— SkyGo Airways"],
            ['payment_refunded', 'email',
                'Refund issued for {{pnr}}',
                "A refund was issued against booking {{pnr}} (payment {{ref}}).\n\n— SkyGo Airways"],
            ['hold_expiring', 'email',
                'Your seat hold {{pnr}} expires soon',
                "Your seats on booking {{pnr}} are held for a limited time — complete payment before the countdown ends.\n\n— SkyGo Airways"],
            ['manage_otp', 'email',
                'Your SkyGo verification code',
                "Your verification code for booking {{pnr}} is: {{code}}\nIt expires in 10 minutes. If you didn't request it, ignore this email.\n\n— SkyGo Airways"],
            ['booking_changed', 'email',
                'Your SkyGo booking {{pnr}} changed',
                "Hello,\n\nYour booking {{pnr}} was changed. Review the updated itinerary with your PNR.\n\n— SkyGo Airways"],
            ['refund_processed', 'email',
                'Refund processed for {{pnr}}',
                "Your refund {{ref}} of {{amount}} for booking {{pnr}} has been processed.\n\n— SkyGo Airways"],
            ['disruption_delay', 'email',
                'Flight {{flight}} delayed — booking {{pnr}}',
                "Hello,\n\nYour flight {{flight}} on {{date}} is delayed{{delay}}. {{reason}}\n\nManage your booking online with your PNR to see your options.\n\n— SkyGo Airways"],
            ['disruption_cancel', 'email',
                'Flight {{flight}} cancelled — booking {{pnr}}',
                "Hello,\n\nYour flight {{flight}} on {{date}} has been cancelled. {{reason}}\n\nPlease manage your booking online with your PNR to choose a new flight or request a refund.\n\n— SkyGo Airways"],
            ['disruption_rebooked', 'email',
                'You are rebooked — {{pnr}}',
                "Hello,\n\nYour booking {{pnr}} has been moved to flight {{flight}} on {{date}} at no extra cost.\nYour new itinerary is attached to your booking.\n\n— SkyGo Airways"],
            ['disruption_refunded', 'email',
                'Disruption refund issued — {{pnr}}',
                "Hello,\n\nYour booking {{pnr}} on cancelled flight {{flight}} was refunded in full ({{amount}}).\n\n— SkyGo Airways"],
        ];

        foreach ($rows as [$key, $channel, $subject, $body]) {
            NotificationTemplate::query()->withoutGlobalScopes()->firstOrCreate(
                ['company_id' => null, 'key' => $key, 'channel' => $channel, 'locale' => 'en'],
                ['subject' => $subject, 'body' => $body, 'active' => true],
            );
        }
    }
}
