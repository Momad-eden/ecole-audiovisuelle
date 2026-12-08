<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Double authentification : obligatoire pour la direction et la gestion (caisse, pièces d'identité), facultative ailleurs. */
class MultiFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_management_must_set_it_up_before_entering_the_admin(): void
    {
        foreach ([UserRole::DIRECTEUR, UserRole::GESTIONNAIRE] as $role) {
            $user = User::factory()->create(['role' => $role->value, 'app_authentication_secret' => null]);
            $this->actingAs($user)->get('/admin')->assertRedirectContains('multi-factor-authentication');
        }
    }

    public function test_other_roles_may_enter_without_it(): void
    {
        foreach ([UserRole::SECRETAIRE, UserRole::COMMUNICATION, UserRole::COMMERCIAL] as $role) {
            $user = User::factory()->create(['role' => $role->value, 'app_authentication_secret' => null]);
            $this->actingAs($user)->get('/admin')->assertOk();
        }
    }

    public function test_once_set_up_management_enters_and_the_secret_is_encrypted(): void
    {
        $user = User::factory()->create(['role' => UserRole::DIRECTEUR->value, 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP']);

        $this->actingAs($user)->get('/admin')->assertOk();
        $this->assertNotSame('JBSWY3DPEHPK3PXP', DB::table('users')->where('id', $user->id)->value('app_authentication_secret'));
        $this->assertSame('JBSWY3DPEHPK3PXP', $user->fresh()->getAppAuthenticationSecret());
    }
}
