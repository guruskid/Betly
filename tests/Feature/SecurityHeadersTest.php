<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_sets_content_security_policy_and_baseline_headers(): void
    {
        $response = (new SecurityHeaders)->handle(
            Request::create('https://example.test/admin'),
            fn (): Response => new Response('ok'),
        );

        $this->assertStringContainsString("script-src 'self' 'unsafe-inline'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertNotNull($response->headers->get('Permissions-Policy'));
    }

    public function test_sets_hsts_only_for_secure_production_requests(): void
    {
        $middleware = new SecurityHeaders;
        $this->app->detectEnvironment(fn (): string => 'production');

        try {
            $secure = $middleware->handle(
                Request::create('https://example.test/admin'),
                fn (): Response => new Response('ok'),
            );
            $insecure = $middleware->handle(
                Request::create('http://example.test/admin'),
                fn (): Response => new Response('ok'),
            );
        } finally {
            $this->app->detectEnvironment(fn (): string => 'testing');
        }

        $this->assertNotNull($secure->headers->get('Strict-Transport-Security'));
        $this->assertNull($insecure->headers->get('Strict-Transport-Security'));
    }
}
