<?php

namespace Splicewire\Beam\Embed\Contracts;

use Illuminate\Database\Connection;

interface TenantContext
{
    public function isInitialized(): bool;

    public function tenantId(): ?string;

    public function keyConnectionName(): ?string;

    public function lockTenantRow(Connection $connection, string $tenantId): void;
}
