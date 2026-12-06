<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function loginAs(string $role): void
    {
        $this->postJson('/api/login', ['email' => "$role@speakwithme.test", 'password' => 'MayNoi2026!'])
            ->assertOk()->assertJsonStructure(['token']);
    }

    public function test_both_entry_points_render(): void
    {
        $this->get('/')->assertOk()->assertSee('Tiếng nói của em')->assertSee('lang="vi"', false);
        $this->get('/admin')->assertOk();
    }

    public function test_child_cannot_read_other_profiles_or_access_adult_controls(): void
    {
        $this->getJson('/api/workspace')->assertUnauthorized();
        $this->loginAs('child');
        $child = DB::table('children')->first()->id;
        $other = DB::table('children')->insertGetId(['name' => 'Hồ sơ riêng']);
        $this->getJson("/api/workspace?child=$child")->assertOk()->assertJsonCount(1, 'children')->assertJsonMissingPath('lessons.0.answer');
        $this->getJson("/api/workspace?child=$other")->assertNotFound();
        $this->getJson('/api/admin')->assertForbidden();
        $this->getJson("/api/children/$child/progress")->assertForbidden();
        $this->postJson('/api/children', ['name' => 'Test', 'voice_rate' => 1])->assertForbidden();
    }

    public function test_private_media_and_card_require_review_and_membership(): void
    {
        Storage::fake('local');
        $this->loginAs('parent');
        $child = DB::table('children')->first()->id;
        $category = DB::table('categories')->first()->id;
        $input = ['child_id' => $child, 'category_id' => $category, 'label' => 'Thẻ riêng',
            'spoken' => 'Thẻ riêng', 'icon' => '💧', 'image' => UploadedFile::fake()->image('card.png')];
        $id = $this->post('/api/cards', $input, ['Accept' => 'application/json'])->assertCreated()->json('id');
        $url = "/api/cards/$id/media/image";
        $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson('/api/logout')->assertOk();
        $this->loginAs('child');
        $this->get($url)->assertNotFound();
        $this->getJson("/api/workspace?child=$child")->assertJsonMissing(['label' => 'Thẻ riêng']);
        $this->loginAs('admin');
        $this->patchJson("/api/admin/cards/$id", ['status' => 'approved'])->assertNoContent();
        $this->loginAs('child');
        $this->get($url)->assertOk();
        $this->putJson("/api/children/$child/favorites/$id", ['enabled' => true])->assertNoContent();
        $this->getJson("/api/workspace?child=$child")->assertJsonPath('favorites.0', $id);
        $this->loginAs('parent');
        $input['label'] = 'Thẻ đã sửa';
        unset($input['image']);
        $this->postJson("/api/cards/$id", $input)->assertOk();
        $this->loginAs('child');
        $this->get($url)->assertNotFound();
    }

    public function test_schedule_progress_and_teacher_revocation(): void
    {
        $this->loginAs('parent');
        $child = DB::table('children')->first()->id;
        $day = '2026-12-01';
        $path = "/api/children/$child";
        $event = $this->postJson("$path/schedule", ['day' => $day, 'at' => '12:30', 'title' => 'Ăn trưa', 'icon' => '🍚'])->assertCreated()->json('id');
        $this->postJson('/api/logout');
        $this->loginAs('child');
        $this->patchJson("$path/schedule/$event", ['done' => true])->assertNoContent();
        $this->getJson("$path/schedule?day=$day")->assertJsonPath('0.title', 'Ăn trưa');
        $this->postJson("$path/lessons/1/attempts", ['answer' => 1])->assertJsonPath('correct', true);
        $this->postJson("$path/speech", ['phrase' => 'Nội dung riêng tư'])->assertNoContent();
        $this->loginAs('teacher');
        $this->getJson("$path/progress")->assertJsonPath('correct', 1)->assertJsonPath('speech', 1)->assertJsonMissing(['phrase' => 'Nội dung riêng tư']);
        $this->loginAs('parent');
        $this->putJson("$path/teacher", ['email' => 'teacher@speakwithme.test', 'enabled' => false])->assertNoContent();
        $this->loginAs('teacher');
        $this->getJson("$path/progress")->assertNotFound();
    }

    public function test_admin_content_and_account_validation(): void
    {
        $this->loginAs('admin');
        $this->getJson('/api/admin')->assertOk()->assertJsonPath('childCount', 1)->assertJsonCount(4, 'users');
        $this->postJson('/api/admin/categories', ['name' => 'Nhu cầu', 'icon' => '💧'])->assertUnprocessable();
        $this->postJson('/api/admin/categories', ['name' => 'Màu sắc', 'icon' => '🎨'])->assertCreated();
        $lesson = ['title' => 'Màu sắc', 'prompt' => 'Chọn màu xanh', 'choices' => ['Đỏ', 'Xanh'], 'answer' => 2, 'published' => true];
        $this->postJson('/api/admin/lessons', $lesson)->assertUnprocessable();
        $lesson['answer'] = 1;
        $this->postJson('/api/admin/lessons', $lesson)->assertCreated();
        $teacher = DB::table('users')->where('role', 'teacher')->value('id');
        $this->patchJson("/api/admin/users/$teacher", ['active' => false])->assertNoContent();
        $this->postJson('/api/login', ['email' => 'teacher@speakwithme.test', 'password' => 'MayNoi2026!'])->assertUnprocessable();
    }
}
