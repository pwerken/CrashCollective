<?php
declare(strict_types=1);

namespace App\Model\Integration;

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
        $dumpUrl = trim((string)getenv('SPANSH_DUMP_URL'));
        $searchUrl = trim((string)getenv('SPANSH_SYSTEM_SEARCH_URL'));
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
     * @return array<string, mixed>
     */
    public function systemByAddress(int $systemAddress): array
    {
        return $this->get(str_replace(
            '{system_address}',
            rawurlencode((string)$systemAddress),
            $this->dumpUrl,
        ));
    }

    /**
     * @param string $systemName Exact system name.
     * @return array<string, mixed>
     */
    public function systemByName(string $systemName): array
    {
        return $this->get(str_replace(
            '{system_name}',
            rawurlencode($systemName),
            $this->searchUrl,
        ));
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
