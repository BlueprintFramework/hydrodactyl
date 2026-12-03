<?php

namespace Pterodactyl\Services\Dns\Providers;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Pterodactyl\Contracts\Dns\DnsProviderInterface;
use Pterodactyl\Exceptions\Dns\DnsProviderException;

/**
 * OVHcloud DNS provider.
 *
 * Uses the OVHcloud API (https://api.ovh.com/console/) with an application key,
 * application secret and consumer key. The consumer key needs these rights:
 * GET /domain/zone, and GET, POST, PUT and DELETE on /domain/zone/*.
 */
class OvhProvider implements DnsProviderInterface
{
    public const ENDPOINTS = [
        'ovh-eu' => 'https://eu.api.ovh.com/1.0',
        'ovh-ca' => 'https://ca.api.ovh.com/1.0',
        'ovh-us' => 'https://api.us.ovhcloud.com/1.0',
    ];

    private const DEFAULT_ENDPOINT = 'ovh-eu';
    private const MIN_TTL = 60;

    private ?ClientInterface $client = null;
    private array $config;
    private ?int $timeDelta = null;

    public function __construct(array $config, ?ClientInterface $client = null)
    {
        $this->config = $config;

        if ($this->hasCredentials()) {
            $this->client = $client ?? new Client(['timeout' => 30]);
        }
    }

    /**
     * Test the connection to the OVHcloud API.
     */
    public function testConnection(): bool
    {
        $this->assertConfigured();

        try {
            $this->request('GET', '/domain/zone');

            return true;
        } catch (RequestException $e) {
            if (in_array($e->getResponse()?->getStatusCode(), [401, 403], true)) {
                throw DnsProviderException::authenticationFailed('ovh');
            }

            throw DnsProviderException::connectionFailed('ovh', $this->parseErrorMessage($e));
        } catch (GuzzleException $e) {
            throw DnsProviderException::connectionFailed('ovh', $this->parseErrorMessage($e));
        }
    }

    /**
     * Create a DNS record.
     */
    public function createRecord(string $domain, string $name, string $type, $content, int $ttl = 300): string
    {
        $this->assertConfigured();
        $type = strtoupper($type);

        try {
            $record = $this->request('POST', $this->zonePath($domain) . '/record', [
                'fieldType' => $type,
                'subDomain' => $this->normalizeRecordName($domain, $name),
                'target' => $this->buildTarget($type, $content),
                'ttl' => $this->clampTtl($ttl),
            ]);

            $this->refreshZone($domain);

            return (string) $record['id'];
        } catch (GuzzleException $e) {
            throw DnsProviderException::recordCreationFailed($domain, $name, $this->parseErrorMessage($e));
        }
    }

    /**
     * Update a DNS record.
     */
    public function updateRecord(string $domain, string $recordId, $content, ?int $ttl = null): bool
    {
        $this->assertConfigured();
        $id = $this->parseRecordId($recordId);

        try {
            $existing = $this->request('GET', $this->zonePath($domain) . "/record/{$id}");

            $payload = ['target' => $this->buildTarget(strtoupper($existing['fieldType'] ?? ''), $content)];
            if ($ttl !== null) {
                $payload['ttl'] = $this->clampTtl($ttl);
            }

            $this->request('PUT', $this->zonePath($domain) . "/record/{$id}", $payload);
            $this->refreshZone($domain);

            return true;
        } catch (GuzzleException $e) {
            throw DnsProviderException::recordUpdateFailed($domain, [$recordId], $this->parseErrorMessage($e));
        }
    }

    /**
     * Delete a DNS record. A record that no longer exists counts as deleted.
     */
    public function deleteRecord(string $domain, string $recordId): void
    {
        $this->assertConfigured();
        $id = $this->parseRecordId($recordId);

        try {
            $this->request('DELETE', $this->zonePath($domain) . "/record/{$id}");
        } catch (RequestException $e) {
            if ($e->getResponse()?->getStatusCode() !== 404) {
                throw DnsProviderException::recordDeletionFailed($domain, [$recordId], $this->parseErrorMessage($e));
            }

            return;
        } catch (GuzzleException $e) {
            throw DnsProviderException::recordDeletionFailed($domain, [$recordId], $this->parseErrorMessage($e));
        }

        try {
            $this->refreshZone($domain);
        } catch (GuzzleException $e) {
            throw DnsProviderException::recordDeletionFailed($domain, [$recordId], $this->parseErrorMessage($e));
        }
    }

    /**
     * Get a specific DNS record.
     */
    public function getRecord(string $domain, string $recordId): array
    {
        $this->assertConfigured();
        $id = $this->parseRecordId($recordId);

        try {
            $record = $this->request('GET', $this->zonePath($domain) . "/record/{$id}");
        } catch (RequestException $e) {
            if ($e->getResponse()?->getStatusCode() === 404) {
                throw new DnsProviderException(__('exceptions.dns.record_not_found', ['record' => $recordId]));
            }

            throw DnsProviderException::connectionFailed('ovh', $this->parseErrorMessage($e));
        } catch (GuzzleException $e) {
            throw DnsProviderException::connectionFailed('ovh', $this->parseErrorMessage($e));
        }

        // 'content' is shaped so it can be passed straight back into updateRecord.
        return $record + [
            'content' => $record['target'] ?? '',
        ];
    }

    /**
     * List existing DNS records for a domain.
     */
    public function listRecords(string $domain, ?string $name = null, ?string $type = null): array
    {
        $this->assertConfigured();

        $query = [];
        if ($type !== null) {
            $query['fieldType'] = strtoupper($type);
        }
        if ($name !== null) {
            $query['subDomain'] = $this->normalizeRecordName($domain, $name);
        }

        try {
            $ids = $this->request('GET', $this->zonePath($domain) . '/record', null, $query);

            return array_map(
                fn ($id) => $this->request('GET', $this->zonePath($domain) . "/record/{$id}"),
                is_array($ids) ? $ids : []
            );
        } catch (GuzzleException $e) {
            throw DnsProviderException::connectionFailed('ovh', $this->parseErrorMessage($e));
        }
    }

    /**
     * Get the configuration schema for OVHcloud.
     */
    public function getConfigurationSchema(): array
    {
        return [
            'endpoint' => [
                'type' => 'string',
                'label' => __('admin.domains.schema.ovh.endpoint_label'),
                'required' => false,
                'description' => __('admin.domains.schema.ovh.endpoint'),
                'default' => self::DEFAULT_ENDPOINT,
                'options' => [
                    'ovh-eu' => __('admin.domains.schema.ovh.endpoint_eu'),
                    'ovh-ca' => __('admin.domains.schema.ovh.endpoint_ca'),
                    'ovh-us' => __('admin.domains.schema.ovh.endpoint_us'),
                ],
            ],
            'application_key' => [
                'type' => 'string',
                'label' => __('admin.domains.schema.ovh.application_key_label'),
                'required' => true,
                'description' => __('admin.domains.schema.ovh.application_key'),
            ],
            'application_secret' => [
                'type' => 'string',
                'label' => __('admin.domains.schema.ovh.application_secret_label'),
                'required' => true,
                'description' => __('admin.domains.schema.ovh.application_secret'),
                'sensitive' => true,
            ],
            'consumer_key' => [
                'type' => 'string',
                'label' => __('admin.domains.schema.ovh.consumer_key_label'),
                'required' => true,
                'description' => __('admin.domains.schema.ovh.consumer_key'),
                'sensitive' => true,
            ],
        ];
    }

    /**
     * Validate the provider configuration.
     */
    public function validateConfiguration(array $config): bool
    {
        foreach (['application_key', 'application_secret', 'consumer_key'] as $field) {
            if (empty($config[$field])) {
                throw DnsProviderException::invalidConfiguration('ovh', $field);
            }
        }

        if (!empty($config['endpoint']) && !isset(self::ENDPOINTS[$config['endpoint']])) {
            throw DnsProviderException::invalidConfiguration('ovh', 'endpoint');
        }

        return true;
    }

    /**
     * Get the supported record types for OVHcloud.
     */
    public function getSupportedRecordTypes(): array
    {
        return ['A', 'AAAA', 'CNAME', 'SRV'];
    }

    /**
     * Send a signed request to the OVHcloud API and decode the JSON response.
     *
     * @throws GuzzleException
     */
    private function request(string $method, string $path, ?array $body = null, array $query = []): mixed
    {
        $url = $this->baseUrl() . $path;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        $payload = $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES);
        $timestamp = (string) (time() + $this->timeDelta());

        $signature = '$1$' . sha1(implode('+', [
            $this->config['application_secret'],
            $this->config['consumer_key'],
            $method,
            $url,
            $payload,
            $timestamp,
        ]));

        $options = [
            'headers' => [
                'X-Ovh-Application' => $this->config['application_key'],
                'X-Ovh-Consumer' => $this->config['consumer_key'],
                'X-Ovh-Timestamp' => $timestamp,
                'X-Ovh-Signature' => $signature,
                'Accept' => 'application/json',
            ],
        ];

        if ($body !== null) {
            $options['headers']['Content-Type'] = 'application/json';
            $options['body'] = $payload;
        }

        $response = $this->client->request($method, $url, $options);

        return json_decode((string) $response->getBody(), true);
    }

    /**
     * The difference between OVHcloud's clock and ours, since signatures carry a timestamp.
     *
     * @throws GuzzleException
     */
    private function timeDelta(): int
    {
        if ($this->timeDelta === null) {
            $response = $this->client->request('GET', $this->baseUrl() . '/auth/time');
            $this->timeDelta = (int) trim((string) $response->getBody()) - time();
        }

        return $this->timeDelta;
    }

    /**
     * Apply pending record changes to the live zone.
     *
     * @throws GuzzleException
     */
    private function refreshZone(string $domain): void
    {
        $this->request('POST', $this->zonePath($domain) . '/refresh');
    }

    private function zonePath(string $domain): string
    {
        return '/domain/zone/' . rawurlencode(strtolower(rtrim($domain, '.')));
    }

    private function baseUrl(): string
    {
        $endpoint = $this->config['endpoint'] ?? '';

        if (empty($endpoint)) {
            return self::ENDPOINTS[self::DEFAULT_ENDPOINT];
        }

        if (!isset(self::ENDPOINTS[$endpoint])) {
            throw DnsProviderException::invalidConfiguration('ovh', 'endpoint');
        }

        return self::ENDPOINTS[$endpoint];
    }

    /**
     * Build the OVHcloud "target" value for a record.
     */
    private function buildTarget(string $type, $content): string
    {
        switch ($type) {
            case 'A':
            case 'AAAA':
                return $this->scalarContent($content);
            case 'CNAME':
                // Without a trailing dot OVHcloud resolves the target relative to the zone.
                return rtrim($this->scalarContent($content), '.') . '.';
            case 'SRV':
                return $this->buildSrvTarget($content);
            default:
                throw DnsProviderException::unsupportedRecordType('ovh', $type);
        }
    }

    /**
     * OVHcloud SRV targets are "{priority} {weight} {port} {target}.".
     */
    private function buildSrvTarget($content): string
    {
        if (is_array($content) && isset($content['port'], $content['target'])) {
            $priority = (int) ($content['priority'] ?? 0);
            $weight = (int) ($content['weight'] ?? 0);
            $port = (int) $content['port'];
            $target = (string) $content['target'];
        } else {
            // "SRV {priority} {weight} {port} {target}" or an OVHcloud target as getRecord returns it
            $parts = preg_split('/\s+/', trim($this->scalarContent($content))) ?: [];
            if (strtoupper($parts[0] ?? '') === 'SRV') {
                array_shift($parts);
            }

            if (count($parts) < 4) {
                throw new DnsProviderException(__('exceptions.dns.srv_incomplete', ['name' => $this->scalarContent($content)]));
            }

            [$priority, $weight, $port, $target] = $parts;
        }

        return sprintf('%d %d %d %s.', $priority, $weight, $port, rtrim($target, '.'));
    }

    private function scalarContent($content): string
    {
        if (is_array($content)) {
            return (string) ($content['content'] ?? $content['value'] ?? '');
        }

        return (string) $content;
    }

    /**
     * OVHcloud expects names relative to the zone, with an empty string for the apex.
     */
    private function normalizeRecordName(string $domain, string $name): string
    {
        $domain = strtolower(rtrim($domain, '.'));
        $name = strtolower(rtrim($name, '.'));

        if ($name === '' || $name === '@' || $name === $domain) {
            return '';
        }

        if (str_ends_with($name, '.' . $domain)) {
            return substr($name, 0, -strlen('.' . $domain));
        }

        return $name;
    }

    private function parseRecordId(string $recordId): int
    {
        if (!ctype_digit($recordId)) {
            throw new DnsProviderException(__('exceptions.dns.record_not_found', ['record' => $recordId]));
        }

        return (int) $recordId;
    }

    private function clampTtl(int $ttl): int
    {
        return max(self::MIN_TTL, $ttl);
    }

    private function hasCredentials(): bool
    {
        return !empty($this->config['application_key'])
            && !empty($this->config['application_secret'])
            && !empty($this->config['consumer_key']);
    }

    private function assertConfigured(): void
    {
        if ($this->client !== null) {
            return;
        }

        foreach (['application_key', 'application_secret', 'consumer_key'] as $field) {
            if (empty($this->config[$field])) {
                throw DnsProviderException::invalidConfiguration('ovh', $field);
            }
        }
    }

    private function parseErrorMessage(GuzzleException $e): string
    {
        if (!$e instanceof RequestException || !$e->hasResponse()) {
            return __('exceptions.dns.service_unavailable');
        }

        $data = json_decode((string) $e->getResponse()->getBody(), true);

        return is_array($data) && !empty($data['message'])
            ? (string) $data['message']
            : __('exceptions.dns.service_unavailable');
    }
}
