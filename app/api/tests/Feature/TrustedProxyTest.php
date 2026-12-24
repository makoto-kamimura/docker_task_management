<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    public function test_client_ip_comes_from_the_proxy_header(): void
    {
        Route::get('/_test/ip', fn (Request $request) => $request->ip());

        $this->withServerVariables(['REMOTE_ADDR' => '172.20.0.5'])
            ->withHeader('X-Forwarded-For', '203.0.113.7')
            ->get('/_test/ip')
            ->assertOk()
            ->assertSee('203.0.113.7');
    }
}
