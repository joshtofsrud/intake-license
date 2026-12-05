<?php

namespace App\Support;

use App\Models\Tenant\TenantAppointment;
use App\Models\Tenant\TenantCustomer;

/**
 * MARKER-MESSAGE-COMPOSER: what the in-page composer needs to write to a
 * customer through the Unified Inbox (tenant._message_composer). Null when the
 * shop has no inbox, this person can't open it, or there is no customer record
 * to thread to: the page then falls back to the device's own app.
 */
class MessageTarget
{
    public static function available(): bool
    {
        $tenant = function_exists('tenant') ? tenant() : null;
        $user = auth('tenant')->user();

        return (bool) ($tenant?->unified_inbox_enabled) && (! $user || $user->canAccessSection('inbox'));
    }

    public static function forCustomer(?TenantCustomer $c, array $about = []): ?array
    {
        if (! $c || ! self::available() || (! $c->phone && ! $c->email)) {
            return null;
        }

        return array_filter([
            'customerId' => $c->id,
            'name'       => $c->fullName(),
            'phone'      => $c->phone ?: null,
            'email'      => $c->email ?: null,
            'sms'        => $c->sms_opt_out_at === null,
        ] + $about, fn ($v) => $v !== null);
    }

    public static function forAppointment(TenantAppointment $a): ?array
    {
        return self::forCustomer($a->customer, [
            'aboutType'  => 'appointment',
            'aboutId'    => $a->id,
            'aboutLabel' => 'work order ' . $a->ra_number,
        ]);
    }

    /** The attribute value as JSON; Blade's {{ }} escapes it for the attribute. */
    public static function attr(?array $t, ?string $channel = null): string
    {
        if (! $t) {
            return '';
        }
        if ($channel) {
            $t['channel'] = $channel;
        }

        return json_encode($t);
    }
}
