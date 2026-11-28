<?php

namespace App\Services\Tenant;

use App\Models\Tenant;
use App\Models\Tenant\TenantCustomer;
use App\Models\Tenant\TenantNotificationLog;
use App\Services\EmailService;
use Illuminate\Support\Facades\Log;

/**
 * MARKER-REFUND-EMAIL: tells a customer they were refunded.
 *
 * Used by every refund that isn't an online order (those have their own
 * "Refund issued" email): work order refunds, register returns and refunds
 * without a sale. Respects the shop's "Refund issued" switch under
 * Communication, and a per-refund "Email the customer" tick. Fail-open: a
 * refund is never undone because its email didn't go.
 */
class RefundNotice
{
    /** what the customer is told about where the money went; null = no email (nothing went back) */
    public static function moneyLine(string $method): ?string
    {
        return match ($method) {
            'card'          => 'It goes back to your card and can take 5–10 business days to show up.',
            'cash'          => 'It was refunded in cash.',
            'check'         => 'It was refunded by check.',
            'store_credit'  => 'It was issued as store credit.',
            'gift_card'     => 'It was put on a gift card.',
            'even_exchange' => null,
            default         => 'It was refunded to you.',
        };
    }

    /**
     * @param string $forLine what it was for, e.g. "work order RA-1042" or "receipt #1088"; '' for none
     * @param string $relatedType/$relatedId for the message log
     */
    public static function send(Tenant $tenant, ?TenantCustomer $customer, int $cents, string $method, string $forLine,
                                bool $wanted, string $relatedType, string $relatedId): void
    {
        $cents = abs($cents);
        $to = trim((string) ($customer?->email ?? ''));
        $log = fn (string $status, ?string $why, string $recipient = '') => TenantNotificationLog::record([
            'tenant_id' => $tenant->id, 'event_type' => 'refund_issued', 'channel' => 'email',
            'recipient' => $recipient ?: ($to ?: '(none)'), 'related_type' => $relatedType, 'related_id' => $relatedId,
            'status' => $status, 'error_message' => $why, 'template_key' => 'refund_issued',
        ]);

        try {
            $money = self::moneyLine($method);
            if ($cents === 0 || $money === null) return;            // nothing went back to them
            if (! $wanted) { $log('skipped', 'staff chose not to email'); return; }
            if (! $tenant->notificationEnabled('refund_issued_email')) { $log('skipped', 'disabled by tenant'); return; }
            if ($to === '') { $log('skipped', 'no email available'); return; }
            if (\App\Models\Tenant\TenantEmailSuppression::isSuppressed($tenant->id, $to)) { $log('skipped', 'address suppressed'); return; }

            (new EmailService($tenant))->send('refund_issued', $to, [
                'first_name' => $customer?->first_name ?: 'there',
                'amount'     => '$' . number_format($cents / 100, 2),
                'money_line' => $money,
                'for_line'   => $forLine !== '' ? ' for your ' . $forLine : '',
                'date'       => now($tenant->timezone())->format('M j, Y'),
                'shop_name'  => $tenant->name,
            ]);
            $log('sent', null);
        } catch (\Throwable $e) {
            Log::error('refund_email_failed', ['tenant_id' => $tenant->id, 'related' => $relatedType . ':' . $relatedId, 'error' => $e->getMessage()]);
            try { $log('failed', $e->getMessage()); } catch (\Throwable) {}
        }
    }
}
