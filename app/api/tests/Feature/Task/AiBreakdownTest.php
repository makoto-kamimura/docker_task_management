<?php

namespace Tests\Feature\Task;

use App\Models\Task;
use App\Models\User;
use App\Services\AiBreakdown\AiBreakdownException;
use App\Services\AiBreakdown\BreakdownQuota;
use App\Services\AiBreakdown\BreakdownSuggester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Fakes\FakeBreakdownSuggester;
use Tests\TestCase;

class AiBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private FakeBreakdownSuggester $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = new FakeBreakdownSuggester;
        $this->app->instance(BreakdownSuggester::class, $this->fake);
        $this->app->instance(BreakdownQuota::class, new BreakdownQuota(3));
    }

    private function authHeader(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('api')->plainTextToken];
    }

    /** ルートから数えて $depth 階層目のタスク（ルート = 1） */
    private function taskAtDepth(User $user, int $depth): Task
    {
        $task = Task::factory()->for($user)->create(['title' => '階層1']);
        for ($d = 2; $d <= $depth; $d++) {
            $task = Task::factory()->for($user)->create(['title' => "階層{$d}", 'parent_id' => $task->id]);
        }

        return $task;
    }

    public function test_status_reports_enabled_and_remaining(): void
    {
        $user = User::factory()->create();

        $this->withHeaders($this->authHeader($user))->getJson('/api/v1/ai/breakdown')
            ->assertOk()
            ->assertExactJson(['data' => ['enabled' => true, 'limit' => 3, 'remaining' => 3]]);
    }

    public function test_status_is_disabled_without_api_key(): void
    {
        $this->fake->isEnabled = false;
        $user = User::factory()->create();

        $this->withHeaders($this->authHeader($user))->getJson('/api/v1/ai/breakdown')
            ->assertOk()->assertJsonPath('data.enabled', false);
    }

    public function test_status_is_disabled_when_daily_limit_is_zero(): void
    {
        $this->app->instance(BreakdownQuota::class, new BreakdownQuota(0));
        $user = User::factory()->create();

        $this->withHeaders($this->authHeader($user))->getJson('/api/v1/ai/breakdown')
            ->assertOk()->assertJsonPath('data.enabled', false);
        $task = Task::factory()->for($user)->create();
        $this->withHeaders($this->authHeader($user))->postJson("/api/v1/tasks/{$task->id}/ai-breakdown")
            ->assertStatus(503);
    }

    public function test_requires_authentication(): void
    {
        $task = Task::factory()->create();

        $this->getJson('/api/v1/ai/breakdown')->assertUnauthorized();
        $this->postJson("/api/v1/tasks/{$task->id}/ai-breakdown")->assertUnauthorized();
        $this->postJson("/api/v1/tasks/{$task->id}/subtasks", ['items' => [['title' => 'x']]])->assertUnauthorized();
    }

    public function test_suggest_returns_steps_without_saving_them(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->for($user)->create(['title' => 'Reactを勉強する']);

        $response = $this->withHeaders($this->authHeader($user))
            ->postJson("/api/v1/tasks/{$task->id}/ai-breakdown", ['hint' => '週末に少しずつ']);

        $response->assertOk()
            ->assertJsonPath('data.levels', 2)
            ->assertJsonPath('data.steps.0.title', '公式チュートリアルを15分読む')
            ->assertJsonPath('data.steps.1.children.1.title', '1つ目の部品を作る')
            ->assertJsonPath('meta.remaining', 2);
        $this->assertSame([['task' => $task->id, 'hint' => '週末に少しずつ', 'levels' => 2]], $this->fake->calls);
        $this->assertSame(1, Task::query()->count());
    }

    public function test_levels_follow_the_depth_limit(): void
    {
        $user = User::factory()->create();
        $depth4 = $this->taskAtDepth($user, 4);

        $this->withHeaders($this->authHeader($user))->postJson("/api/v1/tasks/{$depth4->id}/ai-breakdown")
            ->assertOk()->assertJsonPath('data.levels', 1);
        $this->assertSame(1, $this->fake->calls[0]['levels']);

        $depth5 = Task::factory()->for($user)->create(['parent_id' => $depth4->id]);
        $this->withHeaders($this->authHeader($user))->postJson("/api/v1/tasks/{$depth5->id}/ai-breakdown")
            ->assertStatus(422)->assertJsonPath('message', 'これ以上は分けられません（ツリーは最大5階層までです）。');
        $this->assertCount(1, $this->fake->calls);
    }

    public function test_cannot_suggest_for_other_users_task(): void
    {
        $user = User::factory()->create();
        $other = Task::factory()->create();

        $this->withHeaders($this->authHeader($user))->postJson("/api/v1/tasks/{$other->id}/ai-breakdown")
            ->assertForbidden();
        $this->assertSame([], $this->fake->calls);
    }

    public function test_cannot_suggest_for_archived_task(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->for($user)->archived()->create();

        $this->withHeaders($this->authHeader($user))->postJson("/api/v1/tasks/{$task->id}/ai-breakdown")
            ->assertStatus(422);
    }

    public function test_hint_is_limited_to_200_characters(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->for($user)->create();

        $this->withHeaders($this->authHeader($user))
            ->postJson("/api/v1/tasks/{$task->id}/ai-breakdown", ['hint' => str_repeat('あ', 201)])
            ->assertStatus(422)->assertJsonValidationErrors('hint');
    }

    public function test_disabled_without_api_key(): void
    {
        $this->fake->isEnabled = false;
        $user = User::factory()->create();
        $task = Task::factory()->for($user)->create();

        $this->withHeaders($this->authHeader($user))->postJson("/api/v1/tasks/{$task->id}/ai-breakdown")
            ->assertStatus(503)->assertJsonPath('message', 'AIのタスク分解は準備中です。');
    }

    public function test_daily_limit_counts_only_successful_suggestions_and_resets_next_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-29 23:30', 'Asia/Tokyo'));
        $user = User::factory()->create();
        $task = Task::factory()->for($user)->create();
        $headers = $this->authHeader($user);

        $this->fake->failWith = new AiBreakdownException('AIにつながりませんでした。', 502);
        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$task->id}/ai-breakdown")
            ->assertStatus(502)->assertJsonPath('message', 'AIにつながりませんでした。');
        $this->fake->failWith = null;

        foreach ([2, 1, 0] as $remaining) {
            $this->withHeaders($headers)->postJson("/api/v1/tasks/{$task->id}/ai-breakdown")
                ->assertOk()->assertJsonPath('meta.remaining', $remaining);
        }
        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$task->id}/ai-breakdown")
            ->assertStatus(429);
        $this->assertCount(4, $this->fake->calls);

        // 日本時間の翌日になれば、また使える
        Carbon::setTestNow(Carbon::parse('2026-11-30 00:10', 'Asia/Tokyo'));
        $this->withHeaders($headers)->getJson('/api/v1/ai/breakdown')->assertJsonPath('data.remaining', 3);
        Carbon::setTestNow();
    }

    public function test_daily_limit_is_per_user(): void
    {
        $this->app->instance(BreakdownQuota::class, new BreakdownQuota(1));
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $this->withHeaders($this->authHeader($alice))
            ->postJson('/api/v1/tasks/'.Task::factory()->for($alice)->create()->id.'/ai-breakdown')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->authHeader($bob))
            ->postJson('/api/v1/tasks/'.Task::factory()->for($bob)->create()->id.'/ai-breakdown')->assertOk();
    }

    public function test_store_subtasks_creates_children_and_grandchildren(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->for($user)->create(['title' => 'Reactを勉強する']);

        $response = $this->withHeaders($this->authHeader($user))->postJson("/api/v1/tasks/{$task->id}/subtasks", [
            'items' => [
                ['title' => ' 公式チュートリアルを15分読む ', 'duration_minutes' => 15],
                ['title' => '小さな画面を1つ作る', 'duration_minutes' => 60, 'children' => [
                    ['title' => '画面の部品を書き出す', 'duration_minutes' => 15],
                    ['title' => '1つ目の部品を作る'],
                ]],
            ],
        ]);

        $response->assertCreated()->assertJsonCount(4, 'data');
        $read = Task::query()->where('title', '公式チュートリアルを15分読む')->firstOrFail();
        $this->assertSame($task->id, $read->parent_id);
        $this->assertSame(15, $read->duration_minutes);
        $screen = Task::query()->where('title', '小さな画面を1つ作る')->firstOrFail();
        $this->assertSame(
            ['画面の部品を書き出す', '1つ目の部品を作る'],
            Task::query()->where('parent_id', $screen->id)->orderBy('id')->pluck('title')->all(),
        );
        $this->assertSame(1, Task::query()->where('user_id', $user->id)->whereNull('parent_id')->count());
    }

    public function test_store_subtasks_respects_depth_limit(): void
    {
        $user = User::factory()->create();
        $depth4 = $this->taskAtDepth($user, 4);
        $headers = $this->authHeader($user);

        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$depth4->id}/subtasks", [
            'items' => [['title' => '子', 'children' => [['title' => '孫1'], ['title' => '孫2']]]],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$depth4->id}/subtasks", [
            'items' => [['title' => '子だけ']],
        ])->assertCreated();
    }

    public function test_store_subtasks_rejects_other_users_task_and_archived_task(): void
    {
        $user = User::factory()->create();
        $headers = $this->authHeader($user);
        $other = Task::factory()->create();
        $archived = Task::factory()->for($user)->archived()->create();

        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$other->id}/subtasks", ['items' => [['title' => 'x']]])
            ->assertForbidden();
        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$archived->id}/subtasks", ['items' => [['title' => 'x']]])
            ->assertStatus(422);
        $this->assertSame(0, Task::query()->where('title', 'x')->count());
    }

    public function test_store_subtasks_validates_items(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->for($user)->create();
        $headers = $this->authHeader($user);

        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$task->id}/subtasks", ['items' => []])
            ->assertStatus(422);
        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$task->id}/subtasks", [
            'items' => array_fill(0, 9, ['title' => 'x']),
        ])->assertStatus(422);
        $this->withHeaders($headers)->postJson("/api/v1/tasks/{$task->id}/subtasks", [
            'items' => [['title' => str_repeat('a', 201)]],
        ])->assertStatus(422);
        $this->assertSame(1, Task::query()->count());
    }
}
