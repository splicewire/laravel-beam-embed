<?php

namespace Splicewire\Beam\Embed\Integrations\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Splicewire\Beam\Embed\Contracts\TenantContext;

final class TenancyTenantContext implements TenantContext
{
    public function isInitialized(): bool
    {
        return tenancy()->initialized;
    }

    public function tenantId(): ?string
    {
        return (string) tenant()?->getTenantKey();
    }

    public function keyConnectionName(): ?string
    {
        return 'central';
    }

    public function lockTenantRow(Connection $connection, string $tenantId): void
    {
        $tenantClass = config('tenancy.tenant_model');
        $tenantModel = new $tenantClass;
        $tenant = $connection->table($tenantModel->getTable())
            ->where($tenantModel->getTenantKeyName(), $tenantId)
            ->lockForUpdate()
            ->first();

        if ($tenant === null) {
            throw (new ModelNotFoundException)->setModel($tenantClass, [$tenantId]);
        }
    }
}
