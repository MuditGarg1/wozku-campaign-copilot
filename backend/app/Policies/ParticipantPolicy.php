<?php

namespace App\Policies;

use App\Models\Participant;
use App\Models\User;

class ParticipantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->brand_id !== null;
    }

    public function view(User $user, Participant $participant): bool
    {
        return $user->brand_id !== null && $user->brand_id === $participant->brand_id;
    }

    public function create(User $user): bool
    {
        return $user->brand_id !== null;
    }

    public function update(User $user, Participant $participant): bool
    {
        return $user->brand_id !== null && $user->brand_id === $participant->brand_id;
    }

    public function delete(User $user, Participant $participant): bool
    {
        return $user->brand_id !== null && $user->brand_id === $participant->brand_id;
    }
}
