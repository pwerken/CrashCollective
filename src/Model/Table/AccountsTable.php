<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Account;
use App\Security\PluginKeyDigest;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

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
        $this->hasOne('FrontierIdentities', [
            'foreignKey' => 'account_id',
        ]);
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
     * @param \Cake\Validation\Validator $validator Validator.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->allowEmptyString('email')
            ->email('email')
            ->maxLength('email', 320)
            ->allowEmptyString('commander_display_name')
            ->maxLength('commander_display_name', 255)
            ->boolean('attribution_enabled');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            $rules->isUnique(['email'], 'This email address is already in use.'),
            'unique_email',
            ['allowNullableNulls' => true],
        );

        return $rules;
    }

    /**
     * Find an unlinked account with matching local credentials.
     *
     * @param mixed $email Submitted email address.
     * @param mixed $password Submitted password.
     * @return \App\Model\Entity\Account|null
     */
    public function authenticateLocal(mixed $email, mixed $password): ?Account
    {
        if (!is_string($email) || !is_string($password)) {
            return null;
        }

        $account = $this->find()
            ->contain(['FrontierIdentities'])
            ->where(['Accounts.email' => trim($email)])
            ->first();
        if (
            !$account instanceof Account
            || $account->frontier_identity !== null
            || !is_string($account->password_hash)
            || !password_verify($password, $account->password_hash)
        ) {
            return null;
        }

        return $account;
    }

    /**
     * Create an account with local credentials.
     *
     * @param string $email Account email.
     * @param string $password Plaintext password.
     * @return \App\Model\Entity\Account
     */
    public function register(string $email, string $password): Account
    {
        $account = $this->newEntity([
            'email' => trim($email),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'attribution_enabled' => false,
        ]);

        return $this->saveOrFail($account);
    }

    /**
     * Find the account that owns a plugin key.
     *
     * @param mixed $accessKey Submitted plugin key.
     * @return \App\Model\Entity\Account|null
     */
    public function findByPluginKey(mixed $accessKey): ?Account
    {
        if (!is_string($accessKey) || $accessKey === '') {
            return null;
        }

        return $this->find()
            ->select(['id'])
            ->where([
                'plugin_key_digest' => PluginKeyDigest::hash($accessKey),
            ])
            ->first();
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

        return $this->saveOrFail($account);
    }
}
