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
        $rules->add(
            $rules->isUnique(
                ['plugin_key_digest'],
                'This plugin access key is already in use.',
            ),
            'unique_plugin_key_digest',
            ['allowNullableNulls' => true],
        );

        return $rules;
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
}
