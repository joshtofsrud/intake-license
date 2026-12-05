@extends('emails.layout')

@section('body')
@php
  // MARKER-UNIFIED-ADMIN: staff emails use Intake's own button colours
  // (master admin › Themes › Staff emails), not the shop's brand colour.
  [$accent, $accentText] = \App\Support\AdminLook::emailAccent();
@endphp

<p style="font-size:18px;font-weight:700;margin:0 0 16px;letter-spacing:-.01em">
  Reset your password
</p>

<p class="email-muted" style="margin:0 0 24px;color:#444">
  Hi {{ $user->name }}, you requested a password reset for your
  {{ $tenant->name }} staff account. Click the button below to set a new password.
</p>

{{-- CTA button --}}
<table cellpadding="0" cellspacing="0" style="margin:0 0 24px">
  <tr>
    <td style="border-radius:8px;background:{{ $accent }};background-image:linear-gradient({{ $accent }},{{ $accent }})">
      <a href="{{ $resetUrl }}"
        style="display:inline-block;padding:13px 28px;font-size:15px;font-weight:700;color:{{ $accentText }};text-decoration:none;border-radius:8px">
        Reset my password →
      </a>
    </td>
  </tr>
</table>

<p class="email-dim" style="font-size:13px;color:#888;margin:0 0 8px">
  Or copy this link into your browser:
</p>
<p class="email-panel email-dim" style="font-size:12px;color:#888;word-break:break-all;background:#f8f8f6;padding:10px 12px;border-radius:6px;margin:0 0 24px">
  {{ $resetUrl }}
</p>

<p class="email-dim" style="font-size:13px;color:#888;margin:0">
  This link expires in 60 minutes. If you didn't request a password reset,
  you can safely ignore this email — your password won't change.
</p>

@endsection
