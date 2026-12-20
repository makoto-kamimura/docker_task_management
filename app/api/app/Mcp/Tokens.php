<?php

namespace App\Mcp;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * AI 連携トークン (MCP 用。README の 5.1 節・17 章)。Sanctum の personal_access_tokens に login_method = mcp で持つ。
 * 平文は Sanctum の {id}|{token} ではなく lc_mcp_ で始まる独自の形にし、token 列にはその SHA-256 を入れる。
 * 通常の API (auth:sanctum) では使えない (AppServiceProvider)
 */
class Tokens
{
    public const LOGIN_METHOD = 'mcp';

    public const PREFIX = 'lc_mcp_';

    /** 権限ごとの abilities */
    public const ABILITIES = [
        'read' => ['mcp:read'],
        'read_write' => ['mcp:read', 'mcp:write'],
    ];

    public static function find(string $plain): ?PersonalAccessToken
    {
        return PersonalAccessToken::where('token', hash('sha256', $plain))->where('login_method', self::LOGIN_METHOD)->first();
    }

    public static function permission(PersonalAccessToken $token): string
    {
        return in_array('mcp:write', $token->abilities ?? [], true) ? 'read_write' : 'read';
    }

    public static function isExpired(PersonalAccessToken $token): bool
    {
        return $token->expires_at !== null && $token->expires_at->isPast();
    }

    /** 作る。平文を返す (平文は保存しない) */
    public static function issue(User $user, string $name, string $permission, int $days): array
    {
        $plain = self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $token = $user->tokens()->create([
            'name' => $name,
            'token' => hash('sha256', $plain),
            'abilities' => self::ABILITIES[$permission],
            'expires_at' => now()->addDays($days),
        ]);
        $token->forceFill(['login_method' => self::LOGIN_METHOD])->save();

        return [$plain, $token];
    }

    public static function of(User $user)
    {
        return $user->tokens()->where('login_method', self::LOGIN_METHOD);
    }
}
