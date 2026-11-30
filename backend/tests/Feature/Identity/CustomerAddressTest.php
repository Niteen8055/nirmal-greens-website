<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Infrastructure\Persistence\Eloquent\CustomerAddress;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CustomerAddressTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_first_address_becomes_default_and_multiple_addresses_are_allowed(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $first = $this->postJson('/api/v1/customer/addresses', $this->addressPayload('Home'))
            ->assertCreated()
            ->assertJsonPath('data.is_default', true);

        $second = $this->postJson('/api/v1/customer/addresses', $this->addressPayload('Office'))
            ->assertCreated()
            ->assertJsonPath('data.is_default', false);

        $this->assertSame(2, $user->addresses()->count());
        $this->assertTrue($user->addresses()->whereKey($first->json('data.id'))->sole()->is_default);
        $this->assertFalse($user->addresses()->whereKey($second->json('data.id'))->sole()->is_default);
    }

    public function test_changing_default_address_keeps_exactly_one_default(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $first = $this->postJson('/api/v1/customer/addresses', $this->addressPayload('Home'))
            ->json('data');
        $second = $this->postJson('/api/v1/customer/addresses', $this->addressPayload('Office'))
            ->json('data');

        $this->patchJson('/api/v1/customer/addresses/'.$second['id'], [
            'is_default' => true,
        ])->assertOk()->assertJsonPath('data.is_default', true);

        $this->assertFalse(CustomerAddress::findOrFail($first['id'])->is_default);
        $this->assertTrue(CustomerAddress::findOrFail($second['id'])->is_default);
        $this->assertSame(1, $user->addresses()->where('is_default', true)->count());
    }

    public function test_users_only_list_their_own_addresses(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ownerAddress = CustomerAddress::create($this->addressPayload('Owner Home') + [
            'user_id' => $owner->id,
        ]);
        CustomerAddress::create($this->addressPayload('Other Home') + [
            'user_id' => $other->id,
        ]);

        $this->actingAs($other);

        $this->getJson('/api/v1/customer/addresses')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissing(['id' => $ownerAddress->id]);
    }

    public function test_user_cannot_update_another_users_address(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $address = CustomerAddress::create($this->addressPayload('Owner Home') + [
            'user_id' => $owner->id,
        ]);

        $this->actingAs($other)
            ->patchJson('/api/v1/customer/addresses/'.$address->id, [
                'label' => 'Hijacked',
            ])
            ->assertForbidden();

        $this->assertSame('Owner Home', $address->fresh()->label);
    }

    private function addressPayload(string $label): array
    {
        return [
            'label' => $label,
            'contact_name' => 'Test Customer',
            'contact_phone' => '+919876543210',
            'address_line_1' => '12 Test Street',
            'address_line_2' => 'Near Park',
            'landmark' => 'Test Landmark',
            'area' => 'Indiranagar',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'postal_code' => '560038',
            'country_code' => 'IN',
            'latitude' => 12.9716,
            'longitude' => 77.6412,
            'is_default' => false,
        ];
    }
}
