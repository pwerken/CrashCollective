<?php
declare(strict_types=1);

namespace App\Security;

use Cake\Utility\Security;
use RuntimeException;

/**
 * Protects stored plugin access keys and creates authentication digests.
 */
final class PluginKeyProtection
{
    /**
     * Encrypt a plugin key for database storage.
     *
     * @param string $pluginKey Plaintext plugin key.
     * @return string Base64-encoded ciphertext.
     */
    public static function encrypt(string $pluginKey): string
    {
        return base64_encode(Security::encrypt($pluginKey, self::key()));
    }

    /**
     * Decrypt a plugin key from database storage.
     *
     * @param string $ciphertext Base64-encoded ciphertext.
     * @return string Plaintext plugin key.
     */
    public static function decrypt(string $ciphertext): string
    {
        $encrypted = base64_decode($ciphertext, true);
        if ($encrypted === false) {
            throw new RuntimeException('The stored plugin key ciphertext is invalid.');
        }

        $pluginKey = Security::decrypt($encrypted, self::key());
        if ($pluginKey === null || $pluginKey === '') {
            throw new RuntimeException('The stored plugin key could not be decrypted.');
        }

        return $pluginKey;
    }

    /**
     * Create the keyed digest used to authenticate a plugin key.
     *
     * @param string $pluginKey Plaintext plugin key.
     * @return string
     */
    public static function digest(string $pluginKey): string
    {
        return hash_hmac('sha256', $pluginKey, Security::getSalt());
    }

    /**
     * Derive a 256-bit key from the application salt.
     *
     * @return string
     */
    private static function key(): string
    {
        return hash(
            'sha256',
            'CrashCollective.plugin-access-key:' . Security::getSalt(),
            true,
        );
    }
}
