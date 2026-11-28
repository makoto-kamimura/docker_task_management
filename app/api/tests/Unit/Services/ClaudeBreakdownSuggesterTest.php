<?php

namespace Tests\Unit\Services;

use App\Models\Task;
use App\Models\User;
use App\Services\AiBreakdown\AiBreakdownException;
use App\Services\AiBreakdown\ClaudeBreakdownSuggester;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/**
 * Claude API は呼ばない。HTTP の送り先を偽物にして、送る中身と答えの読み方を確かめる。
 */
class ClaudeBreakdownSuggesterTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{request: RequestInterface}> */
    private array $history = [];

    private function suggester(array $responses, ?string $key = 'sk-ant-test'): ClaudeBreakdownSuggester
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new ClaudeBreakdownSuggester($key, 'claude-opus-5-5', 30, new GuzzleClient(['handler' => $stack]));
    }

    private static function message(array $content, string $stopReason = 'end_turn'): Response
    {
        return new Response(200, ['content-type' => 'application/json'], json_encode([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => $content,
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 20],
        ]));
    }

    private static function stepsBlock(array $steps): array
    {
        return ['type' => 'text', 'text' => json_encode(['steps' => $steps], JSON_UNESCAPED_UNICODE)];
    }

    private function task(): Task
    {
        $user = User::factory()->create();
        $root = Task::factory()->for($user)->create(['title' => 'Webアプリを作れるようになる']);
        $task = Task::factory()->for($user)->create(['title' => 'Reactを勉強する', 'parent_id' => $root->id]);
        Task::factory()->for($user)->create(['title' => '環境を作る', 'parent_id' => $task->id]);
        Task::factory()->for($user)->archived()->create(['title' => 'やめた案', 'parent_id' => $task->id]);

        return $task;
    }

    public function test_disabled_without_key(): void
    {
        $this->assertFalse($this->suggester([], null)->enabled());
        $this->assertFalse($this->suggester([], '')->enabled());
        $this->expectException(AiBreakdownException::class);
        $this->suggester([], null)->suggest($this->task(), null, 2);
    }

    public function test_sends_structured_output_request_and_reads_steps(): void
    {
        $suggester = $this->suggester([self::message([self::stepsBlock([
            ['title' => '公式チュートリアルを読む', 'duration_minutes' => 20, 'children' => []],
            ['title' => 'カウンターを作る', 'duration_minutes' => 50, 'children' => [
                ['title' => '画面を書く', 'duration_minutes' => 25],
                ['title' => 'ボタンを足す', 'duration_minutes' => 25],
            ]],
        ])])]);

        $steps = $suggester->suggest($this->task(), '週末に', 2);

        $this->assertSame('公式チュートリアルを読む', $steps[0]['title']);
        $this->assertSame(['画面を書く', 'ボタンを足す'], array_column($steps[1]['children'], 'title'));

        $this->assertCount(1, $this->history);
        $request = $this->history[0]['request'];
        $this->assertSame('/v1/messages', $request->getUri()->getPath());
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $this->assertSame('Bearer sk-ant-test', $request->getHeaderLine('Authorization'));

        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('claude-opus-5-5', $body['model']);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame('medium', $body['output_config']['effort']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertArrayNotHasKey('thinking', $body);
        $this->assertArrayNotHasKey('temperature', $body);

        // 送るのは、このタスク・祖先・有効な子のタイトルと補足だけ
        $text = $body['messages'][0]['content'];
        $this->assertStringContainsString('"task": "Reactを勉強する"', $text);
        $this->assertStringContainsString('Webアプリを作れるようになる', $text);
        $this->assertStringContainsString('環境を作る', $text);
        $this->assertStringNotContainsString('やめた案', $text);
        $this->assertStringContainsString('週末に', $text);
    }

    public function test_refusal_becomes_a_user_facing_error(): void
    {
        $suggester = $this->suggester([self::message([], 'refusal')]);

        try {
            $suggester->suggest($this->task(), null, 2);
            $this->fail('例外が出るはず');
        } catch (AiBreakdownException $e) {
            $this->assertSame(422, $e->status);
        }
    }

    public function test_uses_text_after_the_last_fallback_block(): void
    {
        $suggester = $this->suggester([self::message([
            ['type' => 'text', 'text' => '{"steps":[{"title":"途中まで'],
            ['type' => 'fallback', 'from' => ['model' => 'claude-opus-5-5'], 'to' => ['model' => 'claude-opus-4-8']],
            self::stepsBlock([['title' => '代わりの案', 'duration_minutes' => 15, 'children' => []]]),
        ])]);

        $this->assertSame('代わりの案', $suggester->suggest($this->task(), null, 2)[0]['title']);
    }

    public function test_unreadable_output_is_an_error(): void
    {
        $suggester = $this->suggester([self::message([['type' => 'text', 'text' => 'すみません']])]);

        $this->expectException(AiBreakdownException::class);
        $suggester->suggest($this->task(), null, 2);
    }

    public function test_rate_limit_is_reported_as_busy_after_one_retry(): void
    {
        $limited = fn () => new Response(429, ['content-type' => 'application/json', 'retry-after' => '0'], json_encode([
            'type' => 'error', 'error' => ['type' => 'rate_limit_error', 'message' => 'rate limited'],
        ]));
        $suggester = $this->suggester([$limited(), $limited()]);

        try {
            $suggester->suggest($this->task(), null, 2);
            $this->fail('例外が出るはず');
        } catch (AiBreakdownException $e) {
            $this->assertSame(503, $e->status);
            $this->assertStringContainsString('混み合って', $e->getMessage());
        }
        $this->assertCount(2, $this->history);
    }

    public function test_only_existing_children_in_output_is_an_error(): void
    {
        $suggester = $this->suggester([self::message([self::stepsBlock([
            ['title' => '環境を作る', 'duration_minutes' => 15, 'children' => []],
        ])])]);

        try {
            $suggester->suggest($this->task(), null, 2);
            $this->fail('例外が出るはず');
        } catch (AiBreakdownException $e) {
            $this->assertSame(422, $e->status);
        }
    }

    public function test_normalize_cleans_titles_minutes_duplicates_and_depth(): void
    {
        $steps = ClaudeBreakdownSuggester::normalize([
            ['title' => "  チュートリアルを\n読む  ", 'duration_minutes' => 2, 'children' => []],
            ['title' => 'チュートリアルを 読む', 'duration_minutes' => 15, 'children' => []],
            ['title' => '環境 を作る', 'duration_minutes' => 15, 'children' => []],
            ['title' => '', 'duration_minutes' => 15, 'children' => []],
            ['title' => 123, 'duration_minutes' => 15],
            ['title' => '長い作業', 'duration_minutes' => 999.6, 'children' => [
                ['title' => '前半', 'duration_minutes' => 30],
                ['title' => '前半', 'duration_minutes' => 30],
                ['title' => '後半', 'duration_minutes' => 'たくさん'],
            ]],
            ['title' => '孫が1つだけ', 'duration_minutes' => 40, 'children' => [['title' => 'ひとつ', 'duration_minutes' => 40]]],
            ['title' => str_repeat('あ', 250), 'children' => []],
        ], 2, ['環境を作る']);

        $this->assertSame([
            ['title' => 'チュートリアルを 読む', 'duration_minutes' => 5, 'children' => []],
            ['title' => '長い作業', 'duration_minutes' => 240, 'children' => [
                ['title' => '前半', 'duration_minutes' => 30],
                ['title' => '後半', 'duration_minutes' => null],
            ]],
            ['title' => '孫が1つだけ', 'duration_minutes' => 40, 'children' => []],
            ['title' => str_repeat('あ', 200), 'duration_minutes' => null, 'children' => []],
        ], $steps);
    }

    public function test_normalize_drops_grandchildren_when_only_one_level_is_allowed(): void
    {
        $steps = ClaudeBreakdownSuggester::normalize([
            ['title' => '子', 'duration_minutes' => 60, 'children' => [['title' => '孫1'], ['title' => '孫2']]],
        ], 1);

        $this->assertSame([], $steps[0]['children']);
    }

    public function test_normalize_caps_the_number_of_steps(): void
    {
        $raw = array_map(fn ($i) => ['title' => "手順{$i}", 'duration_minutes' => 15, 'children' => array_map(
            fn ($j) => ['title' => "孫{$j}", 'duration_minutes' => 15], range(1, 10),
        )], range(1, 12));

        $steps = ClaudeBreakdownSuggester::normalize($raw, 2);

        $this->assertCount(ClaudeBreakdownSuggester::MAX_STEPS, $steps);
        $this->assertCount(ClaudeBreakdownSuggester::MAX_SUBSTEPS, $steps[0]['children']);
    }

    public function test_schema_is_closed_at_every_level(): void
    {
        $schema = ClaudeBreakdownSuggester::schema();
        $step = $schema['properties']['steps']['items'];
        $leaf = $step['properties']['children']['items'];

        foreach ([$schema, $step, $leaf] as $object) {
            $this->assertFalse($object['additionalProperties']);
            $this->assertSame(array_keys($object['properties']), $object['required']);
        }
    }

    public function test_user_content_says_when_grandchildren_are_not_allowed(): void
    {
        $task = $this->task();

        $this->assertStringContainsString('孫（children）は作らない', ClaudeBreakdownSuggester::userContent($task, [], null, 1));
        $this->assertStringContainsString('孫（children）を付けてよい', ClaudeBreakdownSuggester::userContent($task, [], null, 2));
        $this->assertStringContainsString('"note_from_user": null', ClaudeBreakdownSuggester::userContent($task, [], '  ', 2));
    }
}
