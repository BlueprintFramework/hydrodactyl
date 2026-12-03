<?php

namespace Pterodactyl\Tests\Unit\Services\Dns\Providers;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Pterodactyl\Exceptions\Dns\DnsProviderException;
use Pterodactyl\Services\Dns\Providers\OvhProvider;
use Pterodactyl\Tests\TestCase;

class OvhProviderTest extends TestCase
{
    private const CONFIG = [
        'application_key' => 'app-key',
        'application_secret' => 'app-secret',
        'consumer_key' => 'consumer-key',
    ];

    private array $history = [];
    private MockHandler $mock;

    private function provider(array $responses, array $config = self::CONFIG): OvhProvider
    {
        $this->history = [];
        $this->mock = new MockHandler($responses);
        $stack = HandlerStack::create($this->mock);
        $stack->push(Middleware::history($this->history));

        return new OvhProvider($config, new Client(['handler' => $stack]));
    }

    private function time(): Response
    {
        return new Response(200, [], (string) time());
    }

    private function jsonResponse(mixed $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }

    public function testRequestsAreSignedForTheDefaultEuropeanEndpoint(): void
    {
        $this->provider([$this->time(), $this->jsonResponse(['example.com'])])->testConnection();

        $this->assertCount(2, $this->history);
        $this->assertSame('https://eu.api.ovh.com/1.0/auth/time', (string) $this->history[0]['request']->getUri());

        $request = $this->history[1]['request'];
        $url = 'https://eu.api.ovh.com/1.0/domain/zone';
        $timestamp = $request->getHeaderLine('X-Ovh-Timestamp');

        $this->assertSame($url, (string) $request->getUri());
        $this->assertSame('app-key', $request->getHeaderLine('X-Ovh-Application'));
        $this->assertSame('consumer-key', $request->getHeaderLine('X-Ovh-Consumer'));
        $this->assertSame(
            '$1$' . sha1("app-secret+consumer-key+GET+{$url}++{$timestamp}"),
            $request->getHeaderLine('X-Ovh-Signature')
        );
    }

    public function testEndpointSelectsTheRegion(): void
    {
        $this->provider([$this->time(), $this->jsonResponse([])], self::CONFIG + ['endpoint' => 'ovh-ca'])->testConnection();

        $this->assertSame('https://ca.api.ovh.com/1.0/domain/zone', (string) $this->history[1]['request']->getUri());
    }

    public function testRejectedCredentialsReportAuthenticationFailure(): void
    {
        $this->expectException(DnsProviderException::class);
        $this->expectExceptionMessage(__('exceptions.dns.authentication_failed', ['provider' => 'ovh']));

        $this->provider([$this->time(), $this->jsonResponse(['message' => 'Invalid credential'], 403)])->testConnection();
    }

    public function testCreatesAnARecordAndRefreshesTheZone(): void
    {
        $provider = $this->provider([$this->time(), $this->jsonResponse(['id' => 1234]), new Response(200, [], 'null')]);

        $id = $provider->createRecord('example.com', 'play', 'A', '203.0.113.10', 30);

        $this->assertSame('1234', $id);

        $create = $this->history[1]['request'];
        $this->assertSame('POST', $create->getMethod());
        $this->assertSame('https://eu.api.ovh.com/1.0/domain/zone/example.com/record', (string) $create->getUri());
        $this->assertSame(
            ['fieldType' => 'A', 'subDomain' => 'play', 'target' => '203.0.113.10', 'ttl' => 60],
            json_decode((string) $create->getBody(), true)
        );

        $timestamp = $create->getHeaderLine('X-Ovh-Timestamp');
        $this->assertSame(
            '$1$' . sha1('app-secret+consumer-key+POST+https://eu.api.ovh.com/1.0/domain/zone/example.com/record+' . $create->getBody() . "+{$timestamp}"),
            $create->getHeaderLine('X-Ovh-Signature')
        );

        $refresh = $this->history[2]['request'];
        $this->assertSame('POST', $refresh->getMethod());
        $this->assertSame('https://eu.api.ovh.com/1.0/domain/zone/example.com/refresh', (string) $refresh->getUri());
    }

    public function testCreatesAnSrvRecordFromTheSubdomainFeatureShape(): void
    {
        $provider = $this->provider([$this->time(), $this->jsonResponse(['id' => 99]), new Response(200, [], 'null')]);

        $provider->createRecord('example.com', '_minecraft._tcp.play', 'SRV', [
            'service' => '_minecraft',
            'proto' => '_tcp',
            'name' => 'play',
            'priority' => 0,
            'weight' => 5,
            'port' => 25566,
            'target' => 'play.example.com',
            'content' => 'SRV 0 5 25566 play.example.com',
        ]);

        $body = json_decode((string) $this->history[1]['request']->getBody(), true);
        $this->assertSame('_minecraft._tcp.play', $body['subDomain']);
        $this->assertSame('0 5 25566 play.example.com.', $body['target']);
    }

    public function testUpdatesTheTargetOfAnExistingRecord(): void
    {
        $provider = $this->provider([
            $this->time(),
            $this->jsonResponse(['id' => 7, 'fieldType' => 'SRV', 'subDomain' => '_minecraft._tcp.play', 'target' => '0 5 25566 play.example.com.', 'ttl' => 300]),
            new Response(200, [], 'null'),
            new Response(200, [], 'null'),
        ]);

        $this->assertTrue($provider->updateRecord('example.com', '7', ['port' => 25570, 'target' => 'play.example.com', 'weight' => 5], 300));

        $update = $this->history[2]['request'];
        $this->assertSame('PUT', $update->getMethod());
        $this->assertSame('https://eu.api.ovh.com/1.0/domain/zone/example.com/record/7', (string) $update->getUri());
        $this->assertSame(['target' => '0 5 25570 play.example.com.', 'ttl' => 300], json_decode((string) $update->getBody(), true));
    }

    public function testGetRecordContentCanBeFedBackIntoUpdate(): void
    {
        $record = $this->provider([
            $this->time(),
            $this->jsonResponse(['id' => 7, 'fieldType' => 'SRV', 'subDomain' => '_minecraft._tcp.play', 'target' => '0 5 25566 play.example.com.', 'ttl' => 300]),
        ])->getRecord('example.com', '7');

        $provider = $this->provider([
            $this->time(),
            $this->jsonResponse(['id' => 7, 'fieldType' => 'SRV', 'target' => '0 5 25570 play.example.com.']),
            new Response(200, [], 'null'),
            new Response(200, [], 'null'),
        ]);
        $provider->updateRecord('example.com', '7', $record['content']);

        $this->assertSame(['target' => '0 5 25566 play.example.com.'], json_decode((string) $this->history[2]['request']->getBody(), true));
    }

    public function testDeletingARecordThatIsAlreadyGoneSucceeds(): void
    {
        $this->provider([$this->time(), $this->jsonResponse(['message' => 'not found'], 404)])->deleteRecord('example.com', '7');

        $this->assertSame('DELETE', $this->history[1]['request']->getMethod());
        $this->assertCount(2, $this->history);
    }

    public function testListsRecordsMatchingNameAndType(): void
    {
        $records = $this->provider([
            $this->time(),
            $this->jsonResponse([1, 2]),
            $this->jsonResponse(['id' => 1, 'fieldType' => 'A', 'subDomain' => 'play', 'target' => '203.0.113.10']),
            $this->jsonResponse(['id' => 2, 'fieldType' => 'A', 'subDomain' => 'play', 'target' => '203.0.113.11']),
        ])->listRecords('example.com', 'play.example.com', 'a');

        $this->assertCount(2, $records);
        $this->assertSame(
            'https://eu.api.ovh.com/1.0/domain/zone/example.com/record?fieldType=A&subDomain=play',
            (string) $this->history[1]['request']->getUri()
        );
    }

    public function testValidateConfigurationRequiresAllCredentials(): void
    {
        $provider = new OvhProvider([]);

        $this->assertTrue($provider->validateConfiguration(self::CONFIG));

        $this->expectException(DnsProviderException::class);
        $provider->validateConfiguration(['application_key' => 'a', 'application_secret' => 'b']);
    }

    public function testValidateConfigurationRejectsUnknownEndpoints(): void
    {
        $this->expectException(DnsProviderException::class);

        (new OvhProvider([]))->validateConfiguration(self::CONFIG + ['endpoint' => 'https://evil.example.com']);
    }
}
