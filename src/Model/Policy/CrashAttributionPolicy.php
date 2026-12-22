<?php
declare(strict_types=1);

namespace App\Model\Policy;

use App\Model\Entity\Account;
use App\Model\Entity\CrashShareSetting;

/**
 * Selects display attribution for a crash bookmark copy.
 *
 * The policy combines account and per-crash preferences. It preserves the
 * stored attribution string and does not change account ownership.
 */
final class CrashAttributionPolicy
{
    /**
     * Select attribution for a new or updated crash copy.
     *
     * @param \App\Model\Entity\Account $account Source owner.
     * @param \App\Model\Entity\CrashShareSetting|null $setting Per-crash setting.
     * @param string $commander Uploaded commander name.
     * @return string
     */
    public function attribution(
        Account $account,
        ?CrashShareSetting $setting,
        string $commander,
    ): string {
        $enabled = $setting?->attribution_override
            ?? (bool)$account->attribution_enabled;

        return $enabled ? $commander : 'anonymous';
    }
}
