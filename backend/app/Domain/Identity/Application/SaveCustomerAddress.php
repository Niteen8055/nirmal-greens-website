<?php

namespace App\Domain\Identity\Application;

use App\Domain\Identity\Infrastructure\Persistence\Eloquent\CustomerAddress;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaveCustomerAddress
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): CustomerAddress
    {
        return DB::transaction(function () use ($user, $data): CustomerAddress {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $hasAddresses = $lockedUser->addresses()->exists();
            $isDefault = $hasAddresses ? (bool) ($data['is_default'] ?? false) : true;

            if ($isDefault) {
                $lockedUser->addresses()->update(['is_default' => false]);
            }

            return $lockedUser->addresses()->create([
                ...$data,
                'is_default' => $isDefault,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, CustomerAddress $address, array $data): CustomerAddress
    {
        return DB::transaction(function () use ($user, $address, $data): CustomerAddress {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $address = $lockedUser->addresses()->whereKey($address->id)->firstOrFail();
            $isDefault = array_key_exists('is_default', $data)
                ? (bool) $data['is_default']
                : $address->is_default;

            if ($isDefault) {
                $lockedUser->addresses()
                    ->whereKeyNot($address->id)
                    ->update(['is_default' => false]);
            } elseif ($address->is_default) {
                $replacement = $lockedUser->addresses()
                    ->whereKeyNot($address->id)
                    ->orderBy('id')
                    ->first();

                if ($replacement) {
                    $replacement->forceFill(['is_default' => true])->save();
                } else {
                    $isDefault = true;
                }
            }

            $address->fill([...$data, 'is_default' => $isDefault])->save();

            return $address->refresh();
        });
    }
}
