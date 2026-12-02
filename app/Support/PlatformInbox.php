<?php

namespace App\Support;

use App\Models\PlatformInboxMessage;
use App\Models\PlatformSettings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * the one door into the inbox. Feeds call these; nothing
 * inserts into platform_inbox_messages directly.
 */
class PlatformInbox
{
    /** A message from a person. Emails Josh at the dashboard alert address. */
    public static function message(string $kind, array $data): ?PlatformInboxMessage
    {
        try {
            $row = PlatformInboxMessage::create([
                'kind'       => $kind,
                'status'     => 'new',
                'tenant_id'  => $data['tenant_id']  ?? null,
                'name'       => $data['name']       ?? null,
                'email'      => $data['email']      ?? null,
                'phone'      => $data['phone']      ?? null,
                'company'    => $data['company']    ?? null,
                'subject'    => $data['subject']    ?? null,
                'body'       => $data['body']       ?? null,
                'source_url' => $data['source_url'] ?? null,
                'meta'       => $data['meta']       ?? null,
                'ip'         => $data['ip']         ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::error('PlatformInbox::message failed', ['kind' => $kind, 'error' => $e->getMessage()]);
            return null;
        }

        self::notify(
            '[Intake] ' . ($data['subject'] ?: ucfirst(str_replace('_', ' ', $kind)) . ' from ' . ($data['name'] ?? 'someone')),
            self::renderNotice($row)
        );

        return $row;
    }

    /** The platform telling you something. No email here — the feed that raised it decides that. */
    public static function alert(array $data): ?PlatformInboxMessage
    {
        try {
            return PlatformInboxMessage::create([
                'kind'      => PlatformInboxMessage::KIND_ALERT,
                'status'    => 'new',
                'tenant_id' => $data['tenant_id'] ?? null,
                'subject'   => $data['subject']   ?? 'Alert',
                'body'      => $data['body']      ?? null,
                'ref_id'    => $data['ref_id']    ?? null,
                'meta'      => $data['meta']      ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::error('PlatformInbox::alert failed', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * MARKER-SIGNUP-ALERT: a shop signed up on its own. Lands in the Inbox and
     * emails the dashboard alert address straight away. Never throws —
     * a signup must not fail because the alert did.
     */
    public static function signupAlert(\App\Models\Tenant $tenant, \App\Models\Tenant\TenantUser $owner, bool $withCard): void
    {
        try {
            if ($tenant->is_demo ?? false) {
                return;
            }
            $plan = ucfirst((string) ($tenant->plan_tier ?: 'starter'));
            $url  = 'https://' . config('intake.domain', 'intake.works') . '/admin/tenants/' . $tenant->id . '/edit';
            $subject = 'New shop signed up: ' . $tenant->name;
            $body = implode("\n", array_filter([
                'Shop: ' . $tenant->name . ' (' . $tenant->subdomain . '.' . config('intake.domain', 'intake.works') . ')',
                'Owner: ' . $owner->name,
                'Email: ' . $owner->email,
                $owner->phone ? 'Phone: ' . $owner->phone : null,
                'Plan: ' . $plan . ($withCard ? ' · card on file' : ' · no card'),
                '',
                'Open in master admin: ' . $url,
            ], fn ($l) => $l !== null));

            self::alert([
                'tenant_id' => $tenant->id,
                'subject'   => $subject,
                'body'      => $body,
                'ref_id'    => 'signup:' . $tenant->id,
                'meta'      => ['type' => 'signup', 'with_card' => $withCard, 'plan' => $tenant->plan_tier],
            ]);
            self::notify('[Intake] ' . $subject, $body);
        } catch (\Throwable $e) {
            Log::warning('PlatformInbox signupAlert failed', ['tenant_id' => $tenant->id ?? null, 'error' => $e->getMessage()]);
        }
    }

    public static function unreadCount(): int
    {
        try {
            return PlatformInboxMessage::unread()->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** The address on the master-admin dashboard's alert setting. */
    public static function notifyAddress(): ?string
    {
        try {
            return PlatformSettings::current()->alert_500_email ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * MARKER-REPLY-ALERT: a real reply on one of Intake's own threads (a
     * prospect or anyone answering a platform email) emails the alert address.
     */
    public static function replyAlert(PlatformInboxMessage $m, string $from, string $body): void
    {
        $who = trim((string) ($m->name ?: $from));
        if ($m->company && $m->company !== $m->name) $who .= ' at ' . $m->company;
        $url = 'https://' . config('intake.domain', 'intake.works') . '/admin/inbox?tab=messages&show=open&id=' . $m->id;
        self::notify($who . ' replied: ' . ($m->subject ?: 'your email'),
            mb_strimwidth(trim($body), 0, 800, '…') . "\n\nFrom: " . $from . "\nOpen the thread: " . $url);
    }

    protected static function notify(string $subject, string $body): void
    {
        $to = self::notifyAddress();
        if (! $to) {
            return;
        }
        try {
            Mail::raw($body, function ($m) use ($to, $subject) {
                $m->to($to)->subject($subject);
            });
        } catch (\Throwable $e) {
            Log::warning('PlatformInbox notify email failed', ['error' => $e->getMessage()]);
        }
    }

    protected static function renderNotice(PlatformInboxMessage $row): string
    {
        $lines = [];
        if ($row->name)    $lines[] = 'From: ' . $row->name;
        if ($row->email)   $lines[] = 'Email: ' . $row->email;
        if ($row->phone)   $lines[] = 'Phone: ' . $row->phone;
        if ($row->company) $lines[] = 'Company: ' . $row->company;
        if ($row->tenant_id) $lines[] = 'Tenant: ' . $row->tenant_id;
        $lines[] = '';
        $lines[] = (string) $row->body;
        $lines[] = '';
        $lines[] = 'Open the inbox: ' . url('/admin/inbox');
        return implode("\n", $lines);
    }
}
