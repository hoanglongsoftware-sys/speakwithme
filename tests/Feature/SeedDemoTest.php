<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeedDemoTest extends TestCase
{
    use RefreshDatabase;

    private string $privatePath;
    private string $previousStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousStorage = storage_path();
        $this->privatePath = sys_get_temp_dir().'/speakwithme-seed-test-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($this->privatePath);
    }

    protected function tearDown(): void
    {
        @unlink($this->privatePath.'/app/private/demo-accounts.json');
        @rmdir($this->privatePath.'/app/private');
        @rmdir($this->privatePath.'/app');
        @rmdir($this->privatePath);
        $this->app->useStoragePath($this->previousStorage);
        parent::tearDown();
    }

    public function test_production_requires_explicit_force(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('speakwithme:seed-demo')->assertExitCode(1);
        $this->assertDatabaseCount('users', 0);
        $this->assertFileDoesNotExist(storage_path('app/private/demo-accounts.json'));
    }

    public function test_seed_generates_distinct_passwords_and_working_accounts(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('speakwithme:seed-demo', ['--force' => true])->assertSuccessful();
        $accounts = json_decode(file_get_contents(storage_path('app/private/demo-accounts.json')), true)['accounts'];
        $this->assertCount(4, array_unique(array_column($accounts, 'password')));
        $this->assertDatabaseCount('users', 4);
        $this->assertDatabaseCount('cards', 14);
        $this->assertDatabaseCount('child_user', 3);
        // HTTP tests use Laravel's testing CSRF handling; production was only for the command guard.
        $this->app['env'] = 'testing';
        foreach ($accounts as $account) {
            $user = DB::table('users')->where('email', $account['email'])->first();
            $this->assertTrue(Hash::check($account['password'], $user->password));
            $this->assertNotSame('MayNoi2026!', $account['password']);
            $this->postJson('/api/login', ['email' => $account['email'], 'password' => $account['password']])->assertOk();
            $this->getJson('/api/admin')->assertStatus($account['role'] === 'admin' ? 200 : 403);
            $this->postJson('/api/logout')->assertOk();
        }
        $original = file_get_contents(storage_path('app/private/demo-accounts.json'));
        $this->artisan('speakwithme:seed-demo', ['--force' => true])->assertExitCode(1);
        $this->assertSame($original, file_get_contents(storage_path('app/private/demo-accounts.json')));
    }

    public function test_existing_data_is_preserved_without_credential_file(): void
    {
        $this->seed();
        $before = DB::table('users')->pluck('password', 'email')->all();
        $this->artisan('speakwithme:seed-demo', ['--force' => true])->assertExitCode(1);
        $this->assertSame($before, DB::table('users')->pluck('password', 'email')->all());
        $this->assertDatabaseCount('children', 1);
        $this->assertFileDoesNotExist(storage_path('app/private/demo-accounts.json'));
    }
}
