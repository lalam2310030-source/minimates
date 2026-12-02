<?php

namespace Tests\Feature\AdminAuth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private function provision(array $overrides = [])
    {
        $password = 'Aa1!'.bin2hex(random_bytes(16));
        $data = array_replace(['name' => 'Test Operator', 'email' => 'operator@example.test', 'phone' => '01712345678', 'password' => $password, 'confirmation' => $password], $overrides);

        return $this->artisan('minimates:admin-create')
            ->expectsQuestion('Administrator name', $data['name'])
            ->expectsQuestion('Administrator email', $data['email'])
            ->expectsQuestion('Administrator phone', $data['phone'])
            ->expectsQuestion('Administrator password', $data['password'])
            ->expectsQuestion('Confirm administrator password', $data['confirmation']);
    }

    public function test_command_provisions_new_admin_with_normalized_email_and_one_hash(): void
    {
        $password = 'Aa1!'.bin2hex(random_bytes(16));
        $this->provision(['email' => ' OPERATOR@example.test ', 'password' => $password, 'confirmation' => $password])
            ->expectsOutput('Administrator created successfully. Sign in through the Administration Portal.')->doesntExpectOutput($password)->assertSuccessful();
        $admin = User::where('email', 'operator@example.test')->sole();
        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($admin->isProvider());
        $this->assertFalse($admin->isCustomer());
        $this->assertNotSame($password, $admin->password);
        $this->assertTrue(Hash::check($password, $admin->password));
        $this->assertDatabaseCount('users', 1);
    }

    #[DataProvider('existingRoles')]
    public function test_existing_account_is_never_promoted_or_overwritten(string $role): void
    {
        $user = User::factory()->create(['email' => 'operator@example.test', 'account_type' => $role, 'password' => 'Aa1!'.bin2hex(random_bytes(16))]);
        $original = $user->fresh()->getAttributes();
        $this->provision()->assertFailed();
        $this->assertSame($original, $user->fresh()->getAttributes());
        $this->assertDatabaseCount('users', 1);
    }

    public static function existingRoles(): array
    {
        return [['customer'], ['provider'], ['admin']];
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_details_and_weak_or_unconfirmed_passwords_create_nothing(array $input): void
    {
        $this->provision($input)->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }

    public static function invalidInput(): array
    {
        return [
            [['name' => '']], [['email' => 'invalid']], [['phone' => 'invalid']],
            [['password' => 'short', 'confirmation' => 'short']],
            [['password' => bin2hex(random_bytes(16)), 'confirmation' => bin2hex(random_bytes(16))]],
            [['password' => str_repeat('a', 20), 'confirmation' => str_repeat('a', 20)]],
            [['password' => 'Aa1!'.str_repeat('x', 73), 'confirmation' => 'Aa1!'.str_repeat('x', 73)]],
            [['password' => "Aa1!abcdefgh\0z", 'confirmation' => "Aa1!abcdefgh\0z"]],
        ];
    }

    public function test_noninteractive_command_refuses_to_create_default_admin(): void
    {
        $this->artisan('minimates:admin-create', ['--no-interaction' => true])
            ->expectsOutput('Administrator provisioning requires an interactive trusted terminal.')->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_unique_constraint_handles_a_racing_insert_without_promoting_the_existing_account(): void
    {
        User::creating(function (User $user) {
            DB::table('users')->insert([
                'name' => 'Racing Customer', 'email' => $user->email, 'phone' => $user->phone,
                'password' => Hash::make('Aa1!'.bin2hex(random_bytes(16))), 'account_type' => 'customer',
            ]);
        });
        try {
            $this->provision()->expectsOutput('That email is already registered. Existing accounts are never promoted.')->assertFailed();
            $this->assertSame('customer', User::sole()->account_type);
            $this->assertDatabaseCount('users', 1);
        } finally {
            User::flushEventListeners();
        }
    }
}
