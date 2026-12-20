<?php
declare(strict_types=1);

namespace App\Security;

use Cake\Utility\Security;

class PluginKeyDigest
{
    /**
     * Create the keyed digest used to authenticate a plugin key.
     *
     * @param string $pluginKey Plaintext plugin key.
     * @return string
     */
    public static function hash(string $pluginKey): string
    {
        return hash_hmac('sha256', $pluginKey, Security::getSalt());
    }
}
