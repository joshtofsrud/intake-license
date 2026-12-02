<?php
namespace App\Models\Tenant;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TenantResource extends Model
{
    use HasUuids;

    protected $table = 'tenant_resources';

    protected $fillable = [
        'tenant_id',
        'name',
        'subtitle',
        'color_hex',
        'type',
        'staff_user_id',
        'sort_order',
        'is_active',
        'max_appointments_per_day',
        'metadata',
    ];

    protected $casts = [
        'is_active'                => 'boolean',
        'sort_order'               => 'integer',
        'max_appointments_per_day' => 'integer',
        'metadata'                 => 'array',
    ];

    // ------------------------------------------------------------------
    // Relations
    // ------------------------------------------------------------------

    public function appointments(): HasMany
    {
        return $this->hasMany(TenantAppointment::class, 'resource_id');
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(TenantCalendarBreak::class, 'resource_id');
    }

    public function walkinHolds(): HasMany
    {
        return $this->hasMany(TenantWalkinHold::class, 'resource_id');
    }

    public function staffUser(): BelongsTo
    {
        // MARKER-CLASSES-P10: staff_user_id holds a staff login (tenant_users), not a master-admin user
        return $this->belongsTo(\App\Models\Tenant\TenantUser::class, 'staff_user_id');
    }

    // ------------------------------------------------------------------
    // Query scopes — grep-able call sites at scale
    // ------------------------------------------------------------------

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort_order')->orderBy('name');
    }

    public function scopeForTenant(Builder $q, string $tenantId): Builder
    {
        return $q->where('tenant_id', $tenantId);
    }

    public function scopeOfType(Builder $q, string $type): Builder
    {
        return $q->where('type', $type);
    }

    // ------------------------------------------------------------------
    // MARKER-RESOURCE-TYPES: Person (staff) · Equipment (slot/space) · Pool
    // ------------------------------------------------------------------

    /** Columns customers and auto-assignment may book into — every type but Pool. */
    public function scopeBookable(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->whereNull('type')->orWhere('type', '!=', 'pool'));
    }

    public function scopePools(Builder $q): Builder
    {
        return $q->where('type', 'pool');
    }

    /** UI kind: person | equipment | pool */
    public function kind(): string
    {
        return match ($this->type) {
            'pool'          => 'pool',
            'slot', 'space' => 'equipment',
            default         => 'person',
        };
    }

    public function isPool(): bool   { return $this->type === 'pool'; }
    public function isPerson(): bool { return $this->kind() === 'person'; }

    /** Pool: who may claim — 'anyone' (on the calendar) or 'managers'. */
    public function claimPolicy(): string
    {
        return ($this->metadata['claim'] ?? 'anyone') === 'managers' ? 'managers' : 'anyone';
    }

    /** Pool: new drop-offs booked with no one picked land here. */
    public function catchesUnassigned(): bool
    {
        return $this->isPool() && (bool) ($this->metadata['catch_unassigned'] ?? false);
    }

    /** The active pool that catches unassigned drop-offs, if the shop has one. */
    public static function catchPoolFor(string $tenantId): ?self
    {
        return static::where('tenant_id', $tenantId)->where('is_active', true)->pools()
            ->ordered()->get()->first(fn ($p) => $p->catchesUnassigned());
    }

    // ------------------------------------------------------------------
    // Display helpers
    // ------------------------------------------------------------------

    /**
     * Full label for calendar headers, e.g. "Maya · senior stylist"
     * Falls back to just the name if no subtitle.
     */
    public function displayLabel(): string
    {
        return $this->subtitle
            ? "{$this->name} · {$this->subtitle}"
            : $this->name;
    }

    /**
     * Stable color for frontend — guarantees a hex even if the
     * column somehow got nulled. Defaults to neutral gray.
     */
    public function displayColor(): string
    {
        return $this->color_hex ?: '#8A8A82';
    }
}
