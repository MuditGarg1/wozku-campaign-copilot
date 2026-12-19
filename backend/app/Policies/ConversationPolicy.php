<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->brand_id !== null;
    }

    public function view(User $user, Conversation $conversation): bool
    {
        return $user->brand_id !== null
            && $user->brand_id === $conversation->brand_id
            && $user->id === $conversation->user_id;
    }

    public function create(User $user): bool
    {
        return $user->brand_id !== null;
    }

    public function delete(User $user, Conversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }
}
