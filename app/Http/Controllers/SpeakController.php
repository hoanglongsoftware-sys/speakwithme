<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Hash, Storage};
use Illuminate\Validation\Rule;

class SpeakController extends Controller
{
    public function register(Request $r)
    {
        $input = $r->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:12|max:72|confirmed',
            'role' => 'required|in:parent,teacher',
        ]);
        $id = DB::table('users')->insertGetId([
            'name' => $input['name'], 'email' => $input['email'],
            'password' => Hash::make($input['password']), 'role' => $input['role'], 'active' => true,
        ]);
        Auth::loginUsingId($id);
        $r->session()->regenerate();

        return response()->json(['token' => csrf_token()], 201);
    }

    public function publicWorkspace(Request $r)
    {
        if ($r->user()) {
            return $this->workspace($r);
        }
        return [
            'guest' => true,
            'categories' => DB::table('categories')->orderBy('id')->get(),
            'cards' => $this->visibleCards(null)->orderBy('id')
                ->get(['id', 'category_id', 'label', 'spoken', 'icon', 'image', 'audio'])
                ->map($this->cardView(...)),
            'lessons' => $this->lessons()->where('published', true)->orderBy('id')
                ->get(['id', 'title', 'prompt', 'choices'])->map(function ($lesson) {
                    $lesson->choices = json_decode($lesson->choices);
                    return $lesson;
                }),
        ];
    }

    public function publicAttempt(Request $r, int $lesson)
    {
        $item = $this->lessons()->where('id', $lesson)->where('published', true)->first();
        abort_unless($item, 404);
        $input = $r->validate(['answer' => 'required|integer|min:0|max:'.(count(json_decode($item->choices)) - 1)]);
        return ['correct' => (int) $item->answer === (int) $input['answer']];
    }

    public function login(Request $r)
    {
        $input = $r->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:128']);
        abort_unless(Auth::attempt($input + ['active' => true]), 422, 'Email hoặc mật khẩu chưa đúng.');
        $r->session()->regenerate();

        return ['token' => csrf_token()];
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return ['token' => csrf_token()];
    }

    private function actor(Request $r, array $roles = [])
    {
        $user = $r->user();
        abort_unless($user->active && (!$roles || in_array($user->role, $roles, true)), 403);

        return $user;
    }

    private function children($user)
    {
        return DB::table('children')->whereIn('id', DB::table('child_user')->select('child_id')->where('user_id', $user->id));
    }

    private function child(Request $r, int $id, array $roles = [])
    {
        $user = $this->actor($r, $roles);
        abort_unless($this->children($user)->where('id', $id)->exists(), 404);

        return $user;
    }

    private function visibleCards(?int $child)
    {
        return DB::table('cards')->where('status', 'approved')->where(function ($q) use ($child) {
            $q->whereNull('child_id');
            if ($child) {
                $q->orWhere('child_id', $child);
            }
        });
    }

    private function cardView($card)
    {
        foreach (['image', 'audio'] as $type) {
            $card->$type = $card->$type ? "/api/cards/{$card->id}/media/$type" : null;
        }

        return $card;
    }

    private function lessons()
    {
        return DB::table('lessons');
    }

    public function workspace(Request $r)
    {
        $user = $this->actor($r);
        $r->validate(['child' => 'sometimes|integer|min:1']);
        $child = $r->integer('child') ?: null;
        if ($child) {
            $this->child($r, $child);
        }
        $ownCards = [];
        if ($child && in_array($user->role, ['parent', 'teacher'], true)) {
            $ownCards = DB::table('cards')->where('child_id', $child)->orderBy('id')->get()->map($this->cardView(...));
        }

        return [
            'user' => $user->only(['id', 'name', 'email', 'role']),
            'children' => $this->children($user)->orderBy('id')->get(),
            'categories' => DB::table('categories')->orderBy('id')->get(),
            'cards' => $this->visibleCards($child)->orderBy('id')->get()->map($this->cardView(...)),
            'ownCards' => $ownCards,
            'favorites' => $child ? DB::table('favorites')->where('child_id', $child)->pluck('card_id') : [],
            'lessons' => $this->lessons()->where('published', true)->orderBy('id')->get(['id', 'title', 'prompt', 'choices'])->map(function ($lesson) {
                $lesson->choices = json_decode($lesson->choices);
                return $lesson;
            }),
        ];
    }

    public function createChild(Request $r)
    {
        $user = $this->actor($r, ['parent', 'teacher']);
        $input = $r->validate(['name' => 'required|string|max:60', 'voice_rate' => 'required|numeric|between:0.5,1.5']);

        return DB::transaction(function () use ($input, $user) {
            $id = DB::table('children')->insertGetId($input);
            DB::table('child_user')->insert(['child_id' => $id, 'user_id' => $user->id]);

            return response()->json(['id' => $id], 201);
        });
    }

    public function editChild(Request $r, int $child)
    {
        $this->child($r, $child, ['parent', 'teacher']);
        DB::table('children')->where('id', $child)->update($r->validate(['name' => 'required|string|max:60', 'voice_rate' => 'required|numeric|between:0.5,1.5']));

        return response()->noContent();
    }

    public function teacher(Request $r, int $child)
    {
        $this->child($r, $child, ['parent']);
        $input = $r->validate(['email' => 'required|email|max:255', 'enabled' => 'required|boolean']);
        $id = DB::table('users')->where('role', 'teacher')->where('email', $input['email'])->value('id');
        abort_unless($id, 422, 'Không tìm thấy tài khoản giáo viên.');
        $key = ['child_id' => $child, 'user_id' => $id];
        if ($input['enabled']) {
            DB::table('child_user')->insertOrIgnore($key);
        } else {
            DB::table('child_user')->where($key)->delete();
        }

        return response()->noContent();
    }

    private function activity(int $child, string $kind, ?bool $success = null): void
    {
        DB::table('activities')->insert(['child_id' => $child, 'kind' => $kind, 'success' => $success, 'created_at' => now()]);
    }

    public function speech(Request $r, int $child)
    {
        $this->child($r, $child);
        $this->activity($child, 'speech');

        return response()->noContent();
    }

    public function progress(Request $r, int $child)
    {
        $this->child($r, $child, ['parent', 'teacher']);
        $items = DB::table('activities')->where('child_id', $child);
        $recent = (clone $items)->where('created_at', '>=', now()->subDays(7));

        return [
            'speech' => (clone $recent)->where('kind', 'speech')->count(),
            'practice' => (clone $recent)->where('kind', 'lesson')->count(),
            'correct' => (clone $recent)->where('kind', 'lesson')->where('success', true)->count(),
            'history' => $items->latest('id')->limit(50)->get(['id', 'kind', 'success', 'created_at'])->map(function ($item) {
                $item->created_at = \Illuminate\Support\Carbon::parse($item->created_at, 'UTC')->toISOString();
                return $item;
            }),
        ];
    }

    public function attempt(Request $r, int $child, int $lesson)
    {
        $this->child($r, $child);
        $item = $this->lessons()->where('id', $lesson)->where('published', true)->first();
        abort_unless($item, 404);
        $input = $r->validate(['answer' => 'required|integer|min:0|max:'.(count(json_decode($item->choices)) - 1)]);
        $correct = (int) $item->answer === (int) $input['answer'];
        $this->activity($child, 'lesson', $correct);

        return compact('correct');
    }

    public function schedule(Request $r, int $child)
    {
        $this->child($r, $child);
        $input = $r->validate(['day' => 'required|date_format:Y-m-d']);

        return DB::table('schedule_items')->where('child_id', $child)->where('day', $input['day'])->orderBy('at')->get();
    }

    public function addSchedule(Request $r, int $child)
    {
        $this->child($r, $child, ['teacher', 'parent']);
        $input = $r->validate(['day' => 'required|date_format:Y-m-d', 'at' => 'required|date_format:H:i', 'title' => 'required|string|max:80', 'icon' => 'required|string|max:16']);

        return response()->json(['id' => DB::table('schedule_items')->insertGetId($input + ['child_id' => $child])], 201);
    }

    public function toggleSchedule(Request $r, int $child, int $item)
    {
        $this->child($r, $child);
        $input = $r->validate(['done' => 'required|boolean']);
        $query = DB::table('schedule_items')->where(['id' => $item, 'child_id' => $child]);
        abort_unless($query->exists(), 404);
        $query->update($input);

        return response()->noContent();
    }

    public function removeSchedule(Request $r, int $child, int $item)
    {
        $this->child($r, $child, ['teacher', 'parent']);
        DB::table('schedule_items')->where(['id' => $item, 'child_id' => $child])->delete();

        return response()->noContent();
    }

    public function favorite(Request $r, int $child, int $card)
    {
        $this->child($r, $child);
        $input = $r->validate(['enabled' => 'required|boolean']);
        $key = ['child_id' => $child, 'card_id' => $card];
        if ($input['enabled']) {
            abort_unless($this->visibleCards($child)->where('id', $card)->exists(), 404);
            DB::table('favorites')->insertOrIgnore($key);
        } else {
            DB::table('favorites')->where($key)->delete();
        }

        return response()->noContent();
    }

    public function saveCard(Request $r, ?int $card = null)
    {
        $user = $this->actor($r, ['parent', 'teacher', 'admin']);
        $input = $r->validate([
            'child_id' => 'nullable|integer|min:1', 'category_id' => 'required|exists:categories,id',
            'label' => 'required|string|max:60', 'spoken' => 'required|string|max:160', 'icon' => 'required|string|max:16',
            'image' => 'nullable|image|mimes:jpeg,png,webp|extensions:jpg,jpeg,png,webp|max:4096',
            'audio' => 'nullable|file|mimes:mp3,wav,ogg,m4a,mp4|extensions:mp3,wav,ogg,m4a|max:8192',
        ]);
        $child = isset($input['child_id']) ? (int) $input['child_id'] : null;
        if ($user->role !== 'admin') {
            abort_unless($child, 422, 'Hãy chọn hồ sơ trẻ.');
            $this->child($r, $child, ['parent', 'teacher']);
        } else {
            abort_if($child, 403);
        }
        $stored = [];
        $obsolete = [];
        try {
            $id = DB::transaction(function () use ($r, $card, $user, $child, $input, &$stored, &$obsolete) {
                $previous = $card ? DB::table('cards')->where('id', $card)->lockForUpdate()->first() : null;
                abort_if($card && (!$previous || (int) $previous->child_id !== (int) $child), 404);
                $data = $input + ['child_id' => $child];
                foreach (['image', 'audio'] as $type) {
                    unset($data[$type]);
                    if ($r->hasFile($type)) {
                        $path = $r->file($type)->store('cards', 'local');
                        abort_unless($path, 500, 'Không lưu được tệp.');
                        $stored[] = $data[$type] = $path;
                        if ($previous?->$type) {
                            $obsolete[] = $previous->$type;
                        }
                    }
                }
                $data += ['author_id' => $user->id, 'status' => 'pending', 'review_note' => null];
                if ($card) {
                    DB::table('cards')->where('id', $card)->update($data);
                    return $card;
                }

                return DB::table('cards')->insertGetId($data);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($stored);
            throw $error;
        }
        Storage::disk('local')->delete($obsolete);

        return response()->json(['id' => $id], $card ? 200 : 201);
    }

    public function media(Request $r, int $card, string $type)
    {
        $user = $r->user() ? $this->actor($r) : null;
        abort_unless(in_array($type, ['image', 'audio'], true), 404);
        $item = DB::table('cards')->find($card);
        abort_unless($item && $item->$type, 404);
        if (!$user) {
            abort_unless(!$item->child_id && $item->status === 'approved', 404);
        } elseif ($user->role !== 'admin') {
            if ($item->child_id) {
                $this->child($r, $item->child_id);
            }
            abort_unless($item->status === 'approved' || ($item->child_id && in_array($user->role, ['teacher', 'parent'], true)), 404);
        }
        $disk = Storage::disk('local');
        abort_unless($disk->exists($item->$type), 404);

        return response()->file($disk->path($item->$type), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function admin(Request $r)
    {
        $this->actor($r, ['admin']);

        return [
            'childCount' => DB::table('children')->count(),
            'users' => DB::table('users')->orderBy('id')->get(['id', 'name', 'email', 'role', 'active']),
            'cards' => DB::table('cards')->orderByDesc('id')->get()->map($this->cardView(...)),
            'categories' => DB::table('categories')->orderBy('id')->get(),
            'lessons' => $this->lessons()->orderBy('id')->get()->map(function ($lesson) {
                $lesson->choices = json_decode($lesson->choices);
                return $lesson;
            }),
        ];
    }

    public function review(Request $r, int $card)
    {
        $this->actor($r, ['admin']);
        $input = $r->validate(['status' => 'required|in:approved,rejected,pending', 'review_note' => 'nullable|required_if:status,rejected|string|max:240']);
        abort_unless(DB::table('cards')->where('id', $card)->exists(), 404);
        DB::table('cards')->where('id', $card)->update($input + ['review_note' => null]);

        return response()->noContent();
    }

    public function category(Request $r, ?int $category = null)
    {
        $this->actor($r, ['admin']);
        $unique = Rule::unique('categories', 'name');
        if ($category) {
            $unique->ignore($category);
        }
        $input = $r->validate(['name' => ['required', 'string', 'max:60', $unique], 'icon' => 'required|string|max:16']);

        return $this->saveRecord('categories', $category, $input);
    }

    public function lesson(Request $r, ?int $lesson = null)
    {
        $this->actor($r, ['admin']);
        $input = $r->validate(['title' => 'required|string|max:100', 'prompt' => 'required|string|max:200',
            'choices' => 'required|array|list|min:2|max:6', 'choices.*' => 'required|string|max:100|distinct',
            'answer' => 'required|integer|min:0', 'published' => 'required|boolean']);
        abort_unless($input['answer'] < count($input['choices']), 422, 'Đáp án phải là một trong các lựa chọn.');
        $input['choices'] = json_encode($input['choices'], JSON_UNESCAPED_UNICODE);

        return $this->saveRecord('lessons', $lesson, $input);
    }

    public function account(Request $r, ?int $user = null)
    {
        $actor = $this->actor($r, ['admin']);
        if ($user) {
            $input = $r->validate(['active' => 'required|boolean']);
            abort_if($user === (int) $actor->id, 422, 'Không thể khóa tài khoản đang dùng.');

            return $this->saveRecord('users', $user, $input);
        }
        $input = $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:255|unique:users',
            'role' => 'required|in:child,parent,teacher,admin', 'password' => 'required|string|min:12|max:72',
            'child_id' => 'nullable|required_if:role,child|exists:children,id']);
        $child = $input['child_id'] ?? null;
        unset($input['child_id']);
        $input['password'] = Hash::make($input['password']);

        return DB::transaction(function () use ($child, $input) {
            $id = DB::table('users')->insertGetId($input);
            if ($child && $input['role'] === 'child') {
                DB::table('child_user')->insert(['child_id' => $child, 'user_id' => $id]);
            }

            return response()->json(['id' => $id], 201);
        });
    }

    private function saveRecord(string $table, ?int $id, array $input)
    {
        if ($id) {
            abort_unless(DB::table($table)->where('id', $id)->exists(), 404);
            DB::table($table)->where('id', $id)->update($input);

            return response()->noContent();
        }

        return response()->json(['id' => DB::table($table)->insertGetId($input)], 201);
    }
}
