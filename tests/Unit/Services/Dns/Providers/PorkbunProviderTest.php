<?php

namespace Pterodactyl\Tests\Unit\Services\Dns\Providers;

use GuzzleHttp\Client;
use GuzzleHttp\Middleware;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Pterodactyl\Tests\TestCase;
use GuzzleHttp\Handler\MockHandler;
use Pterodactyl\Exceptions\Dns\DnsProviderException;
use Pterodactyl\Services\Dns\Providers\PorkbunProvider;

class PorkbunProviderTest extends TestCase
{
    private array $history = [];

    private function provider(array $responses, array $config = ['api_key' => 'pk1_test', 'api_secret' => 'sk1_test']): PorkbunProvider
    {
        $this->history = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new PorkbunProvider($config, new Client([
            'base_uri' => 'https://api.porkbun.com/api/json/v3/',
            'handler' => $stack,
        ]));
    }

    private function apiResponse(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }

    private function sent(int $index): array
    {
        return json_decode((string) $this->history[$index]['request']->getBody(), true);
    }

    private function path(int $index): string
    {
        return $this->history[$index]['request']->getUri()->getPath();
    }

    public function testConnectionSendsCredentialsToPing()
    {
        $provider = $this->provider([$this->apiResponse(['status' => 'SUCCESS', 'yourIp' => '127.0.0.1'])]);

        $this->assertTrue($provider->testConnection());
        $this->assertSame('/api/json/v3/ping', $this->path(0));
        $this->assertSame('POST', $this->history[0]['request']->getMethod());
        $this->assertSame(['apikey' => 'pk1_test', 'secretapikey' => 'sk1_test'], $this->sent(0));
    }

    public function testConnectionReportsInvalidCredentials()
    {
        $provider = $this->provider([$this->apiResponse(['status' => 'ERROR', 'code' => 'INVALID_API_KEYS_001', 'message' => 'Invalid API key.'], 400)]);

        $this->expectException(DnsProviderException::class);
        $this->expectExceptionMessage(__('exceptions.dns.authentication_failed', ['provider' => 'porkbun']));

        $provider->testConnection();
    }

    public function testConnectionRequiresBothCredentials()
    {
        $provider = $this->provider([], ['api_key' => 'pk1_test']);

        $this->expectException(DnsProviderException::class);
        $this->expectExceptionMessage(__('exceptions.dns.invalid_configuration', ['provider' => 'porkbun', 'field' => 'api_secret']));

        $provider->testConnection();
    }

    public function testCreateARecordUsesRelativeNameAndMinimumTtl()
    {
        $provider = $this->provider([$this->apiResponse(['status' => 'SUCCESS', 'id' => 106926659])]);

        $id = $provider->createRecord('example.com', 'play.example.com', 'A', '1.2.3.4', 300);

        $this->assertSame('106926659', $id);
        $this->assertSame('/api/json/v3/dns/create/example.com', $this->path(0));
        $this->assertSame([
            'type' => 'A',
            'content' => '1.2.3.4',
            'name' => 'play',
            'ttl' => 600,
            'apikey' => 'pk1_test',
            'secretapikey' => 'sk1_test',
        ], $this->sent(0));
    }

    public function testCreateSrvRecordSplitsPriorityFromContent()
    {
        $provider = $this->provider([$this->apiResponse(['status' => 'SUCCESS', 'id' => 42])]);

        $provider->createRecord('example.com', '_minecraft._tcp.play', 'SRV', [
            'service' => '_minecraft',
            'proto' => '_tcp',
            'name' => 'play',
            'priority' => 0,
            'weight' => 5,
            'port' => 25566,
            'target' => 'play.example.com',
            'content' => 'SRV 0 5 25566 play.example.com',
        ], 300);

        $sent = $this->sent(0);
        $this->assertSame('SRV', $sent['type']);
        $this->assertSame('_minecraft._tcp.play', $sent['name']);
        $this->assertSame('5 25566 play.example.com', $sent['content']);
        $this->assertSame(0, $sent['prio']);
    }

    public function testCreateRejectsUnsupportedType()
    {
        $provider = $this->provider([]);

        $this->expectException(DnsProviderException::class);

        $provider->createRecord('example.com', 'mail', 'MX', 'mail.example.com');
    }

    public function testGetRecordReturnsContentThatUpdateAccepts()
    {
        $provider = $this->provider([$this->apiResponse(['status' => 'SUCCESS', 'records' => [[
            'id' => '42',
            'name' => '_minecraft._tcp.play.example.com',
            'type' => 'SRV',
            'content' => '5 25566 play.example.com',
            'ttl' => '600',
            'prio' => '0',
        ]]])]);

        $record = $provider->getRecord('example.com', '42');

        $this->assertSame('42', $record['id']);
        $this->assertSame('_minecraft._tcp.play', $record['name']);
        $this->assertSame(['priority' => 0, 'weight' => 5, 'port' => 25566, 'target' => 'play.example.com'], $record['content']);
        $this->assertSame('/api/json/v3/dns/retrieve/example.com/42', $this->path(0));
    }

    public function testUpdateRecordKeepsTypeAndTtlOfExistingRecord()
    {
        $provider = $this->provider([
            $this->apiResponse(['status' => 'SUCCESS', 'records' => [[
                'id' => '42', 'name' => 'play.example.com', 'type' => 'A', 'content' => '1.2.3.4', 'ttl' => '900', 'prio' => null,
            ]]]),
            $this->apiResponse(['status' => 'SUCCESS']),
        ]);

        $this->assertTrue($provider->updateRecord('example.com', '42', '5.6.7.8'));
        $this->assertSame('/api/json/v3/dns/edit/example.com/42', $this->path(1));

        $sent = $this->sent(1);
        $this->assertSame('A', $sent['type']);
        $this->assertSame('5.6.7.8', $sent['content']);
        $this->assertSame(900, $sent['ttl']);
        $this->assertArrayNotHasKey('name', $sent);
    }

    public function testDeleteRecordIgnoresRecordThatIsAlreadyGone()
    {
        $provider = $this->provider([$this->apiResponse(['status' => 'ERROR', 'code' => 'INVALID_RECORD_ID', 'message' => 'Invalid record ID.'], 400)]);

        $provider->deleteRecord('example.com', '42');

        $this->assertSame('/api/json/v3/dns/delete/example.com/42', $this->path(0));
    }

    public function testDeleteRecordSurfacesOtherErrors()
    {
        $provider = $this->provider([$this->apiResponse(['status' => 'ERROR', 'code' => 'API_ACCESS_DISABLED', 'message' => 'API access is not enabled for this domain.'], 400)]);

        $this->expectException(DnsProviderException::class);
        $this->expectExceptionMessage('API access is not enabled for this domain.');

        $provider->deleteRecord('example.com', '42');
    }

    public function testListRecordsFiltersByNameAndType()
    {
        $provider = $this->provider([$this->apiResponse(['status' => 'SUCCESS', 'records' => [
            ['id' => '1', 'name' => 'example.com', 'type' => 'A', 'content' => '1.1.1.1'],
            ['id' => '2', 'name' => 'play.example.com', 'type' => 'A', 'content' => '2.2.2.2'],
            ['id' => '3', 'name' => 'play.example.com', 'type' => 'AAAA', 'content' => '::1'],
        ]])]);

        $records = $provider->listRecords('example.com', 'play', 'a');

        $this->assertSame(['2'], array_column($records, 'id'));
    }
}
