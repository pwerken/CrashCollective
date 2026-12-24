<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Account;
use App\Security\PluginKeyProtection;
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
            ->notEmptyString('frontier_subject')
            ->maxLength('frontier_subject', 255)
            ->requirePresence('frontier_subject', 'create')
            ->allowEmptyString('commander_display_name')
            ->maxLength('commander_display_name', 255)
            ->boolean('plugin_downloads_enabled')
            ->boolean('is_admin');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            $rules->isUnique(
                ['frontier_subject'],
                'This Frontier identity is already linked.',
            ),
            'unique_frontier_subject',
        );
        $rules->add(
            $rules->isUnique(
                ['plugin_key_digest'],
                'This plugin access key is already in use.',
            ),
            'unique_plugin_key_digest',
            ['allowNullableNulls' => true],
        );
        $rules->add(
            function (Account $account): bool {
                $original = $account->getOriginal('commander_display_name');
                $current = $account->commander_display_name;
                if (
                    is_string($original)
                    && trim($original) !== ''
                    && (!is_string($current) || trim($current) === '')
                ) {
                    $account->setError('commander_display_name', [
                        'notBlankAfterSet' => 'The commander display name cannot be blank.',
                    ]);

                    return false;
                }

                return true;
            },
            'commander_display_name_cannot_be_cleared',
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
            ->select(['id', 'plugin_downloads_enabled', 'plugin_feed_revision'])
            ->where([
                'plugin_key_digest' => PluginKeyProtection::digest($accessKey),
            ])
            ->first();
    }
}
