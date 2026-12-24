<?php
declare(strict_types=1);

namespace App\Model\Integration;

use App\Model\Entity\System;
use Cake\Core\Configure;
use Cake\Http\Client;
use RuntimeException;

final class HttpSpanshProvider implements SpanshProvider
{
    private Client $client;

    /**
     * @param string $dumpUrl URL template with `{system_address}`.
     * @param string $searchUrl URL template with `{system_name}`.
     */
    public function __construct(
        private string $dumpUrl,
        private string $searchUrl,
        ?Client $client = null,
        private SpanshSystemExtractor $extractor = new SpanshSystemExtractor(),
    ) {
        $this->client = $client ?? new Client([
            'timeout' => 20,
        ]);
    }

    /**
     * Build the configured provider, or a disabled provider.
     *
     * @return \App\Model\Integration\SpanshProvider
     */
    public static function fromConfig(): SpanshProvider
    {
        $dumpUrl = trim((string)Configure::read(
            'CrashCollective.spansh.dumpUrl',
            '',
        ));
        $searchUrl = trim((string)Configure::read(
            'CrashCollective.spansh.systemSearchUrl',
            '',
        ));
        if (
            $dumpUrl === ''
            || $searchUrl === ''
            || !str_contains($dumpUrl, '{system_address}')
            || !str_contains($searchUrl, '{system_name}')
        ) {
            return new DisabledSpanshProvider();
        }

        return new self($dumpUrl, $searchUrl);
    }

    /**
     * @return bool
     */
    public function isEnabled(): bool
    {
        return true;
    }

    /**
     * @param int $systemAddress Spansh system address.
     * @return \App\Model\Entity\System|null
     */
    public function systemByAddress(int $systemAddress): ?System
    {
        return $this->extractor->extractSystem($this->get(str_replace(
            '{system_address}',
            rawurlencode((string)$systemAddress),
            $this->dumpUrl,
        )), $systemAddress, '');
    }

    /**
     * @param string $systemName Exact system name.
     * @return \App\Model\Entity\System|null
     */
    public function systemByName(string $systemName): ?System
    {
        $search = $this->get(str_replace(
            '{system_name}',
            rawurlencode($systemName),
            $this->searchUrl,
        ));
        $matches = $search['min_max'] ?? null;
        if (!is_array($matches)) {
            return null;
        }
        foreach ($matches as $match) {
            if (
                !is_array($match)
                || ($match['name'] ?? null) !== $systemName
                || !is_int($match['id64'] ?? null)
            ) {
                continue;
            }

            return $this->systemByAddress($match['id64']);
        }

        return null;
    }

    /**
     * @param string $url Configured request URL.
     * @return array<string, mixed>
     */
    private function get(string $url): array
    {
        $response = $this->client->get($url);
        if (!$response->isOk()) {
            throw new RuntimeException(
                sprintf('The Spansh request returned HTTP %d.', $response->getStatusCode()),
            );
        }
        $data = $response->getJson();
        if (!is_array($data)) {
            throw new RuntimeException('The Spansh response was not a JSON object.');
        }

        return $data;
    }
}
