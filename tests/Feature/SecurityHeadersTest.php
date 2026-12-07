<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** v2.146.4 -- security headers and AI-crawler refusal (Founder 7 Des 2026). */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_response_carries_a_narrow_csp(): void
    {
        $r = $this->get('/login');
        $csp = (string) $r->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringNotContainsString('script-src', $csp);
    }

    public function test_hsts_is_not_sent_outside_production(): void
    {
        $this->assertFalse($this->get('/login')->headers->has('Strict-Transport-Security'));
    }

    public function test_hsts_is_sent_in_production_over_https(): void
    {
        config(['ioms.public_url' => 'https://iomsuite.com']);
        $this->app->detectEnvironment(fn () => 'production');
        $r = $this->get('https://iomsuite.com/login');
        $this->assertSame('max-age=31536000; includeSubDomains', $r->headers->get('Strict-Transport-Security'));
    }

    public function test_robots_refuses_ai_crawlers_in_production(): void
    {
        config(['ioms.public_url' => 'https://iomsuite.com']);
        $this->app->detectEnvironment(fn () => 'production');
        $body = $this->get('https://iomsuite.com/robots.txt')->getContent();
        $this->assertStringContainsString("User-agent: GPTBot\n", $body);
        $this->assertStringContainsString("User-agent: CCBot\n", $body);
        $this->assertMatchesRegularExpression('/User-agent: Wget\nDisallow: \/\n/', $body);
        $this->assertStringContainsString("User-agent: *\nAllow: /", $body);
    }
}
