<?php

namespace App\Console\Commands;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SeedDemo extends Command
{
    protected $signature = 'speakwithme:seed-demo {--force : Xác nhận tạo dữ liệu mẫu trên production}';

    protected $description = 'Khởi tạo database trống với tài khoản mẫu có mật khẩu ngẫu nhiên riêng';

    public function handle(): int
    {
        if (app()->environment('production') && !$this->option('force')) {
            $this->error('Production cần --force. Không thay đổi dữ liệu.');
            return self::FAILURE;
        }

        $path = storage_path('app/private/demo-accounts.json');
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true) && !is_dir(dirname($path))) {
            $this->error('Không tạo được thư mục credential.');
            return self::FAILURE;
        }
        // Exclusive creation prevents concurrent runs and preserves existing passwords.
        $file = @fopen($path, 'x');
        if (!$file) {
            $this->error('File credential đã tồn tại hoặc không ghi được. Không thay đổi dữ liệu.');
            return self::FAILURE;
        }

        try {
            if (!chmod($path, 0600)) {
                throw new \RuntimeException('Không đặt được quyền riêng tư cho credential.');
            }
            $passwords = [];
            $accounts = [];
            foreach (['admin', 'parent', 'teacher', 'child'] as $role) {
                $passwords[$role] = bin2hex(random_bytes(12));
                $accounts[] = ['role' => $role, 'email' => "$role@speakwithme.test", 'password' => $passwords[$role]];
            }
            $json = json_encode(['notice' => 'Dữ liệu hư cấu. Giữ kín mật khẩu, đặc biệt tài khoản admin.', 'accounts' => $accounts], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
            if (fwrite($file, $json) !== strlen($json) || !fflush($file)) {
                throw new \RuntimeException('Không ghi được credential.');
            }
            DB::transaction(function () use ($passwords) {
                foreach (['users', 'children', 'child_user', 'categories', 'cards', 'lessons', 'favorites', 'schedule_items', 'activities'] as $table) {
                    if (DB::table($table)->exists()) {
                        throw new \RuntimeException('Database đã có dữ liệu. Không seed hoặc ghi đè.');
                    }
                }
                (new DatabaseSeeder)->seedDemo($passwords);
            });
        } catch (\Throwable $error) {
            fclose($file);
            unlink($path);
            report($error);
            $this->error($error->getMessage());
            return self::FAILURE;
        }
        fclose($file);
        $this->info('Đã tạo 4 tài khoản, 1 hồ sơ, 4 nhóm, 14 thẻ, 2 bài tập và 2 hoạt động lịch.');
        $this->line('Credential riêng: '.$path.' (không đưa lên Git hoặc gửi qua chat).');
        return self::SUCCESS;
    }
}
