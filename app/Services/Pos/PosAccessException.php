<?php

namespace App\Services\Pos;

use RuntimeException;

/**
 * MARKER-POS-ACCESS-PAUSE: the Connected POS refused Intake outright (signed out,
 * missing permission, or the account isn't paid / its trial ended). Trying again
 * won't help, so the connection is paused as "needs attention" instead of being
 * retried every minute. Check connection or Reconnect brings it back.
 */
class PosAccessException extends RuntimeException
{
    public static function fromStatus(int $status, string $detail = ''): self
    {
        $msg = match ($status) {
            401     => 'Your Connected POS no longer accepts Intake\'s access. Reconnect to fix it.',
            402     => 'Your Connected POS account isn\'t active — its trial or subscription may have ended (HTTP 402). Reading and sending are paused; once the account is active again, click Check connection.',
            403     => 'Your Connected POS refused this request — the connection is missing a permission. Check the scopes in master admin, then reconnect.',
            default => 'Your Connected POS refused Intake (HTTP ' . $status . ').',
        };

        return new self($detail !== '' && $status === 402 ? $msg . ' (' . $detail . ')' : $msg, $status);
    }

    public static function handles(int $status): bool
    {
        return in_array($status, [401, 402, 403], true);
    }
}
