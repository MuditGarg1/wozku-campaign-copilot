<?php

namespace App\Policies;

use App\Models\Campaign;
use App\Models\User;

class CampaignPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->brand_id !== null;
    }

    public function view(User $user, Campaign $campaign): bool
    {
        return $user->brand_id !== null && $user->brand_id === $campaign->brand_id;
    }

    public function create(User $user): bool
    {
        return $user->brand_id !== null;
    }

    public function update(User $user, Campaign $campaign): bool
    {
        return $user->brand_id !== null && $user->brand_id === $campaign->brand_id;
    }

    public function delete(User $user, Campaign $campaign): bool
    {
        return $user->brand_id !== null && $user->brand_id === $campaign->brand_id;
    }

    public function approve(User $user, Campaign $campaign): bool
    {
        return $user->brand_id !== null && $user->brand_id === $campaign->brand_id;
    }

    public function reject(User $user, Campaign $campaign): bool
    {
        return $user->brand_id !== null && $user->brand_id === $campaign->brand_id;
    }

    public function send(User $user, Campaign $campaign): bool
    {
        return $user->brand_id !== null && $user->brand_id === $campaign->brand_id;
    }
}
