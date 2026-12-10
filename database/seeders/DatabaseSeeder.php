<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new \RuntimeException('Dữ liệu demo chỉ dùng trong môi trường local hoặc testing.');
        }

        $this->seedDemo(array_fill_keys(['admin', 'parent', 'teacher', 'child'], 'MayNoi2026!'));
    }

    public function seedDemo(array $passwords): void
    {
        foreach (['admin', 'parent', 'teacher', 'child'] as $role) {
            if (!isset($passwords[$role]) || strlen($passwords[$role]) < 10) {
                throw new \InvalidArgumentException('Mật khẩu seeding không hợp lệ.');
            }
        }

        DB::transaction(function () use ($passwords) {
            $users = [];
            foreach (['admin' => 'Quản trị demo', 'parent' => 'Phụ huynh demo', 'teacher' => 'Giáo viên demo', 'child' => 'Bạn Mây'] as $role => $name) {
                $email = "$role@speakwithme.test";
                $users[$role] = DB::table('users')->where('email', $email)->value('id')
                    ?? DB::table('users')->insertGetId(['email' => $email, 'name' => $name, 'role' => $role, 'password' => Hash::make($passwords[$role])]);
            }
            if (DB::table('categories')->exists()) {
                return;
            }
            $child = DB::table('children')->insertGetId(['name' => 'Bạn Mây']);
            foreach (['parent', 'teacher', 'child'] as $role) {
                DB::table('child_user')->insert(['child_id' => $child, 'user_id' => $users[$role]]);
            }
            foreach ([
                ['Ghép câu', '💬', [['Con', '🙋'], ['Muốn', '💭', 'muốn'], ['Không muốn', '✋', 'không muốn']]],
                ['Nhu cầu', '💧', [['Uống nước', '💧', 'uống nước'], ['Ăn cơm', '🍚', 'ăn cơm'], ['Đi vệ sinh', '🚻', 'đi vệ sinh'], ['Cần giúp đỡ', '🤝', 'Con cần giúp đỡ']]],
                ['Cảm xúc', '😊', [['Con vui', '😊'], ['Con buồn', '😢'], ['Con thấy đau', '🩹'], ['Con mệt', '😴']]],
                ['Hoạt động', '🎨', [['Đọc sách', '📖', 'đọc sách'], ['Vẽ tranh', '🎨', 'vẽ tranh'], ['Đi chơi', '🛝', 'đi chơi']]],
            ] as [$name, $icon, $cards]) {
                $category = DB::table('categories')->insertGetId(compact('name', 'icon'));
                foreach ($cards as $card) {
                    [$label, $symbol] = $card;
                    $spoken = $card[2] ?? $label;
                    DB::table('cards')->insert(['category_id' => $category, 'author_id' => $users['admin'], 'label' => $label, 'spoken' => $spoken ?? $label, 'icon' => $symbol, 'status' => 'approved']);
                }
            }
            DB::table('schedule_items')->insert([
                ['child_id' => $child, 'day' => now('Asia/Bangkok')->toDateString(), 'at' => '08:00', 'title' => 'Đọc sách', 'icon' => '📖'],
                ['child_id' => $child, 'day' => now('Asia/Bangkok')->toDateString(), 'at' => '10:00', 'title' => 'Uống nước', 'icon' => '💧'],
            ]);
            DB::table('lessons')->insert([
                ['title' => 'Em muốn uống nước', 'prompt' => 'Em chọn hình nào khi khát nước?', 'choices' => json_encode(['📖 Đọc sách', '💧 Uống nước', '🛝 Đi chơi'], JSON_UNESCAPED_UNICODE), 'answer' => 1, 'published' => true],
                ['title' => 'Nhận biết cảm xúc', 'prompt' => 'Hình nào diễn tả niềm vui?', 'choices' => json_encode(['😊 Con vui', '😢 Con buồn', '😴 Con mệt'], JSON_UNESCAPED_UNICODE), 'answer' => 0, 'published' => true],
            ]);
        });
    }
}
