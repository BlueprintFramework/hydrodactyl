<?php

namespace Pterodactyl\Services\Dns\Providers;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\ConnectionException;
use Pterodactyl\Contracts\Dns\DnsProviderInterface;
use Pterodactyl\Exceptions\Dns\DnsProviderException;

/**
 * DNS provider for Infomaniak (https://api.infomaniak.com), using the v2 zone API.
 *
 * Records are addressed by their numeric Infomaniak id. Record names ("source") are
 * sent relative to the zone, and SRV data is sent as "priority weight port target".
 */
class InfomaniakProvider implements DnsProviderInterface
{
    private const BASE_URL = 'https://api.infomaniak.com';

    public function __construct(private array $config)
    {
    }

    /**
     * Test the connection to the Infomaniak API.
     */
    public function testConnection(): bool
    {
        $this->validateConfiguration($this->config);

        if (!empty($this->config['zone'])) {
            $zone = $this->zoneName($this->config['zone']);
            $response = $this->send('get', "/2/domains/{$zone}/zones");
        } else {
            $response = $this->send('get', '/1/product', ['service_name' => 'domain']);
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw DnsProviderException::authenticationFailed('infomaniak');
        }

        if (!$this->succeeded($response)) {
            throw DnsProviderException::connectionFailed('infomaniak', $this->errorMessage($response));
        }

        return true;
    }

    /**
     * Create a DNS record.
     */
    public function createRecord(string $domain, string $name, string $type, $content, int $ttl = 300): string
    {
        $zone = $this->resolveZone($domain);

        $response = $this->send('post', "/2/zones/{$zone}/records", [
            'source' => $this->relativeName($domain, $zone, $name),
            'type' => strtoupper($type),
            'target' => $this->target($content),
            'ttl' => $ttl,
        ]);

        if (!$this->succeeded($response) || $response->json('data.id') === null) {
            throw DnsProviderException::recordCreationFailed($domain, $name, $this->errorMessage($response));
        }

        return (string) $response->json('data.id');
    }

    /**
     * Update a DNS record. Infomaniak replaces the whole record, so the current
     * source and type are read back first.
     */
    public function updateRecord(string $domain, string $recordId, $content, ?int $ttl = null): bool
    {
        $zone = $this->resolveZone($domain);
        $current = $this->getRecord($domain, $recordId);

        $response = $this->send('put', "/2/zones/{$zone}/records/{$recordId}", [
            'source' => $current['source'] ?? '',
            'type' => $current['type'] ?? '',
            'target' => $this->target($content),
            'ttl' => $ttl ?? ($current['ttl'] ?? 300),
        ]);

        if (!$this->succeeded($response)) {
            throw DnsProviderException::recordUpdateFailed($domain, [$recordId], $this->errorMessage($response));
        }

        return true;
    }

    /**
     * Delete a DNS record.
     */
    public function deleteRecord(string $domain, string $recordId): void
    {
        $zone = $this->resolveZone($domain);

        $response = $this->send('delete', "/2/zones/{$zone}/records/{$recordId}");

        // A record that is already gone is the state we wanted.
        if ($response->status() === 404) {
            return;
        }

        if (!$this->succeeded($response)) {
            throw DnsProviderException::recordDeletionFailed($domain, [$recordId], $this->errorMessage($response));
        }
    }

    /**
     * Get a specific DNS record.
     */
    public function getRecord(string $domain, string $recordId): array
    {
        $zone = $this->resolveZone($domain);

        $response = $this->send('get', "/2/zones/{$zone}/records/{$recordId}");
        $data = $response->json('data');

        if (!$this->succeeded($response) || !is_array($data)) {
            throw new DnsProviderException(__('exceptions.dns.record_not_found'));
        }

        return $data;
    }

    /**
     * List existing DNS records for a domain.
     */
    public function listRecords(string $domain, ?string $name = null, ?string $type = null): array
    {
        $zone = $this->resolveZone($domain);

        $response = $this->send('get', "/2/zones/{$zone}/records");
        $records = $response->json('data');

        if (!$this->succeeded($response) || !is_array($records)) {
            throw DnsProviderException::connectionFailed('infomaniak', __('exceptions.dns.retrieve_failed'));
        }

        $source = $name !== null ? $this->relativeName($domain, $zone, $name) : null;
        $type = $type !== null ? strtoupper($type) : null;

        return array_values(array_filter($records, function ($record) use ($source, $type) {
            if ($source !== null && strcasecmp(rtrim((string) ($record['source'] ?? ''), '.'), $source) !== 0) {
                return false;
            }

            return $type === null || strtoupper((string) ($record['type'] ?? '')) === $type;
        }));
    }

    /**
     * Get the configuration schema for Infomaniak.
     */
    public function getConfigurationSchema(): array
    {
        return [
            'api_token' => [
                'type' => 'string',
                'required' => true,
                'label' => __('admin.domains.schema.infomaniak.api_token_label'),
                'description' => __('admin.domains.schema.infomaniak.api_token'),
                'sensitive' => true,
            ],
            'zone' => [
                'type' => 'string',
                'required' => false,
                'label' => __('admin.domains.schema.infomaniak.zone_label'),
                'description' => __('admin.domains.schema.infomaniak.zone'),
                'sensitive' => false,
            ],
        ];
    }

    /**
     * Validate the provider configuration.
     */
    public function validateConfiguration(array $config): bool
    {
        if (empty($config['api_token'])) {
            throw DnsProviderException::invalidConfiguration('infomaniak', 'api_token');
        }

        return true;
    }

    /**
     * Get the supported record types for Infomaniak.
     */
    public function getSupportedRecordTypes(): array
    {
        return ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'NS', 'CAA'];
    }

    /**
     * Send a request to the Infomaniak API. Connection failures become provider
     * exceptions; HTTP errors are returned for the caller to report.
     */
    private function send(string $method, string $path, array $data = []): Response
    {
        try {
            return $this->client()->{$method}($path, $data);
        } catch (ConnectionException) {
            throw DnsProviderException::connectionFailed('infomaniak', __('exceptions.dns.service_unavailable'));
        }
    }

    private function client(): PendingRequest
    {
        if (empty($this->config['api_token'])) {
            throw DnsProviderException::invalidConfiguration('infomaniak', 'api_token');
        }

        return Http::baseUrl(self::BASE_URL)
            ->withToken($this->config['api_token'])
            ->acceptJson()
            ->asJson()
            ->timeout(30);
    }

    private function succeeded(Response $response): bool
    {
        return $response->successful() && $response->json('result') === 'success';
    }

    /**
     * Pull a readable reason out of an Infomaniak error envelope.
     */
    private function errorMessage(Response $response): string
    {
        $error = $response->json('error');

        if (is_array($error)) {
            $messages = [];
            foreach (array_merge([$error], $error['errors'] ?? []) as $item) {
                if (is_array($item) && !empty($item['description'])) {
                    $messages[] = $item['description'];
                }
            }

            if (!empty($messages)) {
                return implode(' ', array_unique($messages));
            }
        }

        return __('exceptions.dns.service_unavailable');
    }

    /**
     * The zone holding the domain's records: the configured zone, else the domain itself.
     */
    private function resolveZone(string $domain): string
    {
        return $this->zoneName(!empty($this->config['zone']) ? $this->config['zone'] : $domain);
    }

    private function zoneName(string $zone): string
    {
        return strtolower(rtrim(trim($zone), '.'));
    }

    /**
     * Turn a record name (relative to the panel domain, or fully qualified) into a
     * name relative to the Infomaniak zone.
     */
    private function relativeName(string $domain, string $zone, string $name): string
    {
        $domain = $this->zoneName($domain);
        $name = rtrim(trim($name), '.');

        if ($name === '' || $name === '@') {
            $fqdn = $domain;
        } elseif (strcasecmp($name, $domain) === 0 || str_ends_with(strtolower($name), '.' . $domain)) {
            $fqdn = $name;
        } else {
            $fqdn = $name . '.' . $domain;
        }

        if (strcasecmp($fqdn, $zone) === 0) {
            return '@';
        }

        if (str_ends_with(strtolower($fqdn), '.' . $zone)) {
            return substr($fqdn, 0, -strlen('.' . $zone));
        }

        return $fqdn;
    }

    /**
     * Build the record target. Structured content (SRV) carries a zone-file style
     * "SRV priority weight port target" string; the leading type is dropped.
     */
    private function target($content): string
    {
        if (!is_array($content)) {
            return (string) $content;
        }

        if (isset($content['priority'], $content['weight'], $content['port'], $content['target'])) {
            return sprintf('%d %d %d %s', $content['priority'], $content['weight'], $content['port'], $content['target']);
        }

        $value = (string) ($content['content'] ?? $content['value'] ?? '');

        return preg_replace('/^[A-Za-z]+\s+/', '', $value) ?? $value;
    }
}
