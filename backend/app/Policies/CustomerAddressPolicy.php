<?php

namespace App\Policies;

use App\Domain\Identity\Infrastructure\Persistence\Eloquent\CustomerAddress;
use App\Models\User;

class CustomerAddressPolicy
{
    public function view(User $user, CustomerAddress $address): bool
    {
        return $user->id === $address->user_id;
    }

    public function update(User $user, CustomerAddress $address): bool
    {
        return $user->id === $address->user_id;
    }
}
