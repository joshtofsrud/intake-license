<?php

namespace App\Services\Tenant;

use App\Models\Tenant;
use App\Models\Tenant\TenantLocation;
use App\Models\Tenant\TenantResource;
use App\Models\Tenant\TenantRole;
use App\Models\Tenant\TenantUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * MARKER-RESOURCE-TYPES: one invite path for the Team page and the Resources
 * page (Add person, Invite on a "Not on team" row). Lifted out of
 * TeamController::store unchanged.
 *
 * Throws \DomainException with a message meant for the person inviting.
 */
class TeamInviter
{
    /** @return array{0: TenantUser, 1: string} the new member and their setup link */
    public function invite(Tenant $tenant, string $name, string $email, string $role, array $locationIds = []): array
    {
        $me = Auth::guard('tenant')->user();
        // sign-in matches on the lowercased address, so store it that way
        $email = strtolower(trim($email));

        // several owners have always been supported; granting Owner stays owner-only.
        if ($role === 'owner' && ! ($me && $me->isOwner())) {
            throw new \DomainException('Only an owner can invite another owner.');
        }

        // the plan's team size is enforced here, server-side.
        if (! $tenant->canAddSeat()) {
            $lim = $tenant->seatLimit();
            throw new \DomainException("Your plan includes {$lim} team " . ($lim === 1 ? 'member' : 'members') . '. Upgrade your plan to add more.');
        }

        if (TenantUser::where('tenant_id', $tenant->id)->where('email', $email)->exists()) {
            throw new \DomainException('A team member with that email already exists.');
        }

        // invite flow: the member starts INACTIVE with an unusable password and
        // sets their own through a single-use setup link (is_active=false blocks login).
        TenantRole::ensureDefaults($tenant->id);
        $systemRole = TenantRole::where('tenant_id', $tenant->id)
            ->where('is_system', true)
            ->where('name', ucfirst($role))
            ->first();

        $newUser = TenantUser::create([
            'tenant_id' => $tenant->id,
            'name'      => $name,
            'email'     => $email,
            'password'  => Hash::make(Str::random(40)),
            'role'      => $role,
            'role_id'   => $systemRole?->id,
            'is_active' => false,
        ]);

        // Locations: explicit set if provided, else default location.
        if (empty($locationIds)) {
            $default = $tenant->locations()
                ->where('is_active', true)
                ->orderBy('is_default', 'desc')
                ->orderBy('sort_order')
                ->first();
            if ($default) $locationIds = [$default->id];
        }
        self::syncLocations($tenant, $newUser, $locationIds);

        // single-use setup token in a real table (the cache is wiped every deploy).
        $token = Str::random(64);
        DB::table('tenant_team_invites')->insert([
            'tenant_id'      => $tenant->id,
            'tenant_user_id' => $newUser->id,
            'token'          => $token,
            'expires_at'     => now()->addDays(7),
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
        // MARKER-INVITE-LINK-FIX: the setup route lives under /admin; /team/setup was a 404
        $setupUrl = $tenant->urlTo('admin/team/setup', ['token' => $token]);

        // Best-effort email; the link is always shown to the inviter as a fallback.
        $ledger = \App\Services\EmailLedger::begin($tenant->id, 'staff', $newUser->email, 'team_invite');
        try {
            Mail::to($newUser->email)->send(
                new \App\Mail\TeamInvite($tenant, $newUser, $setupUrl, (string) ($me?->name ?? ''))
            );
            \App\Services\EmailLedger::markSent($ledger);
        } catch (\Throwable $e) {
            \App\Services\EmailLedger::void($ledger);
            Log::error('Team invite mail failed: ' . $e->getMessage());
        }

        return [$newUser, $setupUrl];
    }

    /** Link a calendar column to a member; the column takes the member's name. */
    public static function linkResource(TenantResource $resource, TenantUser $user): void
    {
        $resource->update([
            'staff_user_id' => $user->id,
            'type'          => 'staff',
            'name'          => $user->name,
            'is_active'     => true,
        ]);
    }

    /**
     * MARKER-RESOURCE-LINK: [column id => member] for unlinked person columns
     * whose name matches (case-insensitively) a member who has no column.
     */
    public static function nameMatches($resources, $members, array $linkedIds): array
    {
        $free = collect($members)->reject(fn ($m) => in_array((string) $m->id, $linkedIds, true))
            ->groupBy(fn ($m) => mb_strtolower(trim((string) $m->name)));
        $out = [];
        foreach ($resources as $r) {
            if ($r->staff_user_id || ! $r->isPerson()) continue;
            $hits = $free->get(mb_strtolower(trim((string) $r->name)));
            if ($hits && $hits->count() === 1) $out[$r->id] = $hits->first();
        }
        return $out;
    }

    /** First swatch no active column is using; falls back to the first swatch. */
    public static function freeColor(string $tenantId): string
    {
        $used = TenantResource::where('tenant_id', $tenantId)->where('is_active', true)
            ->pluck('color_hex')->map(fn ($c) => strtoupper((string) $c))->all();
        foreach (\App\Http\Controllers\Tenant\ResourceController::SWATCHES as $s) {
            if (! in_array(strtoupper($s), $used, true)) return $s;
        }
        return \App\Http\Controllers\Tenant\ResourceController::SWATCHES[0];
    }

    /**
     * Sync a member's location grants. Removes grants not in $ids, adds the
     * rest. Idempotent.
     */
    public static function syncLocations(Tenant $tenant, TenantUser $user, array $ids): void
    {
        $valid = TenantLocation::where('tenant_id', $tenant->id)
            ->whereIn('id', $ids)->pluck('id')->all();

        $current  = $user->locations()->pluck('tenant_locations.id')->all();
        $toAdd    = array_diff($valid, $current);
        $toRemove = array_diff($current, $valid);

        foreach ($toAdd as $locId) {
            $user->locations()->attach($locId, [
                'id'        => (string) Str::uuid(),
                'is_active' => true,
                'tenant_id' => $tenant->id,
            ]);
        }
        if ($toRemove) {
            $user->locations()->detach($toRemove);
        }
    }
}
