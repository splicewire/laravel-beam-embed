<?php

namespace Splicewire\Beam\Embed;

use Illuminate\Database\Connection;
use LogicException;
use Splicewire\Beam\Embed\Contracts\TenantContext;

final class NullTenantContext implements TenantContext
{
    public function isInitialized(): bool
    {
        return false;
    }

    public function tenantId(): ?string
    {
        return null;
    }

    public function keyConnectionName(): ?string
    {
        return null;
    }

    public function lockTenantRow(Connection $connection, string $tenantId): void
    {
        throw new LogicException('Tenant key rotation requires the beam-tenancy integration.');
    }
}
