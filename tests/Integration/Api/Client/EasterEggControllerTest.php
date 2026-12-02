<?php

namespace Pterodactyl\Tests\Integration\Api\Client;

use Pterodactyl\Models\User;
use Illuminate\Support\Facades\DB;

class EasterEggControllerTest extends ClientApiIntegrationTestCase
{
    private function enableEaster(): void
    {
        config(['app.holiday_themes' => json_encode([
            'halloween' => false,
            'christmas' => false,
            'easter' => true,
            'always_on' => true,
        ])]);
    }

    public function testEggCanBeClaimedOncePerYear(): void
    {
        $this->enableEaster();

        /** @var User $user */
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/client/account/easter-egg')
            ->assertOk()
            ->assertJson(['available' => true, 'found' => false]);

        $response = $this->actingAs($user)->postJson('/api/client/account/easter-egg')->assertOk();
        $this->assertNotEmpty($response->json('message'));

        $this->assertSame(1, DB::table('easter_egg_claims')->where('user_id', $user->id)->count());

        $this->actingAs($user)->postJson('/api/client/account/easter-egg')->assertStatus(409);

        $this->actingAs($user)->getJson('/api/client/account/easter-egg')
            ->assertOk()
            ->assertJson(['available' => false, 'found' => true]);
    }

    public function testEveryUserGetsTheirOwnEgg(): void
    {
        $this->enableEaster();

        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($first)->postJson('/api/client/account/easter-egg')->assertOk();
        $this->actingAs($second)->postJson('/api/client/account/easter-egg')->assertOk();
    }

    public function testEggCannotBeClaimedWhenEasterThemeIsOff(): void
    {
        config(['app.holiday_themes' => '{}']);

        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/client/account/easter-egg')->assertNotFound();
        $this->actingAs($user)->getJson('/api/client/account/easter-egg')
            ->assertOk()
            ->assertJson(['available' => false]);
    }
}
