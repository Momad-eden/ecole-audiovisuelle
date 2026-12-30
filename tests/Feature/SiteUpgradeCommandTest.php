<?php

namespace Tests\Feature;

use App\Models\Setting;
use Database\Seeders\ContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteUpgradeCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_old_base_goes_through_every_upgrade_then_only_refreshes_links(): void
    {
        $this->seed(ContentSeeder::class);
        Setting::current()->forceFill(['site_version' => null])->save();

        $this->artisan('emsi:mise-a-niveau')
            ->expectsOutputToContain('→ emsi:site-v2')
            ->expectsOutputToContain('→ emsi:site-v4')
            ->assertSuccessful();
        $this->assertSame(4, Setting::current()->fresh()->site_version);

        $this->artisan('emsi:mise-a-niveau')
            ->doesntExpectOutputToContain('→ emsi:site-v2')
            ->expectsOutputToContain('→ emsi:site-v4')
            ->assertSuccessful();
    }
}
