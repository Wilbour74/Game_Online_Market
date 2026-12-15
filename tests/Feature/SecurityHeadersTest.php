<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_hardening_headers_are_present_on_a_response(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");

        // La politique complète est servie en observation (Report-Only), pas en blocage.
        $report = $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertNotNull($report);
        $this->assertStringContainsString("default-src 'self'", $report);
        $this->assertStringContainsString("object-src 'none'", $report);

        // Une Permissions-Policy restrictive est posée.
        $this->assertStringContainsString('geolocation=()', $response->headers->get('Permissions-Policy'));

        // La version du serveur ne doit pas fuiter.
        $this->assertFalse($response->headers->has('X-Powered-By'));
    }

    public function test_hsts_is_set_with_subdomains_over_https(): void
    {
        putenv('TRUSTED_PROXIES=*');
        $_ENV['TRUSTED_PROXIES'] = '*';
        $this->refreshApplication();

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.5'])
            ->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('/');

        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        putenv('TRUSTED_PROXIES');
        unset($_ENV['TRUSTED_PROXIES']);
    }
}
