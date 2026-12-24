<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;
use JsonException;

class SpaController extends AppController
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authorization->skipAuthorization();
    }

    /**
     * Render the SPA entry point.
     */
    public function index(): ?Response
    {
        $this->viewBuilder()->disableAutoLayout();
        $this->set('appVersion', $this->appVersion());

        return null;
    }

    /**
     * Return the package version and source revision when available.
     *
     * @return string
     */
    private function appVersion(): string
    {
        $root = dirname(__DIR__, 2);
        $configuredVersion = getenv('APP_VERSION');
        $version = is_string($configuredVersion) && $configuredVersion !== ''
            ? $configuredVersion
            : '0.1.0';
        $packageJson = $root . '/package.json';
        if (
            (!is_string($configuredVersion) || $configuredVersion === '')
            && is_file($packageJson)
        ) {
            try {
                $package = json_decode(
                    (string)file_get_contents($packageJson),
                    true,
                    512,
                    JSON_THROW_ON_ERROR,
                );
                if (
                    is_array($package)
                    && isset($package['version'])
                    && is_string($package['version'])
                    && $package['version'] !== ''
                ) {
                    $version = $package['version'];
                }
            } catch (JsonException) {
                // Keep the configured version if package metadata is invalid.
            }
        }

        $gitDir = $root . '/.git';
        if (!is_dir($gitDir)) {
            return $version;
        }
        $head = trim((string)file_get_contents($gitDir . '/HEAD'));
        if (preg_match('/\Aref: (.+)\z/', $head, $matches) === 1) {
            $refFile = $gitDir . '/' . $matches[1];
            $head = is_file($refFile)
                ? trim((string)file_get_contents($refFile))
                : '';
        }
        if (preg_match('/\A[0-9a-f]{7,40}\z/', $head) !== 1) {
            return $version;
        }

        return $version . '+' . substr($head, 0, 7);
    }
}
