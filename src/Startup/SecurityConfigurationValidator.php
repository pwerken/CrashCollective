<?php
declare(strict_types=1);

namespace App\Startup;

use RuntimeException;

final class SecurityConfigurationValidator
{
    /**
     * Reject invalid production security configuration.
     *
     * @param bool $debug Debug mode.
     * @param string $salt Configured security salt.
     * @param string $fullBaseUrl Canonical application URL.
     * @param bool $trustedProxy Whether forwarded request values are trusted.
     * @return void
     */
    public function validate(
        bool $debug,
        string $salt,
        string $fullBaseUrl = '',
        bool $trustedProxy = false,
    ): void {
        if ($debug) {
            return;
        }

        if ($salt === '' || $salt === '__SALT__') {
            throw new RuntimeException(
                'Production requires a stable SECURITY_SALT value.',
            );
        }
        if (
            $fullBaseUrl === ''
            && !$trustedProxy
        ) {
            throw new RuntimeException(
                'Production requires APP_FULL_BASE_URL or APP_TRUSTED_PROXY=true.',
            );
        }
    }
}
