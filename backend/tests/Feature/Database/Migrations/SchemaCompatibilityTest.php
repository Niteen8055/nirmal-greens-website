<?php

namespace Tests\Feature\Database\Migrations;

use App\Domain\Identity\Infrastructure\Persistence\Eloquent\OtpChallenge;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaCompatibilityTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_otp_identifier_accepts_255_characters(): void
    {
        $identifier = str_repeat('a', 243).'@example.com';

        $this->assertSame(255, strlen($identifier));

        OtpChallenge::create([
            'identifier_type' => 'email',
            'identifier' => $identifier,
            'purpose' => 'auth',
            'code_hash' => 'hash',
            'expires_at' => now()->addMinutes(10),
            'last_sent_at' => now(),
        ]);

        $this->assertDatabaseHas('otp_challenges', ['identifier' => $identifier]);
    }

    public function test_otp_identifier_stays_not_null_and_indexes_remain(): void
    {
        $column = collect(Schema::getColumns('otp_challenges'))
            ->firstWhere('name', 'identifier');

        $this->assertNotNull($column);
        $this->assertFalse($column['nullable']);

        $indexes = collect(Schema::getIndexes('otp_challenges'))->pluck('name');

        $this->assertContains('otp_challenges_lookup_index', $indexes);
        $this->assertContains('otp_challenges_expires_at_index', $indexes);
    }

    public function test_address_foreign_key_is_restrict(): void
    {
        $foreignKey = collect(Schema::getForeignKeys('customer_addresses'))
            ->first(fn (array $key): bool => $key['columns'] === ['user_id']);

        $this->assertNotNull($foreignKey);
        $this->assertSame('customer_addresses_user_id_foreign', $foreignKey['name']);
        $this->assertSame('users', $foreignKey['foreign_table']);
        $this->assertSame('restrict', $foreignKey['on_delete']);
    }

    public function test_address_restrict_blocks_hard_deleting_user(): void
    {
        $user = User::factory()->create();

        DB::table('customer_addresses')->insert([
            'user_id' => $user->id,
            'label' => 'Home',
            'contact_name' => 'Test Customer',
            'contact_phone' => '+919999999999',
            'address_line_1' => '1 Test Street',
            'area' => 'Indiranagar',
            'city' => 'Bengaluru',
            'state' => 'Karnataka',
            'postal_code' => '560038',
            'country_code' => 'IN',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('users')->where('id', $user->id)->delete();
    }

    public function test_address_index_remains_after_consolidation(): void
    {
        $this->assertContains(
            'customer_addresses_user_id_is_default_index',
            collect(Schema::getIndexes('customer_addresses'))->pluck('name'),
        );
    }

    public function test_obsolete_compatibility_migrations_are_absent(): void
    {
        $this->assertSame([], glob(database_path('migrations/*change_customer_addresses_user_fk_to_restrict.php')));
        $this->assertSame([], glob(database_path('migrations/*widen_otp_challenges_identifier_to_255.php')));
    }

    public function test_mysql_foreign_key_uses_original_name_with_restrict(): void
    {
        $constraints = DB::select(
            "SELECT CONSTRAINT_NAME, DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_addresses'",
        );

        $this->assertCount(1, $constraints);
        $this->assertSame('customer_addresses_user_id_foreign', $constraints[0]->CONSTRAINT_NAME);
        $this->assertSame('RESTRICT', strtoupper($constraints[0]->DELETE_RULE));
    }
}
