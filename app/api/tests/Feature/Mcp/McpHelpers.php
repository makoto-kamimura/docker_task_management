<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tokens;
use App\Models\Task;
use App\Models\User;
use Illuminate\Testing\TestResponse;

/** MCP のテストの共通の準備 (README の 5.1 節・18.11 節) */
trait McpHelpers
{
    protected User $user;

    protected function setUpMcp(): void
    {
        config([
            'mcp.enabled' => true,
            'mcp.resource_url' => 'https://task.test/api/v1/mcp',
            'mcp.oauth_issuer' => '',
            'mcp.allowed_origins' => ['https://task.test'],
        ]);
        $this->user = $this->makeUser('read_write');
    }

    protected function makeUser(string $access = 'read_write', ?string $email = null): User
    {
        // Faker の safeEmail は @example.com（デモ扱い）になることがあるので、決まった形にする
        $user = User::factory()->create(['email' => $email ?? 'u'.User::count().'-'.bin2hex(random_bytes(4)).'@test.local']);
        $user->forceFill(['mcp_access' => $access])->save();

        return $user;
    }

    /** ログインのトークン (pwd) */
    protected function loginToken(?User $user = null): string
    {
        return ($user ?? $this->user)->createToken('api')->plainTextToken;
    }

    /** AI 連携トークンを作る (平文を返す) */
    protected function mcpToken(?User $user = null, string $permission = 'read_write', ?\DateTimeInterface $expiresAt = null): string
    {
        [$plain, $token] = Tokens::issue($user ?? $this->user, 'test', $permission, 30);
        if ($expiresAt !== null) {
            $token->forceFill(['expires_at' => $expiresAt])->save();
        }

        return $plain;
    }

    protected function makeTask(string $title, array $extra = [], ?User $user = null): Task
    {
        return Task::factory()->create(['user_id' => ($user ?? $this->user)->id, 'title' => $title, 'deadline_type' => 'none'] + $extra);
    }

    /** /api/v1/mcp に生の本文を送る */
    protected function mcpRaw(string $body, ?string $token, array $headers = []): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        foreach ($headers as $k => $v) {
            $key = strtoupper(str_replace('-', '_', $k));
            if ($v === null) {
                unset($server[$key === 'CONTENT_TYPE' ? $key : 'HTTP_'.$key]);
            } else {
                $server[$key === 'CONTENT_TYPE' ? $key : 'HTTP_'.$key] = $v;
            }
        }

        return $this->call('POST', '/api/v1/mcp', [], [], [], $server, $body);
    }

    protected function rpc(string $method, array $params = [], ?string $token = null, array $headers = [], mixed $id = 1): TestResponse
    {
        $msg = ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method];
        if ($params !== []) {
            $msg['params'] = $params;
        }

        return $this->mcpRaw(json_encode($msg), $token, $headers);
    }

    /** 2026-07-28 の要求 (ヘッダーと _meta をそろえる) */
    protected function rpcModern(string $method, array $params, string $token, array $headers = []): TestResponse
    {
        $params['_meta'] = ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => new \stdClass];
        $h = ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => $method];
        if ($method === 'tools/call') {
            $h['Mcp-Name'] = $params['name'];
        }

        return $this->rpc($method, $params, $token, $headers + $h);
    }

    protected function callTool(string $name, array $args = [], ?string $token = null): TestResponse
    {
        return $this->rpc('tools/call', ['name' => $name, 'arguments' => (object) $args], $token ?? $this->mcpToken());
    }

    /** 成功したツールの structuredContent */
    protected function toolResult(string $name, array $args = [], ?string $token = null): array
    {
        $res = $this->callTool($name, $args, $token)->assertOk();
        $this->assertFalse($res->json('result.isError'), json_encode($res->json(), JSON_UNESCAPED_UNICODE));

        return $res->json('result.structuredContent');
    }

    /** 業務上のエラーの code */
    protected function toolErrorCode(string $name, array $args = [], ?string $token = null): string
    {
        $res = $this->callTool($name, $args, $token)->assertOk();
        $this->assertTrue($res->json('result.isError'), json_encode($res->json(), JSON_UNESCAPED_UNICODE));

        $this->assertArrayNotHasKey('structuredContent', $res->json('result'));
        $this->assertMatchesRegularExpression('/^\[([a-z_]+)\] ./u', $res->json('result.content.0.text'));
        preg_match('/^\[([a-z_]+)\]/', $res->json('result.content.0.text'), $m);

        return $m[1];
    }
}
