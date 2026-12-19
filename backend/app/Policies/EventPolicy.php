<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->brand_id !== null;
    }

    public function view(User $user, Event $event): bool
    {
        return $user->brand_id !== null && $user->brand_id === $event->brand_id;
    }

    public function create(User $user): bool
    {
        return $user->brand_id !== null;
    }

    public function update(User $user, Event $event): bool
    {
        return $user->brand_id !== null && $user->brand_id === $event->brand_id;
    }

    public function delete(User $user, Event $event): bool
    {
        return $user->brand_id !== null && $user->brand_id === $event->brand_id;
    }
}
