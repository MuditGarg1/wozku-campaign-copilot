<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\User;
use RuntimeException;

class TenantContext
{
    private ?User $admin = null;

    private ?Brand $brand = null;

    public function set(User $admin, Brand $brand): void
    {
        if ($admin->brand_id !== $brand->id) {
            throw new RuntimeException('Administrator does not belong to the specified brand.');
        }

        $this->admin = $admin;
        $this->brand = $brand;
    }

    public function forAdmin(User $admin): self
    {
        $brand = $admin->brand;

        if (! $brand) {
            throw new RuntimeException('Administrator does not belong to a valid brand.');
        }

        $this->set($admin, $brand);

        return $this;
    }

    public function clear(): void
    {
        $this->admin = null;
        $this->brand = null;
    }

    public function hasTenant(): bool
    {
        return $this->admin !== null && $this->brand !== null;
    }

    public function admin(): User
    {
        if (! $this->admin) {
            throw new RuntimeException('No active administrator in tenant context.');
        }

        return $this->admin;
    }

    public function brand(): Brand
    {
        if (! $this->brand) {
            throw new RuntimeException('No active brand in tenant context.');
        }

        return $this->brand;
    }

    public function brandId(): int
    {
        return $this->brand()->id;
    }
}
