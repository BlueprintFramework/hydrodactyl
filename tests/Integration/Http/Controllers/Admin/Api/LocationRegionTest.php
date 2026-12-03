<?php

namespace Pterodactyl\Tests\Integration\Http\Controllers\Admin\Api;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Location;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

class LocationRegionTest extends IntegrationTestCase
{
    private function admin(): User
    {
        return User::factory()->create(['root_admin' => true]);
    }

    /**
     * A location can be created with a region; the flag code is stored upper-case.
     */
    public function testLocationCanBeCreatedWithRegion()
    {
        $this->actingAs($this->admin())
            ->postJson('/admin/api/locations', [
                'short' => 'de.fra',
                'long' => 'Frankfurt',
                'region_flag' => 'de',
                'region_name' => 'Frankfurt am Main',
            ])
            ->assertCreated()
            ->assertJsonPath('data.region.flag', 'DE')
            ->assertJsonPath('data.region.name', 'Frankfurt am Main');

        $this->assertDatabaseHas('locations', [
            'short' => 'de.fra',
            'region_flag' => 'DE',
            'region_name' => 'Frankfurt am Main',
        ]);
    }

    /**
     * Clearing both region fields removes the region.
     */
    public function testRegionCanBeCleared()
    {
        $location = Location::factory()->create(['region_flag' => 'US', 'region_name' => 'Dallas']);

        $this->actingAs($this->admin())
            ->patchJson('/admin/api/locations/' . $location->id, [
                'short' => $location->short,
                'long' => $location->long,
                'region_flag' => '',
                'region_name' => '',
            ])
            ->assertOk()
            ->assertJsonPath('data.region', null);

        $location->refresh();
        $this->assertNull($location->region_flag);
        $this->assertNull($location->region_name);
    }

    /**
     * The flag must be a two-letter country code.
     */
    public function testInvalidFlagIsRejected()
    {
        $this->actingAs($this->admin())
            ->postJson('/admin/api/locations', [
                'short' => 'bad.flag',
                'region_flag' => 'USA',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.meta.source_field', 'region_flag');
    }

    /**
     * Nodes inherit the region of the location they are assigned to.
     */
    public function testNodesInheritLocationRegion()
    {
        $location = Location::factory()->create(['region_flag' => 'NL', 'region_name' => 'Amsterdam']);
        $node = Node::factory()->create(['location_id' => $location->id]);

        $this->actingAs($this->admin())
            ->getJson('/admin/api/nodes/' . $node->id)
            ->assertOk()
            ->assertJsonPath('data.region.flag', 'NL')
            ->assertJsonPath('data.region.name', 'Amsterdam');

        $this->actingAs($this->admin())
            ->getJson('/admin/api/nodes')
            ->assertOk()
            ->assertJsonPath('data.0.region.name', 'Amsterdam');

        $this->actingAs($this->admin())
            ->getJson('/admin/api/locations/' . $location->id)
            ->assertOk()
            ->assertJsonPath('data.region.flag', 'NL');
    }

    /**
     * Nodes in a location without a region report no region.
     */
    public function testNodesWithoutRegionReportNull()
    {
        $node = Node::factory()->create(['location_id' => Location::factory()->create()->id]);

        $this->actingAs($this->admin())
            ->getJson('/admin/api/nodes/' . $node->id)
            ->assertOk()
            ->assertJsonPath('data.region', null);
    }
}
