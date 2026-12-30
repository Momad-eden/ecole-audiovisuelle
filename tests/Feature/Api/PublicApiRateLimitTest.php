<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Le site Next.js lit l'API depuis le serveur, sous une seule adresse : il ne doit jamais être limité. */
class PublicApiRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_public_site_is_not_limited_but_browsers_are(): void
    {
        config(['services.frontend.revalidate_secret' => 'secret-de-test']);

        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/v1/public/faqs')->assertOk();
        }
        $this->getJson('/api/v1/public/faqs')->assertTooManyRequests();
        $this->getJson('/api/v1/public/faqs', ['X-Frontend-Secret' => 'mauvais-secret'])->assertTooManyRequests();
        $this->getJson('/api/v1/public/faqs', ['X-Frontend-Secret' => 'secret-de-test'])->assertOk();
    }

    public function test_without_a_configured_secret_nobody_is_exempted(): void
    {
        config(['services.frontend.revalidate_secret' => null]);

        for ($i = 0; $i < 120; $i++) {
            $this->getJson('/api/v1/public/faqs')->assertOk();
        }
        $this->getJson('/api/v1/public/faqs', ['X-Frontend-Secret' => ''])->assertTooManyRequests();
    }
}
