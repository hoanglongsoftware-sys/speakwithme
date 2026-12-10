<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_guest_only_sees_approved_global_content(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('cards/public.txt', 'public illustration');
        $public = DB::table('cards')->first();
        DB::table('cards')->where('id', $public->id)->update(['image' => 'cards/public.txt']);
        $private = DB::table('cards')->insertGetId([
            'category_id' => $public->category_id, 'author_id' => $public->author_id,
            'child_id' => DB::table('children')->value('id'), 'label' => 'Riêng tư',
            'spoken' => 'Riêng tư', 'icon' => '🔒', 'status' => 'approved', 'image' => 'cards/public.txt',
        ]);
        $pending = DB::table('cards')->insertGetId([
            'category_id' => $public->category_id, 'author_id' => $public->author_id,
            'label' => 'Chờ duyệt', 'spoken' => 'Chờ duyệt', 'icon' => '⏳', 'status' => 'pending', 'image' => 'cards/public.txt',
        ]);
        $this->getJson('/api/public/workspace?child=1')->assertOk()->assertJsonPath('guest', true)
            ->assertJsonCount(14, 'cards')->assertJsonMissing(['label' => 'Riêng tư'])
            ->assertJsonMissing(['label' => 'Chờ duyệt'])->assertJsonMissingPath('children')
            ->assertJsonMissingPath('users')->assertJsonMissingPath('cards.0.author_id')->assertJsonMissingPath('lessons.0.answer');
        $this->get('/api/cards/'.$public->id.'/media/image')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson("/api/cards/$private/media/image")->assertNotFound();
        $this->getJson("/api/cards/$pending/media/image")->assertNotFound();
        $this->getJson('/api/admin')->assertUnauthorized();
        $this->postJson('/api/children', ['name' => 'Không ghi', 'voice_rate' => 1])->assertUnauthorized();
    }

    public function test_public_practice_does_not_record_activity_for_any_child(): void
    {
        $lesson = DB::table('lessons')->first();
        $this->postJson("/api/public/lessons/$lesson->id/attempts", ['answer' => $lesson->answer])->assertOk()->assertJsonPath('correct', true);
        $this->postJson("/api/public/lessons/$lesson->id/attempts", ['answer' => 99])->assertUnprocessable();
        DB::table('lessons')->where('id', $lesson->id)->update(['published' => false]);
        $this->postJson("/api/public/lessons/$lesson->id/attempts", ['answer' => 0])->assertNotFound();
        $this->assertDatabaseCount('activities', 0);
    }

    public function test_registration_cannot_create_admin_or_access_existing_profiles(): void
    {
        $input = ['name' => 'Phụ huynh mới', 'email' => 'new@example.test', 'password' => 'LongRandomPassword!26', 'password_confirmation' => 'LongRandomPassword!26', 'role' => 'admin'];
        $this->postJson('/api/register', $input)->assertUnprocessable();
        $input['role'] = 'parent';
        $this->postJson('/api/register', $input)->assertCreated()->assertJsonStructure(['token']);
        $this->getJson('/api/public/workspace')->assertOk()->assertJsonPath('user.role', 'parent')->assertJsonCount(0, 'children');
        $this->getJson('/api/workspace?child=1')->assertNotFound();
        $this->getJson('/api/admin')->assertForbidden();
        $user = DB::table('users')->where('email', $input['email'])->first();
        $this->assertTrue(Hash::check($input['password'], $user->password));
        $this->postJson('/api/register', $input)->assertUnprocessable();
        $this->postJson('/api/logout')->assertOk();
        $this->getJson('/api/public/workspace')->assertJsonPath('guest', true);
    }
}
