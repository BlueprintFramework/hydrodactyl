<?php

namespace Pterodactyl\Services\Dns\Providers;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use Pterodactyl\Contracts\Dns\DnsProviderInterface;
use Pterodactyl\Exceptions\Dns\DnsProviderException;

class PorkbunProvider implements DnsProviderInterface
{
    /**
     * Porkbun rejects TTLs below the account minimum, which is 600 by default.
     */
    private const MIN_TTL = 600;

    private const AUTH_ERROR_CODES = ['INVALID_API_KEYS_001', 'API_KEY_REQUIRED', 'INVALID_TOKEN', 'INVALID_USER'];

    private Client $client;
    private array $config;

    public function __construct(array $config, ?Client $client = null)
    {
        $this->config = $config;

        // Only initialize the client if we have both halves of the credential
        if (!empty($config['api_key']) && !empty($config['api_secret'])) {
            $this->client = $client ?? new Client([
                'base_uri' => 'https://api.porkbun.com/api/json/v3/',
                'headers' => ['Content-Type' => 'application/json'],
                'timeout' => 30,
            ]);
        }
    }

    /**
     * Test the connection to the Porkbun API.
     */
    public function testConnection(): bool
    {
        if (!isset($this->client)) {
            throw DnsProviderException::invalidConfiguration('porkbun', empty($this->config['api_key']) ? 'api_key' : 'api_secret');
        }

        try {
            $this->request('ping');

            return true;
        } catch (RequestException $e) {
            if ($this->isAuthenticationError($e)) {
                throw DnsProviderException::authenticationFailed('porkbun');
            }

            throw DnsProviderException::connectionFailed('porkbun', $this->parseErrorMessage($e));
        } catch (GuzzleException $e) {
            throw DnsProviderException::connectionFailed('porkbun', $this->parseErrorMessage($e));
        }
    }

    /**
     * Create a DNS record.
     */
    public function createRecord(string $domain, string $name, string $type, $content, int $ttl = 300): string
    {
        $payload = $this->buildPayload($type, $content);
        $payload['name'] = $this->normalizeRecordName($domain, $name);
        $payload['ttl'] = $this->clampTtl($ttl);

        try {
            $data = $this->request('dns/create/' . rawurlencode($domain), $payload);
        } catch (GuzzleException $e) {
            throw DnsProviderException::recordCreationFailed($domain, $name, $this->parseErrorMessage($e));
        }

        if (!isset($data['id'])) {
            throw DnsProviderException::recordCreationFailed($domain, $name, __('exceptions.dns.provider_rejected_creation'));
        }

        return (string) $data['id'];
    }

    /**
     * Update a DNS record.
     */
    public function updateRecord(string $domain, string $recordId, $content, ?int $ttl = null): bool
    {
        // Content is formatted per type, so the existing record decides how to send it.
        $existing = $this->fetchRecord($domain, $recordId);

        // Porkbun keeps any field we leave out, so the name is not resent.
        $payload = $this->buildPayload($existing['type'] ?? '', $content);
        $payload['ttl'] = $this->clampTtl($ttl ?? (int) ($existing['ttl'] ?? self::MIN_TTL));

        try {
            $this->request('dns/edit/' . rawurlencode($domain) . '/' . rawurlencode($recordId), $payload);
        } catch (GuzzleException $e) {
            throw DnsProviderException::recordUpdateFailed($domain, [$recordId], $this->parseErrorMessage($e));
        }

        return true;
    }

    /**
     * Delete a DNS record.
     */
    public function deleteRecord(string $domain, string $recordId): void
    {
        try {
            $this->request('dns/delete/' . rawurlencode($domain) . '/' . rawurlencode($recordId));
        } catch (GuzzleException $e) {
            // The record is already gone, which is what was asked for.
            if ($this->errorCode($e) === 'INVALID_RECORD_ID') {
                return;
            }

            throw DnsProviderException::recordDeletionFailed($domain, [$recordId], $this->parseErrorMessage($e));
        }
    }

    /**
     * Get a specific DNS record.
     */
    public function getRecord(string $domain, string $recordId): array
    {
        $record = $this->fetchRecord($domain, $recordId);

        // 'content' is shaped so it can be passed straight back into updateRecord.
        return array_merge($record, [
            'id' => (string) ($record['id'] ?? $recordId),
            'name' => $this->normalizeRecordName($domain, (string) ($record['name'] ?? '')),
            'content' => $this->extractContent($record),
        ]);
    }

    /**
     * List existing DNS records for a domain.
     */
    public function listRecords(string $domain, ?string $name = null, ?string $type = null): array
    {
        $filterName = $name !== null ? $this->normalizeRecordName($domain, $name) : null;
        $filterType = $type !== null ? strtoupper($type) : null;

        try {
            $data = $this->request('dns/retrieve/' . rawurlencode($domain));
        } catch (GuzzleException $e) {
            throw DnsProviderException::connectionFailed('porkbun', $this->parseErrorMessage($e));
        }

        return array_values(array_filter($data['records'] ?? [], function (array $record) use ($domain, $filterName, $filterType) {
            if ($filterType !== null && strtoupper($record['type'] ?? '') !== $filterType) {
                return false;
            }

            return $filterName === null || $this->normalizeRecordName($domain, (string) ($record['name'] ?? '')) === $filterName;
        }));
    }

    /**
     * Get the configuration schema for Porkbun.
     */
    public function getConfigurationSchema(): array
    {
        return [
            'api_key' => [
                'type' => 'string',
                'label' => __('admin.domains.schema.porkbun.api_key_label'),
                'required' => true,
                'description' => __('admin.domains.schema.porkbun.api_key'),
                'sensitive' => true,
            ],
            'api_secret' => [
                'type' => 'string',
                'label' => __('admin.domains.schema.porkbun.api_secret_label'),
                'required' => true,
                'description' => __('admin.domains.schema.porkbun.api_secret'),
                'sensitive' => true,
            ],
        ];
    }

    /**
     * Validate the provider configuration.
     */
    public function validateConfiguration(array $config): bool
    {
        if (empty($config['api_key'])) {
            throw DnsProviderException::invalidConfiguration('porkbun', 'api_key');
        }

        if (empty($config['api_secret'])) {
            throw DnsProviderException::invalidConfiguration('porkbun', 'api_secret');
        }

        return true;
    }

    /**
     * Get the supported record types for Porkbun.
     */
    public function getSupportedRecordTypes(): array
    {
        return ['A', 'AAAA', 'CNAME', 'SRV'];
    }

    /**
     * Send an authenticated request. Every Porkbun endpoint accepts a POST with
     * the credentials in the JSON body.
     *
     * @throws GuzzleException
     */
    private function request(string $path, array $payload = []): array
    {
        if (!isset($this->client)) {
            throw DnsProviderException::invalidConfiguration('porkbun', empty($this->config['api_key']) ? 'api_key' : 'api_secret');
        }

        $response = $this->client->post($path, [
            'json' => array_merge($payload, [
                'apikey' => $this->config['api_key'],
                'secretapikey' => $this->config['api_secret'],
            ]),
        ]);

        $data = json_decode((string) $response->getBody(), true);

        if (!is_array($data) || ($data['status'] ?? null) !== 'SUCCESS') {
            throw new DnsProviderException(is_array($data) && !empty($data['message']) ? $data['message'] : __('exceptions.dns.service_unavailable'));
        }

        return $data;
    }

    private function fetchRecord(string $domain, string $recordId): array
    {
        try {
            $data = $this->request('dns/retrieve/' . rawurlencode($domain) . '/' . rawurlencode($recordId));
        } catch (GuzzleException $e) {
            throw DnsProviderException::connectionFailed('porkbun', $this->parseErrorMessage($e));
        }

        $record = $data['records'][0] ?? null;
        if (!is_array($record)) {
            throw new DnsProviderException(__('exceptions.dns.record_not_found'));
        }

        return $record;
    }

    /**
     * Build the type, content and priority fields for a record.
     */
    private function buildPayload(string $type, $content): array
    {
        $type = strtoupper($type);

        return match ($type) {
            'A', 'AAAA' => ['type' => $type, 'content' => $this->scalarContent($content)],
            'CNAME' => ['type' => $type, 'content' => rtrim($this->scalarContent($content), '.')],
            'SRV' => ['type' => $type] + $this->buildSrvFields(is_array($content) ? $content : ['content' => (string) $content]),
            default => throw DnsProviderException::unsupportedRecordType('porkbun', $type),
        };
    }

    /**
     * Porkbun stores an SRV record's priority in "prio" and the rest as
     * "{weight} {port} {target}" in its content.
     */
    private function buildSrvFields(array $content): array
    {
        // Fall back to the "SRV {priority} {weight} {port} {target}" string
        $parts = isset($content['content']) && is_string($content['content']) ? (preg_split('/\s+/', trim($content['content'])) ?: []) : [];
        if (count($parts) >= 5 && strtoupper($parts[0]) === 'SRV') {
            $content += ['priority' => $parts[1], 'weight' => $parts[2], 'port' => $parts[3], 'target' => $parts[4]];
        }

        if (!isset($content['port'], $content['target'])) {
            throw new DnsProviderException(__('exceptions.dns.srv_incomplete', ['name' => $content['name'] ?? '']));
        }

        return [
            'content' => sprintf('%d %d %s', (int) ($content['weight'] ?? 0), (int) $content['port'], rtrim((string) $content['target'], '.')),
            'prio' => (int) ($content['priority'] ?? 0),
        ];
    }

    private function extractContent(array $record)
    {
        if (strtoupper($record['type'] ?? '') !== 'SRV') {
            return $record['content'] ?? '';
        }

        $parts = preg_split('/\s+/', trim((string) ($record['content'] ?? ''))) ?: [];

        return [
            'priority' => (int) ($record['prio'] ?? 0),
            'weight' => (int) ($parts[0] ?? 0),
            'port' => isset($parts[1]) ? (int) $parts[1] : null,
            'target' => $parts[2] ?? null,
        ];
    }

    private function scalarContent($content): string
    {
        if (is_array($content)) {
            return (string) ($content['content'] ?? $content['value'] ?? '');
        }

        return (string) $content;
    }

    /**
     * Porkbun takes names relative to the zone, with an empty string for the
     * apex, and returns them fully qualified.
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

    private function clampTtl(int $ttl): int
    {
        return max(self::MIN_TTL, $ttl);
    }

    private function isAuthenticationError(RequestException $e): bool
    {
        return in_array($e->getResponse()?->getStatusCode(), [401, 403], true)
            || in_array($this->errorCode($e), self::AUTH_ERROR_CODES, true);
    }

    private function errorCode(GuzzleException $e): ?string
    {
        if (!$e instanceof RequestException || !$e->hasResponse()) {
            return null;
        }

        $data = json_decode((string) $e->getResponse()->getBody(), true);

        return is_array($data) ? ($data['code'] ?? null) : null;
    }

    private function parseErrorMessage(GuzzleException $e): string
    {
        if (!$e instanceof RequestException || !$e->hasResponse()) {
            return __('exceptions.dns.service_unavailable');
        }

        $data = json_decode((string) $e->getResponse()->getBody(), true);

        return is_array($data) && !empty($data['message'])
            ? $data['message']
            : 'HTTP ' . $e->getResponse()->getStatusCode();
    }
}
