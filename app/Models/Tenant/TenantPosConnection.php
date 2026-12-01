<?php

namespace App\Models\Tenant;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MARKER-POS-CONNECT: one shop's authorised link to its own POS.
 * Tokens are encrypted at rest; one connection per shop.
 */
class TenantPosConnection extends Model
{
    use HasUuids;

    protected $table = 'tenant_pos_connections';

    protected $fillable = [
        'tenant_id', 'adapter_code', 'status', 'access_token', 'refresh_token', 'token_expires_at',
        'external_account_id', 'external_account_name', 'context', 'locations', 'payment_types',
        'connected_by', 'connected_at', 'last_checked_at', 'last_error',
        'location_map', 'removal_mode', 'sync_enabled', 'sync_state', 'last_synced_at', // MARKER-CONNECTED-POS-CATALOG
        'customers_in', 'customer_sync', // MARKER-POS-CUSTOMERS-IN
        'orders_out', 'order_setup', 'setup_options', 'items_create', 'items_edits', // MARKER-CONNECTED-POS-PUSH
        'mode', 'auto_link', 'import_state', 'items_marked_at', 'switched_at', // MARKER-CONNECTED-POS-SECTION
        'sales_in', 'sales_options', 'sales_state', // MARKER-POS-SALES-HISTORY
        'category_map', // MARKER-POS-CATEGORY-MAP
    ];

    protected $hidden = ['access_token', 'refresh_token'];

    protected $casts = [
        'access_token'     => 'encrypted',
        'refresh_token'    => 'encrypted',
        'token_expires_at' => 'datetime',
        'connected_at'     => 'datetime',
        'last_checked_at'  => 'datetime',
        'locations'        => 'array',
        'context'          => 'array', // MARKER-POS-CONTEXT
        'location_map'     => 'array',
        'sync_state'       => 'array',
        'customers_in'     => 'boolean',
        'customer_sync'    => 'array',
        'sync_enabled'     => 'boolean',
        'last_synced_at'   => 'datetime',
        'orders_out'       => 'boolean',
        'order_setup'      => 'array',
        'setup_options'    => 'array',
        'items_edits'      => 'boolean',
        'payment_types'    => 'array',
        'auto_link'        => 'boolean',
        'import_state'     => 'array',
        'items_marked_at'  => 'datetime',
        'switched_at'      => 'datetime',
        'sales_in'         => 'boolean',
        'sales_options'    => 'array',
        'sales_state'      => 'array',
        'category_map'     => 'array', // MARKER-POS-CATEGORY-MAP
    ];

    // MARKER-CONNECTED-POS-SECTION: the two modes a connection can be in.
    public const TWO_WAY   = 'two_way';
    public const READ_ONLY = 'read_only';

    /** 2 Way Data: Intake reads from the Connected POS and sends to it. Reading Only: it only reads. */
    public function isTwoWay(): bool
    {
        return ($this->mode ?: self::TWO_WAY) !== self::READ_ONLY;
    }

    public function modeLabel(): string
    {
        return $this->isTwoWay() ? '2 Way Data' : 'Reading Only';
    }

    /**
     * MARKER-POS-STOCK-OWNED: of these items, the ones whose stock comes from the shop's
     * Connected POS (linked, while it owns price and stock). Their counts are set by each
     * read, so an Intake adjustment would be overwritten.
     *
     * @param  list<string> $itemIds
     * @return list<string>
     */
    public static function stockOwnedItems(string $tenantId, array $itemIds): array
    {
        if (! $itemIds) {
            return [];
        }
        $conn = self::where('tenant_id', $tenantId)->first();
        if (! $conn || ! $conn->ownsPriceAndStock()) {
            return [];
        }

        return \Illuminate\Support\Facades\DB::table('tenant_pos_items')->where('tenant_id', $tenantId)->whereNull('removed_at')
            ->whereIn('inventory_item_id', $itemIds)->distinct()->pluck('inventory_item_id')->map(fn ($v) => (string) $v)->all();
    }

    /** The Connected POS sets price and stock on linked items: only in 2 Way Data, with sync on. */
    public function ownsPriceAndStock(): bool
    {
        return $this->isTwoWay() && (bool) $this->sync_enabled;
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function connectedByUser(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant\TenantUser::class, 'connected_by');
    }
}
