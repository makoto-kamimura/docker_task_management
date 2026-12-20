<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 「AI との連携」の設定とトークン (README の 5.1 節・17 章) */
class SettingsTest extends TestCase
{
    use McpHelpers, RefreshDatabase;

    private string $login;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMcp();
        $this->user->forceFill(['mcp_access' => 'off'])->save();
        $this->login = $this->loginToken();
    }

    private function auth(?string $token = null): array
    {
        return ['Authorization' => 'Bearer '.($token ?? $this->login)];
    }

    public function test_show_and_set_access(): void
    {
        $this->getJson('/api/v1/me/mcp', $this->auth())->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('available', true)
            ->assertJsonPath('access', 'off')
            ->assertJsonPath('endpoint', 'https://task.test/api/v1/mcp')
            ->assertJsonPath('oauth', false);
        $this->putJson('/api/v1/me/mcp-access', ['access' => 'read'], $this->auth())->assertOk()->assertJsonPath('access', 'read');
        $this->putJson('/api/v1/me/mcp-access', ['access' => 'all'], $this->auth())->assertUnprocessable();
        $this->assertSame('read', $this->user->fresh()->mcp_access);
    }

    public function test_issue_list_and_revoke_tokens(): void
    {
        $res = $this->postJson('/api/v1/me/mcp-tokens', ['name' => 'Claude Code（自宅の PC）', 'permission' => 'read', 'expires_in_days' => 90], $this->auth())->assertCreated();
        $plain = $res->json('token');
        $this->assertMatchesRegularExpression('/^lc_mcp_[A-Za-z0-9_-]{43}$/', $plain);
        $this->assertSame('read', $res->json('permission'));
        $this->assertStringNotContainsString($plain, json_encode($this->getJson('/api/v1/me/mcp-tokens', $this->auth())->json()));
        $this->assertSame(['Claude Code（自宅の PC）'], array_column($this->getJson('/api/v1/me/mcp-tokens', $this->auth())->json(), 'name'));

        // 設定がオフのあいだは使えない。オンにすると使える
        $this->rpc('tools/list', [], $plain)->assertForbidden();
        $this->putJson('/api/v1/me/mcp-access', ['access' => 'read_write'], $this->auth());
        $this->assertCount(6, $this->rpc('tools/list', [], $plain)->json('result.tools'));

        // 使うと最後に使った日時が残り、最近の操作に出る
        $this->toolResult('get_dashboard', [], $plain);
        $show = $this->getJson('/api/v1/me/mcp', $this->auth())->json();
        $this->assertNotNull($show['tokens'][0]['last_used_at']);
        $this->assertSame('ダッシュボード', $show['calls'][0]['title']);
        $this->assertTrue($show['calls'][0]['ok']);

        $this->deleteJson('/api/v1/me/mcp-tokens/'.$res->json('id'), [], $this->auth())->assertOk();
        $this->rpc('tools/list', [], $plain)->assertUnauthorized();
        $this->deleteJson('/api/v1/me/mcp-tokens/'.$res->json('id'), [], $this->auth())->assertNotFound();
    }

    public function test_token_validation_and_limit(): void
    {
        $this->postJson('/api/v1/me/mcp-tokens', ['name' => '', 'permission' => 'read', 'expires_in_days' => 30], $this->auth())->assertUnprocessable();
        $this->postJson('/api/v1/me/mcp-tokens', ['name' => 'x', 'permission' => 'admin', 'expires_in_days' => 30], $this->auth())->assertUnprocessable();
        $this->postJson('/api/v1/me/mcp-tokens', ['name' => 'x', 'permission' => 'read', 'expires_in_days' => 0], $this->auth())->assertUnprocessable();
        $this->postJson('/api/v1/me/mcp-tokens', ['name' => str_repeat('あ', 51), 'permission' => 'read', 'expires_in_days' => 30], $this->auth())->assertUnprocessable();
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/me/mcp-tokens', ['name' => "t{$i}", 'permission' => 'read', 'expires_in_days' => 30], $this->auth())->assertCreated();
        }
        $this->postJson('/api/v1/me/mcp-tokens', ['name' => 't10', 'permission' => 'read', 'expires_in_days' => 30], $this->auth())->assertUnprocessable();
    }

    public function test_tokens_of_other_users_cannot_be_revoked(): void
    {
        $other = $this->makeUser('read_write');
        $otherToken = $this->mcpToken($other);
        $id = Tokens::of($other)->value('id');
        $this->deleteJson("/api/v1/me/mcp-tokens/{$id}", [], $this->auth())->assertNotFound();
        $this->rpc('tools/list', [], $otherToken)->assertOk();
        // ログインのトークンは、AI 連携トークンの取り消しでは消せない
        $loginId = $this->user->tokens()->where(fn ($q) => $q->whereNull('login_method')->orWhere('login_method', 'pwd'))->value('id');
        $this->deleteJson("/api/v1/me/mcp-tokens/{$loginId}", [], $this->auth())->assertNotFound();
        $this->getJson('/api/v1/me/mcp', $this->auth())->assertOk();
    }

    public function test_demo_account_cannot_turn_on_or_issue(): void
    {
        $demo = $this->makeUser('off', 'test@example.com');
        $login = $this->loginToken($demo);
        $this->getJson('/api/v1/me/mcp', $this->auth($login))->assertOk()->assertJsonPath('available', false);
        $this->putJson('/api/v1/me/mcp-access', ['access' => 'read'], $this->auth($login))->assertUnprocessable();
        $this->postJson('/api/v1/me/mcp-tokens', ['name' => 'x', 'permission' => 'read', 'expires_in_days' => 30], $this->auth($login))->assertForbidden();
    }

    public function test_sso_only_does_not_block_mcp_tokens(): void
    {
        config(['sso.issuer' => 'https://idp.test/', 'sso.client_id' => 'task', 'sso.client_secret' => 's']);
        $this->user->forceFill(['sso_only' => true, 'mcp_access' => 'read'])->save();
        $this->rpc('tools/list', [], $this->mcpToken())->assertOk();
    }
}
