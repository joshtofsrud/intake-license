<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\TenantTrustedDevice;
use App\Models\Tenant\TenantRole;
use App\Models\Tenant\TenantUser;
use App\Services\DeviceTrustService;
use App\Services\PinService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * TeamController — single home for team + access management.
 *
 * Routes split into three groups:
 *   - List + per-person CRUD: /admin/team, /admin/team/{id}
 *   - Owner-only all-devices audit: /admin/team/devices
 *   - Owner-only sign-in policy: /admin/team/policy
 */
class TeamController extends Controller
{
    public function __construct(
        protected PinService $pins,
        protected DeviceTrustService $devicesSvc,
    ) {}

    // ───────────────────────────── List ─────────────────────────────

    // devices are tenant-scoped, no per-user counts.
    public function index()
    {
        $tenant = tenant();
        $members = TenantUser::where('tenant_id', $tenant->id)
            ->orderByRaw("FIELD(role,'owner','manager','staff')")
            ->orderBy('name')
            ->get();

        // MARKER-RESOURCE-TYPES: each member's calendar column, "not on team"
        // person columns, upcoming work per column (what a take-off must move)
        $resources = \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)->ordered()->get();
        $columnFor = $resources->whereNotNull('staff_user_id')->keyBy('staff_user_id');
        $orphans   = $resources->where('is_active', true)->whereNull('staff_user_id')
            ->filter(fn ($r) => $r->isPerson())->values();
        $upcoming  = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
            ->whereIn('resource_id', $resources->pluck('id'))
            ->where('appointment_date', '>=', $tenant->localToday()->toDateString())
            ->whereNotIn('status', ['cancelled', 'refunded', 'completed', 'shipped', 'closed'])
            ->selectRaw('resource_id, COUNT(*) AS n')->groupBy('resource_id')
            ->pluck('n', 'resource_id');
        $moveTargets = $resources->where('is_active', true)->values();
        $pendingInvites = \Illuminate\Support\Facades\DB::table('tenant_team_invites')
            ->where('tenant_id', $tenant->id)->whereNull('accepted_at')->where('expires_at', '>', now())
            ->pluck('tenant_user_id')->map(fn ($x) => (string) $x)->all();

        // MARKER-RESOURCE-LINK: same person on both sides (old invites never
        // touched the calendar) — offered as a Link, never joined automatically
        $orphanMatch = \App\Services\Tenant\TeamInviter::nameMatches(
            $orphans, $members, $columnFor->keys()->map(fn ($x) => (string) $x)->all());
        $memberMatch = collect($orphanMatch)->mapWithKeys(fn ($m, $rid) => [$m->id => $orphans->firstWhere('id', $rid)])->all();

        return view('tenant.team.index', compact('members', 'columnFor', 'orphans', 'upcoming', 'moveTargets', 'pendingInvites', 'orphanMatch', 'memberMatch'));
    }

    /**
     * MARKER-RESOURCE-TYPES: the Calendar switch on the Team list.
     * On  — reuse the member's column or make one (Person, linked).
     * Off — hide the column; upcoming work moves to the column picked.
     * History stays on the column either way.
     */
    public function calendar(Request $request, string $id)
    {
        $this->requireManager();
        $tenant = tenant();
        $member = TenantUser::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();
        $data   = $request->validate([
            'on'      => ['required', 'boolean'],
            'move_to' => ['nullable', 'uuid'],
        ]);

        $column = \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)
            ->where('staff_user_id', $member->id)->first();

        if ($request->boolean('on')) {
            // MARKER-RESOURCE-LINK: never make a second column for someone who
            // already has one under their name — ask first (the page offers Link)
            if (! $column && ! $request->boolean('new_column')) {
                $twin = \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)->whereNull('staff_user_id')
                    ->where('is_active', true)->bookable()->get()
                    ->first(fn ($r) => $r->isPerson() && mb_strtolower(trim($r->name)) === mb_strtolower(trim($member->name)));
                if ($twin) {
                    return response()->json(['ok' => false, 'match' => $twin->id,
                        'message' => "There's already a {$twin->name} column — link it or make a new one."], 409);
                }
            }
            if ($column) {
                $column->update(['is_active' => true, 'name' => $member->name]);
            } else {
                $maxSort = \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)->max('sort_order') ?? -1;
                $column = \App\Models\Tenant\TenantResource::create([
                    'tenant_id'     => $tenant->id,
                    'name'          => $member->name,
                    'color_hex'     => \App\Services\Tenant\TeamInviter::freeColor($tenant->id),
                    'type'          => 'staff',
                    'staff_user_id' => $member->id,
                    'sort_order'    => $maxSort + 1,
                    'is_active'     => true,
                ]);
            }
            return response()->json(['ok' => true, 'message' => "{$member->name} is on the calendar.",
                'color' => $column->color_hex, 'label' => $column->subtitle ?: 'On calendar']);
        }

        if (! $column || ! $column->is_active) {
            return response()->json(['ok' => true, 'message' => "{$member->name} is off the calendar."]);
        }

        $upcomingQ = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
            ->where('resource_id', $column->id)
            ->where('appointment_date', '>=', $tenant->localToday()->toDateString())
            ->whereNotIn('status', ['cancelled', 'refunded', 'completed', 'shipped', 'closed']);
        $count = (clone $upcomingQ)->count();

        if ($count > 0) {
            $target = ! empty($data['move_to'])
                ? \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)->where('is_active', true)
                    ->where('id', $data['move_to'])->where('id', '!=', $column->id)->first()
                : null;
            if (! $target) {
                return response()->json(['ok' => false, 'message' => "Pick where {$member->name}'s {$count} upcoming " . \Illuminate\Support\Str::plural('appointment', $count) . ' should go.'], 422);
            }
            $upcomingQ->update(['resource_id' => $target->id]);
        }

        $column->update(['is_active' => false]);

        return response()->json(['ok' => true, 'message' => "{$member->name} is off the calendar"
            . ($count ? " · {$count} moved to {$target->name}" : '') . '. History kept.']);
    }

    // ─────────────────────────── Invite ─────────────────────────────

    public function store(Request $request)
    {
        $this->requireManager();
        $tenant = tenant();

        $data = $request->validate([
            'name'         => ['required','string','max:255'],
            'email'        => ['required','email','max:255'],
            'role'         => ['required','in:owner,manager,staff'],
            'location_ids' => ['nullable','array'],
            'location_ids.*' => ['uuid'],
            // MARKER-RESOURCE-TYPES: put them on the calendar, or link the
            // existing "not on team" column that carries their name
            'calendar'         => ['nullable','boolean'],
            'link_resource_id' => ['nullable','uuid'],
        ]);

        try {
            [$newUser, $setupUrl] = app(\App\Services\Tenant\TeamInviter::class)
                ->invite($tenant, $data['name'], $data['email'], $data['role'], $data['location_ids'] ?? []);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $calendarNote = '';
        $link = ! empty($data['link_resource_id'])
            ? \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)
                ->where('id', $data['link_resource_id'])->whereNull('staff_user_id')->bookable()->first()
            : null;
        if ($link) {
            \App\Services\Tenant\TeamInviter::linkResource($link, $newUser);
            $calendarNote = ' Linked to their calendar column.';
        } elseif ($request->boolean('calendar')) {
            $maxSort = \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)->max('sort_order') ?? -1;
            \App\Models\Tenant\TenantResource::create([
                'tenant_id'     => $tenant->id,
                'name'          => $newUser->name,
                'color_hex'     => \App\Services\Tenant\TeamInviter::freeColor($tenant->id),
                'type'          => 'staff',
                'staff_user_id' => $newUser->id,
                'sort_order'    => $maxSort + 1,
                'is_active'     => true,
            ]);
            $calendarNote = ' Added to the calendar.';
        }

        // structured flash so the team page can render a
        // persistent, copyable link banner (not just a fading toast).
        return back()
            ->with('success', "Invite sent to {$newUser->name}." . $calendarNote)
            ->with('invite_url', $setupUrl)
            ->with('invite_name', $newUser->name)
            ->with('invite_email', $newUser->email);
    }

    // public setup page for an invited member (token-gated).
    public function setupForm(Request $request)
    {
        $token  = (string) $request->query('token', '');
        $userId = $token !== '' ? $this->inviteUserId($token) : null;
        if (! $userId) {
            return redirect()->route('tenant.login')
                ->withErrors(['email' => 'This setup link is invalid or has expired.']);
        }

        $user = TenantUser::where('tenant_id', tenant()->id)->find($userId);
        if (! $user) {
            return redirect()->route('tenant.login')
                ->withErrors(['email' => 'This setup link is no longer valid.']);
        }

        // first-open stamp for the banner.
        // tenant-scoped, and only once the user resolved.
        \Illuminate\Support\Facades\DB::table('tenant_team_invites')
            ->where('tenant_id', tenant()->id)
            ->where('token', $token)->whereNull('opened_at')
            ->update(['opened_at' => now(), 'updated_at' => now()]);

        return view('tenant.auth.setup', ['user' => $user, 'token' => $token]);
    }

    // complete setup: set password, activate, consume token.
    public function completeSetup(Request $request)
    {
        // PIN is set here, with the password. Required
        // whenever the PIN tier is on (an invite implies 2+ users, so it
        // will be for any Branded/Scale tenant).
        $request->validate([
            'token'    => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'pin'      => tenant()->pin_tier_active
                ? ['required', 'digits:4']
                : ['nullable', 'digits:4'],
        ]);

        $token  = $request->input('token');
        $userId = $this->inviteUserId($token);
        if (! $userId) {
            return back()->withErrors(['password' => 'This setup link is invalid or has expired.']);
        }

        $user = TenantUser::where('tenant_id', tenant()->id)->find($userId);
        if (! $user) {
            return back()->withErrors(['password' => 'This setup link is no longer valid.']);
        }

        $user->update([
            'password'  => Hash::make($request->input('password')),
            'is_active' => true,
        ]);

        // see validate() above.
        if ($request->filled('pin')) {
            $this->pins->setPin($user, $request->input('pin'));
        }
        \App\Support\TeamInvites::consume(tenant()->id, $token);

        // they just proved who they are by consuming a
        // single-use token and setting a password; making them sign in again
        // (and run the PIN gauntlet) is friction with no security upside.
        Auth::guard('tenant')->login($user);
        $request->session()->regenerate();
        $request->session()->put('last_pin_activity_at', now()->toIso8601String());
        $user->forceFill(['last_login_at' => now()])->save();

        // Location resolution (slim version of AuthController's branch —
        // invites always attach at least the default location).
        $locations = $user->activeLocations()->orderBy('is_default', 'desc')->orderBy('name')->get();
        if ($locations->count() === 1) {
            $request->session()->put('current_location_id', $locations->first()->id);
        } elseif ($locations->count() > 1) {
            return redirect()->route('tenant.select-location')->with('setup_complete', true);
        }

        return redirect()->route('tenant.dashboard')->with('setup_complete', true);
    }

    // ─────────────────────────── Detail ─────────────────────────────

    public function show(string $id)
    {
        $tenant = tenant();
        $member = TenantUser::where('tenant_id', $tenant->id)
            ->where('id', $id)->firstOrFail();

        $me = Auth::guard('tenant')->user();
        if ($member->id === $me->id) {
            return redirect()->route('tenant.account.index');
        }

        $this->requireManager();

        // devices are tenant-scoped, not per-user.
        $allLocations = $tenant->locations()->orderBy('sort_order')->get();
        $memberLocationIds = $member->locations()->pluck('tenant_locations.id')->all();

        // named roles for the role select
        TenantRole::ensureDefaults($tenant->id);
        $allRoles = TenantRole::where('tenant_id', $tenant->id)
            ->orderByDesc('is_system')
            ->orderByRaw("FIELD(name,'Owner','Manager','Staff')")
            ->orderBy('created_at')
            ->get();

        // activation-banner data for never-activated members
        $pendingInvite = null;
        $inviteStats   = null;
        if (! $member->is_active && $member->last_login_at === null) {
            $rows = \Illuminate\Support\Facades\DB::table('tenant_team_invites')
                ->where('tenant_id', $tenant->id)
                ->where('tenant_user_id', $member->id)
                ->orderByDesc('created_at')
                ->get();
            $pendingInvite = $rows->first(fn ($r) => $r->accepted_at === null && strtotime($r->expires_at) > time());
            $inviteStats = [
                'sends'   => $rows->count(),
                'last'    => $rows->first()?->created_at,
                'opened'  => $rows->whereNotNull('opened_at')->isNotEmpty(),
            ];
        }

        return view('tenant.team.show', [
            'member'            => $member,
            'allLocations'      => $allLocations,
            'memberLocationIds' => $memberLocationIds,
            'allRoles'          => $allRoles,
            'pendingInvite'     => $pendingInvite,
            'inviteStats'       => $inviteStats,
        ]);
    }

    // mint a fresh activation link for a member who
    // never completed setup; expires every older link.
    public function resendInvite(string $id)
    {
        $this->requireManager();
        $tenant = tenant();
        $member = TenantUser::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();

        if ($member->is_active || $member->last_login_at !== null) {
            return back()->with('error', 'This account is already active.');
        }

        \Illuminate\Support\Facades\DB::table('tenant_team_invites')
            ->where('tenant_id', $tenant->id)
            ->where('tenant_user_id', $member->id)
            ->whereNull('accepted_at')
            ->update(['expires_at' => now(), 'updated_at' => now()]);

        $token = Str::random(64);
        \Illuminate\Support\Facades\DB::table('tenant_team_invites')->insert([
            'tenant_id'      => $tenant->id,
            'tenant_user_id' => $member->id,
            'token'          => $token,
            'expires_at'     => now()->addDays(7),
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
        // the shop's own address (see Tenant::urlTo).
        $setupUrl = $tenant->urlTo('admin/team/setup', ['token' => $token]);

        $ledger = \App\Services\EmailLedger::begin($tenant->id, 'staff', $member->email, 'team_invite');
        try {
            $inviter = (string) (\Illuminate\Support\Facades\Auth::guard('tenant')->user()?->name ?? '');
            \Illuminate\Support\Facades\Mail::to($member->email)->send(
                new \App\Mail\TeamInvite($tenant, $member, $setupUrl, $inviter)
            );
            \App\Services\EmailLedger::markSent($ledger);
        } catch (\Throwable $e) {
            \App\Services\EmailLedger::void($ledger);
            \Illuminate\Support\Facades\Log::error('Team invite resend mail failed: ' . $e->getMessage());
        }

        return back()->with('success', "Activation email sent to {$member->email} — new link active, old link revoked.");
    }

    // ─────────── Admin-acting-on-other update operations ────────────

    public function update(Request $request, string $id)
    {
        $this->requireManager();
        $tenant  = tenant();
        $member  = TenantUser::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();
        $me      = Auth::guard('tenant')->user();
        $op      = $request->input('op');

        if ($member->id === $me->id) {
            return back()->with('error', 'Use your account page to edit yourself.');
        }

        // MARKER-SEC-AUDIT A02: a manager can't reset, edit, deactivate or unlock an owner
        if ($member->role === 'owner' && $me->role !== 'owner') {
            Log::warning('TEAM_OWNER_GUARD', ['tenant' => $tenant->id, 'actor' => $me->id, 'target' => $member->id, 'op' => $op]);
            return back()->with('error', 'Only an owner can change another owner’s account.');
        }

        switch ($op) {
            case 'update_account': {
                // phone was fillable and already used by
                // staff SMS alerts, but no admin screen ever exposed it.
                // Loose validation on purpose: people type numbers however
                // they like; digits are stripped only for tel:/sms: links.
                $data = $request->validate([
                    'name'  => ['required','string','max:255'],
                    'email' => ['required','email','max:255'],
                    'phone' => ['nullable','string','max:32'],
                ]);
                $data['phone'] = ($data['phone'] ?? '') === '' ? null : $data['phone'];
                // Email uniqueness within tenant
                $clash = TenantUser::where('tenant_id', $tenant->id)
                    ->where('email', $data['email'])
                    ->where('id', '!=', $member->id)->exists();
                if ($clash) {
                    return back()->with('error', 'Another member already uses that email.');
                }
                $member->update($data);
                return back()->with('success', 'Contact details saved.');
            }

            case 'change_role': {
                // roles are tenant_roles rows now. The legacy
                // enum shadows the named role (Owner->owner, Manager->manager,
                // everything else->staff) so isOwner()/isManager() keep working.
                if ($member->role === 'owner' && $me->role !== 'owner') {
                    return back()->with('error', "Only owners can change another owner's role.");
                }
                $data = $request->validate(['role_id' => ['required','uuid']]);
                $newRole = TenantRole::where('tenant_id', $tenant->id)
                    ->where('id', $data['role_id'])->firstOrFail();
                if ($newRole->isOwnerRole() && $me->role !== 'owner') {
                    return back()->with('error', 'Only owners can grant the Owner role.');
                }
                // don't claim a write that didn't happen.
                if ($member->role_id === $newRole->id) {
                    return back()->with('success', $member->name . ' already has the ' . $newRole->name . ' role — nothing changed.');
                }
                $enum = 'staff';
                if ($newRole->is_system && $newRole->name === 'Owner')   $enum = 'owner';
                if ($newRole->is_system && $newRole->name === 'Manager') $enum = 'manager';
                $member->update(['role' => $enum, 'role_id' => $newRole->id]);
                return back()->with('success', $member->name . " is now {$newRole->name}.");
            }

            case 'reset_password': {
                // No I/l/1/O/0: it gets read off a screen and typed by hand.
                $alphabet = str_split('abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789');
                $newPassword = '';
                for ($i = 0; $i < 12; $i++) $newPassword .= $alphabet[random_int(0, count($alphabet) - 1)];
                $member->update(['password' => Hash::make($newPassword)]);
                $member->setRememberToken(Str::random(60)); $member->save(); // other signed-in devices drop out
                Log::info('TEAM_PASSWORD_RESET', ['tenant' => $tenant->id, 'actor' => $me->id, 'target' => $member->id]);
                // MARKER-TEMP-PASSWORD: shown in a dialog that stays until closed (see _flash-modal)
                // ...and emailed, because a password read off a screen gets mistyped or lost.
                $emailed = false;
                $ledger = \App\Services\EmailLedger::begin($tenant->id, 'staff', $member->email, 'team_password_reset');
                try {
                    \Illuminate\Support\Facades\Mail::to($member->email)->send(
                        new \App\Mail\TeamPasswordReset($tenant, $member, $newPassword, $tenant->urlTo('admin/login'), (string) ($me->name ?? ''))
                    );
                    \App\Services\EmailLedger::markSent($ledger);
                    $emailed = true;
                } catch (\Throwable $e) {
                    \App\Services\EmailLedger::void($ledger);
                    \Illuminate\Support\Facades\Log::error('Team password reset mail failed: ' . $e->getMessage());
                }
                return back()->with('temp_password', ['name' => $member->name, 'password' => $newPassword, 'email' => $member->email, 'emailed' => $emailed]);
            }

            case 'toggle_timeclock_exempt': {
                $member->update(['exempt_from_timeclock' => ! $member->exempt_from_timeclock]);
                return back()->with('success', $member->exempt_from_timeclock
                    ? $member->name . ' will no longer be prompted to clock in.'
                    : $member->name . ' will be prompted to clock in again.');
            }

            case 'toggle_active': {
                if ($member->is_active && $member->role === 'owner'
                    && TenantUser::where('tenant_id', $tenant->id)->where('role', 'owner')->where('is_active', true)->count() <= 1) {
                    return back()->with('error', 'This is the only active owner — it can’t be deactivated.');
                }
                $member->update(['is_active' => ! $member->is_active]);
                if (! $member->is_active) { $member->setRememberToken(Str::random(60)); $member->save(); }
                Log::info('TEAM_ACTIVE_TOGGLE', ['tenant' => $tenant->id, 'actor' => $me->id, 'target' => $member->id, 'active' => $member->is_active]);
                return back()->with('success', $member->is_active ? 'Member reactivated.' : 'Member deactivated.');
            }

            case 'pin_unlock': {
                $this->pins->unlockUser($member, $me);
                return back()->with('success', $member->name . "'s PIN unlocked.");
            }

            case 'pin_force_reset': {
                $this->pins->forceReset($member, $me);
                return back()->with('success', $member->name . ' will set a new PIN on next sign-in.');
            }

            case 'update_locations': {
                $data = $request->validate([
                    'location_ids'   => ['nullable','array'],
                    'location_ids.*' => ['uuid'],
                ]);
                $this->syncLocations($member, $data['location_ids'] ?? []);
                return back()->with('success', 'Locations updated.');
            }
        }

        return back();
    }

    public function destroy(Request $request, string $id)
    {
        $this->requireManager();
        $tenant = tenant();
        $member = TenantUser::where('tenant_id', $tenant->id)->where('id', $id)->firstOrFail();
        $me     = Auth::guard('tenant')->user();

        if ($member->id === $me->id) {
            return back()->with('error', 'You cannot remove yourself.');
        }
        // MARKER-SEC-AUDIT A02: only an owner removes an owner, and never the last active one
        if ($member->role === 'owner' && $me->role !== 'owner') {
            return back()->with('error', 'Only an owner can remove another owner.');
        }
        if ($member->role === 'owner') {
            $owners = TenantUser::where('tenant_id', $tenant->id)
                ->where('role', 'owner')->where('is_active', true)->where('id', '!=', $member->id)->count() + 1;
            if ($owners <= 1) {
                return back()->with('error', 'Cannot remove the last owner.');
            }
        }
        // MARKER-RESOURCE-TYPES: their column stays (with its history) and reads
        // "Not on team" on Resources, ready to invite someone back into it
        \App\Models\Tenant\TenantResource::where('tenant_id', $tenant->id)
            ->where('staff_user_id', $member->id)->update(['staff_user_id' => null]);
        $member->delete();

        // go to the roster, not back(): back() is the member's
        // own (now-deleted) page, which 404s.
        return redirect()->route('tenant.team.index')->with('success', 'Team member removed.');
    }

    // ─────────────────────────── Devices ────────────────────────────

    // no tenantUser relation; devices are tenant-scoped.
    public function devices()
    {
        $this->requireOwner();
        $tenant = tenant();
        $devices = TenantTrustedDevice::activeForTenant($tenant->id)
            ->orderBy('last_used_at', 'desc')
            ->get();
        return view('tenant.team.devices', compact('devices'));
    }

    public function revokeDevice(Request $request, string $deviceId)
    {
        $this->requireOwner();
        $tenant = tenant();
        $device = TenantTrustedDevice::where('tenant_id', $tenant->id)
            ->where('id', $deviceId)->first();
        if (! $device) {
            return back()->with('error', 'Device not found.');
        }
        $this->devicesSvc->revoke($device, Auth::guard('tenant')->user());
        return back()->with('success', 'Device revoked.');
    }

    public function revokeAllDevices(Request $request)
    {
        $this->requireOwner();
        $tenant = tenant();
        $count = $this->devicesSvc->revokeAllForTenant($tenant, Auth::guard('tenant')->user());
        return back()->with('success', "Revoked {$count} trusted device" . ($count === 1 ? '.' : 's.'));
    }

    // ──────────────────────────── Policy ────────────────────────────

    public function policy()
    {
        $this->requireOwner();
        $tenant = tenant();
        $s = $tenant->settings ?? [];
        $policy = [
            'pin_idle_threshold_sec'       => $s['security']['pin_idle_threshold_sec']       ?? config('intake.auth.pin_idle_threshold_sec', 120),
            'device_trust_expiry_days'     => $s['security']['device_trust_expiry_days']     ?? config('intake.auth.device_trust_expiry_days', 90),
            'switch_location_sticky_sec'   => $s['security']['switch_location_sticky_sec']   ?? (config('intake.auth.pin_action_sticky_sec.switch_location', 0)),
        ];
        return view('tenant.team.policy', compact('policy'));
    }

    public function updatePolicy(Request $request)
    {
        $this->requireOwner();
        $tenant = tenant();
        $data = $request->validate([
            'pin_idle_threshold_sec'     => ['required','integer','min:30','max:3600'],
            'device_trust_expiry_days'   => ['required','integer','min:1','max:365'],
            'switch_location_sticky_sec' => ['required','integer','min:0','max:3600'],
        ]);
        $settings = $tenant->settings ?? [];
        $settings['security'] = $data;
        $tenant->forceFill(['settings' => $settings])->save();
        Log::info('Team.policy.updated', ['tenant_id' => $tenant->id, 'values' => $data]);
        return back()->with('success', 'Sign-in policy saved.');
    }

    // ──────────────────────────── Helpers ───────────────────────────

    // ─────────────────────── Roles & access ─────────────────────────
    // custom named roles with per-section visibility.
    // Owner-only surface: viewing and editing roles shapes what every
    // other member can open, so it stays with the account owner.

    public function rolesIndex(Request $request)
    {
        $this->requireOwner();
        $tenant = tenant();
        TenantRole::ensureDefaults($tenant->id);

        $roles = TenantRole::where('tenant_id', $tenant->id)
            ->withCount('users')
            ->orderByDesc('is_system')
            ->orderByRaw("FIELD(name,'Owner','Manager','Staff')")
            ->orderBy('created_at')
            ->get();

        // Only sections this tenant can actually see (feature gates).
        $sections = [];
        foreach (\App\Support\SectionRegistry::all() as $key => $def) {
            if ($def['gate'] && ! $tenant->{$def['gate']}) continue;
            $sections[$key] = $def;
        }
        $groups = \App\Support\SectionRegistry::groups();

        // MARKER-SEC-SECTIONS: list areas as the menu shows them — group by
        // group, and within a group in menu order — so the editor and its menu
        // preview match the real sidebar. (The registry's own order also decides
        // where someone lands when a page is closed to them, so it stays put.)
        $navPos = [];
        foreach (\App\Support\TenantNav::items() as $i => $item) {
            $k = $item['section'] ?? \App\Support\SectionRegistry::sectionForRoute($item['route']);
            if ($k !== null && ! isset($navPos[$k])) $navPos[$k] = $i;
        }
        $gPos = array_flip(array_keys($groups));
        $regPos = array_flip(array_keys($sections));
        uksort($sections, fn ($a, $b) => [$gPos[$sections[$a]['group']] ?? 99, $navPos[$a] ?? 999, $regPos[$a]]
            <=> [$gPos[$sections[$b]['group']] ?? 99, $navPos[$b] ?? 999, $regPos[$b]]);

        $selected = $roles->firstWhere('id', $request->query('role')) ?: $roles->first();

        return view('tenant.team.roles', compact('roles', 'sections', 'groups', 'selected'));
    }

    public function storeRole(Request $request)
    {
        $this->requireOwner();
        $tenant = tenant();
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);

        $clash = TenantRole::where('tenant_id', $tenant->id)->where('name', $data['name'])->exists();
        if ($clash) return back()->with('error', 'A role with that name already exists.');

        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'name'      => $data['name'],
            'sections'  => null,   // full access until trimmed
            'is_system' => false,
        ]);

        return redirect()->route('tenant.team.roles', ['role' => $role->id])
            ->with('success', "Role \"{$role->name}\" created — full access until you trim it.");
    }

    public function updateRole(Request $request, string $roleId)
    {
        $this->requireOwner();
        $tenant = tenant();
        $role = TenantRole::where('tenant_id', $tenant->id)->where('id', $roleId)->firstOrFail();

        if ($role->isOwnerRole()) {
            return back()->with('error', 'The Owner role is locked to full access.');
        }

        $data = $request->validate([
            'name'           => ['required', 'string', 'max:60'],
            'sections'       => ['array'],
            'sections.*'     => ['string'],
            'capabilities'   => ['array'],
            'capabilities.*' => ['string'],
        ]);

        $registry = \App\Support\SectionRegistry::all();
        $checked  = array_values(array_intersect(array_keys($registry), $data['sections'] ?? []));

        // granular capabilities, validated against the registry.
        $capKeys  = \App\Support\CapabilityRegistry::keys();
        $capsChecked = array_values(array_intersect($capKeys, $data['capabilities'] ?? []));

        // Sections whose feature gate is OFF weren't shown in the editor —
        // keep them allowed so enabling a feature later doesn't surprise-hide
        // it from existing roles.
        foreach ($registry as $key => $def) {
            if ($def['gate'] && ! $tenant->{$def['gate']} && ! in_array($key, $checked, true)) {
                $checked[] = $key;
            }
        }

        $clash = TenantRole::where('tenant_id', $tenant->id)->where('name', $data['name'])
            ->where('id', '!=', $role->id)->exists();
        if ($clash) return back()->with('error', 'A role with that name already exists.');

        $role->update(['name' => $data['name'], 'sections' => $checked, 'capabilities' => $capsChecked]);

        return redirect()->route('tenant.team.roles', ['role' => $role->id])
            ->with('success', 'Role saved.');
    }

    public function destroyRole(string $roleId)
    {
        $this->requireOwner();
        $tenant = tenant();
        $role = TenantRole::where('tenant_id', $tenant->id)->where('id', $roleId)->firstOrFail();

        if ($role->is_system) {
            return back()->with('error', "System roles can't be deleted — trim their sections instead.");
        }
        if ($role->users()->exists()) {
            return back()->with('error', 'Reassign the people on this role first.');
        }

        $role->delete();
        return redirect()->route('tenant.team.roles')->with('success', 'Role deleted.');
    }

    protected function requireManager(): void
    {
        $u = Auth::guard('tenant')->user();
        if (! $u || ! $u->isManager()) abort(403, 'Manager or owner access required.');
    }

    protected function requireOwner(): void
    {
        $u = Auth::guard('tenant')->user();
        if (! $u || ! $u->isOwner()) abort(403, 'Owner access required.');
    }

    /**
     * Sync a member's location grants. Removes grants not in $ids,
     * adds the rest. Idempotent. Always preserves at least the
     * default location if $ids is empty.
     */
    protected function syncLocations(TenantUser $user, array $ids): void
    {
        \App\Services\Tenant\TeamInviter::syncLocations(tenant(), $user, $ids);
    }

    // resolve a token to a tenant_user id.
    // only this tenant's invites; legacy cache path removed.
    private function inviteUserId(string $token): ?string
    {
        if ($token === '') {
            return null;
        }
        $row = \Illuminate\Support\Facades\DB::table('tenant_team_invites')
            ->where('tenant_id', tenant()->id)
            ->where('token', $token)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->first();

        return $row ? (string) $row->tenant_user_id : null;
    }
}
