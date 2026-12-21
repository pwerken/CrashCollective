<?php
declare(strict_types=1);

namespace App\Startup;

use RuntimeException;

final class SecurityConfigurationValidator
{
    /**
     * Reject production startup with a missing or placeholder security salt.
     *
     * @param bool $debug Debug mode.
     * @param string $salt Configured security salt.
     * @return void
     */
    public function validate(bool $debug, string $salt): void
    {
        if ($debug) {
            return;
        }

        if ($salt === '' || $salt === '__SALT__') {
            throw new RuntimeException(
                'Production requires a stable SECURITY_SALT value.',
            );
        }
    }
}
