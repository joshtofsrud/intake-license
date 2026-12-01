<?php

namespace App\Support;

use App\Models\Tenant\TenantDistributorCatalogSubscription;

/**
 * MARKER-CONNECTED-DISTRIBUTORS: the one answer to "which distributors does this shop hold?"
 *
 * The platform catalog is shared, so anything that reaches into it on a shop's behalf (the
 * distributor importer, the Connected POS importer) asks here first. A distributor counts
 * when the shop has it switched on AND has saved its account key: the switch is the shop's
 * intent, the key is the evidence. It must also be one the registry shows this shop.
 */
class ConnectedDistributors
{
    /** @return list<string> distributor codes, upper case */
    public static function codes(string $tenantId): array
    {
        $supported = array_map('strtoupper', (array) BrandDirect::visibleCodes($tenantId));
        $connected = TenantDistributorCatalogSubscription::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->get(['distributor_code', 'credentials_encrypted'])
            ->filter(fn ($s) => filled(((array) ($s->credentials_encrypted ?? []))['api_key'] ?? null))
            ->pluck('distributor_code')
            ->map(fn ($c) => strtoupper((string) $c))
            ->all();

        return array_values(array_intersect($connected, $supported));
    }
}
