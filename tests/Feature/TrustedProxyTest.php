<?php

namespace Tests\Feature;

use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    public function test_forwarded_headers_from_trusted_proxy_are_honored(): void
    {
        // Même câblage que bootstrap/app.php, avec la valeur posée par la stack.
        putenv('TRUSTED_PROXIES=*');
        $_ENV['TRUSTED_PROXIES'] = '*';
        $this->refreshApplication();

        $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.5'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'])
            ->get('/');

        $this->assertTrue(request()->isSecure());
        $this->assertSame('203.0.113.9', request()->ip());
        $response->assertHeader('Strict-Transport-Security');

        putenv('TRUSTED_PROXIES');
        unset($_ENV['TRUSTED_PROXIES']);
    }
}
