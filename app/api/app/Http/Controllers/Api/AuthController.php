<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnforceLoginMethod;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Services\LoginThrottle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => Hash::make($request->validated('password')),
        ]);

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        $throttle = new LoginThrottle($user, $request->validated('email'), $request->ip());
        if (($wait = $throttle->retryAfter()) !== null) {
            return response()->json([
                'message' => 'ログインの失敗が続いています。'.(int) ceil($wait / 60).'分ほど待ってから、もう一度お試しください。',
            ], 429, ['Retry-After' => (string) $wait]);
        }

        if (! $user) {
            // 利用者がいるときと同じだけの計算をしてから断る
            Hash::make('dummy');
        }

        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            $throttle->fail();
            throw ValidationException::withMessages([
                'email' => ['メールアドレスまたはパスワードが正しくありません。'],
            ]);
        }
        $throttle->succeed();

        // 「SSO だけ」にした人は、パスワードが正しくても SSO へ案内する
        // (パスワードを確かめたあとに判定するので、パスワードを知らない人には設定が分からない)
        if (! EnforceLoginMethod::loginMethodAllowed($user, 'pwd')) {
            return response()->json([
                'message' => 'このアカウントは SSO でのみログインできます。「SSO でログイン」を使ってください',
            ], 403);
        }

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }
}
