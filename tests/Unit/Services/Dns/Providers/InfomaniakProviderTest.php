<?php

namespace Pterodactyl\Tests\Unit\Services\Dns\Providers;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Tests\TestCase;
use Pterodactyl\Enums\Subdomain\Providers;
use Pterodactyl\Exceptions\Dns\DnsProviderException;
use Pterodactyl\Services\Dns\Providers\InfomaniakProvider;

class InfomaniakProviderTest extends TestCase
{
    private const BASE = 'https://api.infomaniak.com';

    private function provider(array $config = []): InfomaniakProvider
    {
        return new InfomaniakProvider(array_merge(['api_token' => 'secret-token'], $config));
    }

    public function testEnumResolvesInfomaniakProvider(): void
    {
        $this->assertSame(InfomaniakProvider::class, Providers::getClass('infomaniak'));
    }

    public function testValidateConfigurationRequiresToken(): void
    {
        $this->expectException(DnsProviderException::class);

        (new InfomaniakProvider([]))->validateConfiguration([]);
    }

    public function testConnectionUsesConfiguredZone(): void
    {
        Http::fake([self::BASE . '/2/domains/example.com/zones' => Http::response(['result' => 'success', 'data' => []])]);

        $this->assertTrue($this->provider(['zone' => 'Example.com.'])->testConnection());

        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->url() === self::BASE . '/2/domains/example.com/zones'
            && $request->hasHeader('Authorization', 'Bearer secret-token'));
    }

    public function testConnectionWithoutZoneListsDomainProducts(): void
    {
        Http::fake([self::BASE . '/1/product*' => Http::response(['result' => 'success', 'data' => []])]);

        $this->assertTrue($this->provider()->testConnection());

        Http::assertSent(fn (Request $request) => $request->url() === self::BASE . '/1/product?service_name=domain');
    }

    public function testConnectionReportsRejectedToken(): void
    {
        Http::fake([self::BASE . '/*' => Http::response(['result' => 'error', 'error' => ['code' => 'not_authorized']], 401)]);

        $this->expectException(DnsProviderException::class);

        $this->provider()->testConnection();
    }

    public function testCreateARecord(): void
    {
        Http::fake([self::BASE . '/2/zones/example.com/records' => Http::response(['result' => 'success', 'data' => ['id' => 42]])]);

        $id = $this->provider()->createRecord('example.com', 'play', 'a', '203.0.113.5', 300);

        $this->assertSame('42', $id);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->data() === ['source' => 'play', 'type' => 'A', 'target' => '203.0.113.5', 'ttl' => 300]);
    }

    public function testCreateSrvRecordRelativeToConfiguredZone(): void
    {
        Http::fake([self::BASE . '/2/zones/example.com/records' => Http::response(['result' => 'success', 'data' => ['id' => 7]])]);

        $this->provider(['zone' => 'example.com'])->createRecord('mc.example.com', '_minecraft._tcp.play', 'SRV', [
            'priority' => 0,
            'weight' => 5,
            'port' => 25570,
            'target' => 'play.mc.example.com',
            'content' => 'SRV 0 5 25570 play.mc.example.com',
        ]);

        Http::assertSent(fn (Request $request) => $request['source'] === '_minecraft._tcp.play.mc'
            && $request['type'] === 'SRV'
            && $request['target'] === '0 5 25570 play.mc.example.com');
    }

    public function testCreateSurfacesApiError(): void
    {
        Http::fake([self::BASE . '/*' => Http::response([
            'result' => 'error',
            'error' => ['code' => 'validation_failed', 'description' => 'Record already exists'],
        ], 422)]);

        try {
            $this->provider()->createRecord('example.com', 'play', 'A', '203.0.113.5');
            $this->fail('Expected a DnsProviderException.');
        } catch (DnsProviderException $exception) {
            $this->assertStringContainsString('Record already exists', $exception->getMessage());
        }
    }

    public function testUpdateKeepsSourceAndType(): void
    {
        Http::fake([
            self::BASE . '/2/zones/example.com/records/42' => Http::sequence()
                ->push(['result' => 'success', 'data' => ['id' => 42, 'source' => 'play', 'type' => 'A', 'target' => '203.0.113.5', 'ttl' => 300]])
                ->push(['result' => 'success', 'data' => ['id' => 42]]),
        ]);

        $this->assertTrue($this->provider()->updateRecord('example.com', '42', '198.51.100.9'));

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->data() === ['source' => 'play', 'type' => 'A', 'target' => '198.51.100.9', 'ttl' => 300]);
    }

    public function testDeleteToleratesMissingRecord(): void
    {
        Http::fake([self::BASE . '/2/zones/example.com/records/42' => Http::response(['result' => 'error'], 404)]);

        $this->provider()->deleteRecord('example.com', '42');

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
    }

    public function testListRecordsFiltersByNameAndType(): void
    {
        Http::fake([self::BASE . '/2/zones/example.com/records' => Http::response(['result' => 'success', 'data' => [
            ['id' => 1, 'source' => 'play', 'type' => 'A'],
            ['id' => 2, 'source' => 'play', 'type' => 'AAAA'],
            ['id' => 3, 'source' => 'other', 'type' => 'A'],
        ]])]);

        $records = $this->provider()->listRecords('example.com', 'play.example.com', 'a');

        $this->assertSame([1], array_column($records, 'id'));
    }
}
