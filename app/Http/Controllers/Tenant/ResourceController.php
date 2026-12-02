<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\TenantResource;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ResourceController extends Controller
{
    /**
     * Curated color swatches available for resource selection.
     * Lime (#BEF264) is reserved for system signals — not in this list.
     * The color picker UI greys it out as "Reserved" so users see why.
     */
    public const SWATCHES = [
        '#59D3E6', '#3B82F6', '#A78BFA', '#EC4899',
        '#F472B6', '#FB923C', '#F59E0B', '#EF4444',
        '#34D399', '#14B8A6', '#06B6D4', '#8B5CF6',
        '#6366F1', '#D946EF', '#64748B',
    ];

    public function index()
    {
        $tenant = tenant();
        $resources = TenantResource::where('tenant_id', $tenant->id)
            ->with('staffUser:id,name,role,is_active')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        // MARKER-RESOURCE-TYPES: what the Person picker, the row chips and the
        // pool counts need
        $members = \App\Models\Tenant\TenantUser::where('tenant_id', $tenant->id)
            ->orderByRaw("FIELD(role,'owner','manager','staff')")->orderBy('name')
            ->get(['id', 'name', 'role', 'is_active']);
        $linkedIds = $resources->whereNotNull('staff_user_id')->pluck('staff_user_id')->map(fn ($x) => (string) $x)->all();
        $pendingInvites = \Illuminate\Support\Facades\DB::table('tenant_team_invites')
            ->where('tenant_id', $tenant->id)->whereNull('accepted_at')->where('expires_at', '>', now())
            ->pluck('tenant_user_id')->map(fn ($x) => (string) $x)->all();

        $catch = $resources->first(fn ($r) => $r->is_active && $r->catchesUnassigned());
        $waitingQ = \App\Models\Tenant\TenantAppointment::where('tenant_id', $tenant->id)
            ->where('appointment_date', '>=', $tenant->localToday()->toDateString())
            ->whereNotIn('status', ['cancelled', 'refunded', 'completed', 'shipped', 'closed']);
        $waiting = (clone $waitingQ)->whereIn('resource_id', $resources->filter->isPool()->pluck('id'))
            ->selectRaw('resource_id, COUNT(*) AS n')->groupBy('resource_id')->pluck('n', 'resource_id')->all();
        if ($catch) {
            $waiting[$catch->id] = ($waiting[$catch->id] ?? 0) + (clone $waitingQ)->whereNull('resource_id')->count();
        }

        $me = \Illuminate\Support\Facades\Auth::guard('tenant')->user();

        // MARKER-RESOURCE-LINK: a member with no column whose name matches a
        // "Not on team" column — offered as a Link, never joined automatically
        $nameMatches = \App\Services\Tenant\TeamInviter::nameMatches($resources, $members, $linkedIds);

        return view('tenant.resources.index', [
            'nameMatches'    => $nameMatches,
            'resources'      => $resources,
            'swatches'       => self::SWATCHES,
            'members'        => $members,
            'linkedIds'      => $linkedIds,
            'pendingInvites' => $pendingInvites,
            'waiting'        => $waiting,
            'canInvite'      => $me && $me->isManager(),
            'isOwner'        => $me && $me->isOwner(),
            'seatsFull'      => ! $tenant->canAddSeat(),
        ]);
    }

    /**
     * MARKER-RESOURCE-TYPES: kind = person | equipment | pool.
     *   person + member_id  → a column linked to that team member
     *   person + name/email → invite them and link (or, with invite off, a
     *                         person column with no login yet)
     *   equipment           → bench, bay or station (type slot)
     *   pool                → unclaimed work; optional catch for unassigned drop-offs
     */
    public function store(Request $request)
    {
        $tenant = tenant();

        $request->validate([
            'kind'                     => ['nullable', 'in:person,equipment,pool'],
            'member_id'                => ['nullable', 'uuid'],
            'name'                     => ['nullable', 'string', 'max:120'],
            'email'                    => ['nullable', 'email', 'max:255'],
            'role'                     => ['nullable', 'in:owner,manager,staff'],
            'send_invite'              => ['nullable', 'boolean'],
            'subtitle'                 => ['nullable', 'string', 'max:120'],
            'color_hex'                => ['required', 'string', 'in:' . implode(',', self::SWATCHES)],
            'max_appointments_per_day' => ['nullable', 'integer', 'min:0', 'max:200'],
            'claim'                    => ['nullable', 'in:anyone,managers'],
            'catch_unassigned'         => ['nullable', 'boolean'],
        ]);

        $kind     = $request->input('kind', 'person');
        $maxSort  = TenantResource::where('tenant_id', $tenant->id)->max('sort_order') ?? -1;
        $capRaw   = $request->input('max_appointments_per_day');
        $base = [
            'id'                       => (string) Str::uuid(),
            'tenant_id'                => $tenant->id,
            'subtitle'                 => $request->input('subtitle'),
            'color_hex'                => $request->input('color_hex'),
            'sort_order'               => $maxSort + 1,
            'is_active'                => true,
            'max_appointments_per_day' => ($capRaw === null || $capRaw === '') ? null : (int) $capRaw,
        ];
        $flash = null;
        $invite = null;

        if ($kind === 'person' && $request->filled('member_id')) {
            $member = \App\Models\Tenant\TenantUser::where('tenant_id', $tenant->id)
                ->where('id', $request->input('member_id'))->first();
            if (! $member) {
                return back()->withInput()->with('error', 'That team member was not found.');
            }
            if (TenantResource::where('tenant_id', $tenant->id)->where('staff_user_id', $member->id)->exists()) {
                return back()->withInput()->with('error', "{$member->name} already has a calendar column — turn it on from the list below.");
            }
            TenantResource::create($base + ['name' => $member->name, 'type' => 'staff', 'staff_user_id' => $member->id]);
            $flash = "{$member->name} is on the calendar.";
        } elseif ($kind === 'person') {
            $name = trim((string) $request->input('name'));
            if ($name === '') {
                return back()->withInput()->with('error', 'Add a name, or pick someone from your team.');
            }
            $userId = null;
            if ($request->boolean('send_invite')) {
                if (! \Illuminate\Support\Facades\Auth::guard('tenant')->user()?->isManager()) {
                    return back()->withInput()->with('error', 'Only a manager or owner can invite team members.');
                }
                if (! $request->filled('email')) {
                    return back()->withInput()->with('error', 'Add their email to send the invite — or switch the invite off.');
                }
                try {
                    [$user, $url] = app(\App\Services\Tenant\TeamInviter::class)
                        ->invite($tenant, $name, (string) $request->input('email'), (string) $request->input('role', 'staff'));
                } catch (\DomainException $e) {
                    return back()->withInput()->with('error', $e->getMessage());
                }
                $userId = $user->id;
                $invite = ['url' => $url, 'name' => $user->name, 'email' => $user->email];
            }
            TenantResource::create($base + ['name' => $name, 'type' => 'staff', 'staff_user_id' => $userId]);
            $flash = $userId ? "{$name} added · invite sent." : "{$name} added · no login yet.";
        } elseif ($kind === 'equipment') {
            $name = trim((string) $request->input('name'));
            if ($name === '') {
                return back()->withInput()->with('error', 'Give it a name, e.g. Bench 2.');
            }
            TenantResource::create($base + ['name' => $name, 'type' => 'slot']);
            $flash = "{$name} added.";
        } else {
            $name  = trim((string) $request->input('name')) ?: 'Up for grabs';
            $catch = $request->boolean('catch_unassigned');
            if ($catch) {
                $this->releaseOtherCatch($tenant->id, null);
            }
            TenantResource::create($base + ['name' => $name, 'type' => 'pool', 'metadata' => [
                'claim'            => $request->input('claim', 'anyone'),
                'catch_unassigned' => $catch,
            ]]);
            $flash = "{$name} added.";
        }

        $redirect = redirect()->route('tenant.resources.index')->with('flash', $flash);
        if ($invite) {
            $redirect->with('invite_url', $invite['url'])->with('invite_name', $invite['name'])->with('invite_email', $invite['email']);
        }
        return $redirect;
    }

    public function update(Request $request, string $id)
    {
        $tenant   = tenant();
        $resource = TenantResource::where('tenant_id', $tenant->id)
            ->where('id', $id)
            ->firstOrFail();

        $request->validate([
            'name'                     => ['sometimes', 'required', 'string', 'max:120'],
            'subtitle'                 => ['sometimes', 'nullable', 'string', 'max:120'],
            'color_hex'                => ['sometimes', 'required', 'string', 'in:' . implode(',', self::SWATCHES)],
            'is_active'                => ['sometimes', 'boolean'],
            'max_appointments_per_day' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:200'],
            'claim'                    => ['sometimes', 'in:anyone,managers'],
            'catch_unassigned'         => ['sometimes', 'boolean'],
        ]);

        // Normalize empty-string max to NULL so blanks land as "no cap".
        $payload = $request->only(['name', 'subtitle', 'color_hex', 'is_active', 'max_appointments_per_day']);
        if (array_key_exists('max_appointments_per_day', $payload)) {
            $raw = $payload['max_appointments_per_day'];
            $payload['max_appointments_per_day'] = ($raw === '' || $raw === null) ? null : (int) $raw;
        }
        // MARKER-RESOURCE-TYPES: a linked column's name comes from Team
        if ($resource->staff_user_id) {
            unset($payload['name']);
        }
        if ($resource->isPool() && ($request->has('claim') || $request->has('catch_unassigned'))) {
            $meta = $resource->metadata ?? [];
            if ($request->has('claim')) $meta['claim'] = $request->input('claim');
            if ($request->has('catch_unassigned')) {
                $meta['catch_unassigned'] = $request->boolean('catch_unassigned');
                if ($meta['catch_unassigned']) $this->releaseOtherCatch($tenant->id, $resource->id);
            }
            $payload['metadata'] = $meta;
        }

        $resource->update($payload);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'resource' => $resource->fresh()]);
        }

        return redirect()->route('tenant.resources.index')->with('flash', 'Resource updated.');
    }

    /**
     * MARKER-RESOURCE-TYPES: "Invite" on a person column that has no login.
     * Creates the team member and links this column to them, so its
     * appointments and history stay where they are.
     */
    public function invite(Request $request, string $id)
    {
        $tenant = tenant();
        $me = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
        if (! $me || ! $me->isManager()) {
            return back()->with('error', 'Only a manager or owner can invite team members.');
        }
        $resource = TenantResource::where('tenant_id', $tenant->id)->where('id', $id)
            ->whereNull('staff_user_id')->bookable()->firstOrFail();
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role'  => ['required', 'in:owner,manager,staff'],
        ]);

        try {
            [$user, $url] = app(\App\Services\Tenant\TeamInviter::class)
                ->invite($tenant, $resource->name, $data['email'], $data['role']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
        \App\Services\Tenant\TeamInviter::linkResource($resource, $user);

        return redirect()->route('tenant.resources.index')
            ->with('flash', "Invite sent to {$user->name}. Their column and appointments stay as they are.")
            ->with('invite_url', $url)->with('invite_name', $user->name)->with('invite_email', $user->email);
    }

    /**
     * MARKER-RESOURCE-LINK: join a "Not on team" person column to a team
     * member who has no column yet — the old invite flow created logins
     * without touching the calendar, so the same person showed up twice.
     * The column keeps its appointments and history.
     */
    public function link(Request $request, string $id)
    {
        $tenant = tenant();
        $me = \Illuminate\Support\Facades\Auth::guard('tenant')->user();
        if (! $me || ! $me->isManager()) {
            return back()->with('error', 'Only a manager or owner can link team members.');
        }
        $data = $request->validate(['member_id' => ['required', 'uuid']]);
        $resource = TenantResource::where('tenant_id', $tenant->id)->where('id', $id)
            ->whereNull('staff_user_id')->bookable()->first();
        if (! $resource) {
            return back()->with('error', 'That column is already linked to someone.');
        }
        $member = \App\Models\Tenant\TenantUser::where('tenant_id', $tenant->id)->where('id', $data['member_id'])->first();
        if (! $member) {
            return back()->with('error', 'That team member was not found.');
        }
        if (TenantResource::where('tenant_id', $tenant->id)->where('staff_user_id', $member->id)->exists()) {
            return back()->with('error', "{$member->name} already has a calendar column.");
        }
        \App\Services\Tenant\TeamInviter::linkResource($resource, $member);

        $msg = "Linked — {$member->name}'s login and calendar column are one now.";
        return back()->with('flash', $msg)->with('success', $msg);
    }

    /** Only one pool catches unassigned drop-offs at a time. */
    protected function releaseOtherCatch(string $tenantId, ?string $keepId): void
    {
        TenantResource::where('tenant_id', $tenantId)->pools()
            ->when($keepId, fn ($q) => $q->where('id', '!=', $keepId))
            ->get()->each(function ($p) {
                if ($p->catchesUnassigned()) {
                    $meta = $p->metadata ?? [];
                    $meta['catch_unassigned'] = false;
                    $p->update(['metadata' => $meta]);
                }
            });
    }

    /**
     * Soft-delete (deactivate) a resource. We never hard-delete because
     * appointments reference resource_id with nullOnDelete; hard-deleting
     * would orphan historical bookings from their resource context.
     */
    public function destroy(string $id)
    {
        $tenant   = tenant();
        $resource = TenantResource::where('tenant_id', $tenant->id)
            ->where('id', $id)
            ->firstOrFail();

        $resource->update(['is_active' => false]);

        if (request()->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('tenant.resources.index')->with('flash', 'Resource deactivated.');
    }

    /**
     * Drag-to-reorder. Accepts a JSON array of resource IDs in their new order.
     */
    public function reorder(Request $request)
    {
        $tenant = tenant();
        $ids    = $request->input('order', []);
        if (!is_array($ids)) {
            return response()->json(['success' => false, 'message' => 'Invalid order payload'], 422);
        }

        foreach ($ids as $sortOrder => $id) {
            TenantResource::where('tenant_id', $tenant->id)
                ->where('id', $id)
                ->update(['sort_order' => $sortOrder]);
        }

        return response()->json(['success' => true]);
    }
}
