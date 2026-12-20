<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Account;
use Cake\ORM\Table;
use LogicException;

class AccountsTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('accounts');
        $this->setDisplayField('commander_display_name');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                    'updated_at' => 'always',
                ],
            ],
        ]);
    }

    /**
     * Find the account that owns a plugin key digest.
     *
     * @param string $digest Plugin key digest.
     * @return \App\Model\Entity\Account|null
     */
    public function findByPluginKeyDigest(string $digest): ?Account
    {
        $account = $this->find()
            ->select(['id'])
            ->where(['plugin_key_digest' => $digest])
            ->first();

        return $this->accountOrNull($account);
    }

    /**
     * Store the configured development account.
     *
     * @param string $email Development account email.
     * @param string $commander Development commander name.
     * @param string $digest Plugin key digest.
     * @param string $keyIssuedAt Plugin key issue time.
     * @return \App\Model\Entity\Account
     */
    public function storeDevelopmentAccess(
        string $email,
        string $commander,
        string $digest,
        string $keyIssuedAt,
    ): Account {
        $account = $this->find()
            ->where(['email' => $email])
            ->first();
        $account = $this->accountOrNull($account);
        $values = [
            'email' => $email,
            'commander_display_name' => $commander,
            'plugin_key_digest' => $digest,
            'plugin_key_issued_at' => $keyIssuedAt,
        ];

        if ($account === null) {
            $values['attribution_enabled'] = false;
            $account = $this->newEntity($values);
        } elseif (
            $account->commander_display_name === $commander
            && hash_equals($account->plugin_key_digest ?? '', $digest)
        ) {
            return $account;
        } else {
            $account = $this->patchEntity($account, $values);
        }

        $saved = $this->saveOrFail($account);

        return $this->account($saved);
    }

    /**
     * @param mixed $account ORM result.
     * @return \App\Model\Entity\Account|null
     */
    private function accountOrNull(mixed $account): ?Account
    {
        if ($account === null) {
            return null;
        }

        return $this->account($account);
    }

    /**
     * @param mixed $account ORM result.
     * @return \App\Model\Entity\Account
     */
    private function account(mixed $account): Account
    {
        if (!$account instanceof Account) {
            throw new LogicException('AccountsTable returned an unexpected entity.');
        }

        return $account;
    }
}
