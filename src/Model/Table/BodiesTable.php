<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Body;
use App\Model\Integration\UploadedBodyIdentity;
use Cake\Chronos\Chronos;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;

class BodiesTable extends Table
{
    /**
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('bodies');
        $this->setDisplayField('body');
        $this->setPrimaryKey('id');
        $this->addBehavior('StrictDateTime', [
            'fields' => ['spansh_checked_at'],
        ]);
        $this->belongsTo('Systems', [
            'foreignKey' => 'system_address',
            'bindingKey' => 'system_address',
            'propertyName' => 'system_record',
        ]);
    }

    /**
     * Validate uploaded body identity.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('body', 'create')
            ->notEmptyString('body')
            ->integer('body_id')
            ->requirePresence('body_id', 'create')
            ->decimal('radius')
            ->greaterThan('radius', 0)
            ->requirePresence('radius', 'create')
            ->integer('system_address')
            ->requirePresence('system_address', 'create');

        return $validator;
    }

    /**
     * Store the body represented by an uploaded deposit.
     *
     * @param \App\Model\Integration\UploadedBodyIdentity $uploadedBody Uploaded body identity.
     * @return \App\Model\Entity\Body
     */
    public function storeUploadIdentity(UploadedBodyIdentity $uploadedBody): Body
    {
        $identityKey = $this->identityKey(
            $uploadedBody->systemAddress,
            $uploadedBody->bodyId,
        );
        /** @var \App\Model\Table\SystemsTable $systems */
        $systems = TableRegistry::getTableLocator()->get('Systems');
        $system = $systems->findOrCreateIdentity(
            $uploadedBody->systemAddress,
            $uploadedBody->systemName,
        );
        $body = $this->find()
            ->select([
                'id',
                'identity_key',
                'body_id',
                'body',
                'radius',
                'planet_type',
                'spansh_checked_at',
                'system_address',
            ])
            ->where(['identity_key' => $identityKey])
            ->first();
        $values = [
            'identity_key' => $identityKey,
            'body_id' => $uploadedBody->bodyId,
            'body' => $uploadedBody->bodyName,
            'radius' => $uploadedBody->radius,
            'system_address' => $system->system_address,
        ];
        if (
            ($values['radius'] ?? null) === null
            || (
                $body !== null
                && (
                    $body->spansh_checked_at !== null
                    || $body->planet_type !== null
                )
            )
        ) {
            unset($values['radius']);
        }

        if ($body === null) {
            $body = $this->newEntity($values);
        } else {
            $body = $this->patchEntity($body, $values);
        }

        return $this->saveOrFail($body);
    }

    /**
     * Create or update a body from a complete Spansh result.
     *
     * @param \App\Model\Entity\Body $spanshBody Spansh body.
     * @return \App\Model\Entity\Body
     */
    public function storeSpanshBody(
        Body $spanshBody,
    ): Body {
        $identityKey = $this->identityKey(
            (int)$spanshBody->system_address,
            (int)$spanshBody->body_id,
        );
        $body = $this->find()
            ->where(['identity_key' => $identityKey])
            ->first();
        $values = [
            'identity_key' => $identityKey,
            'body_id' => $spanshBody->body_id,
            'body' => $spanshBody->body,
            'system_address' => $spanshBody->system_address,
            'radius' => $spanshBody->radius,
        ];
        if ($spanshBody->hasCompleteSpanshData()) {
            $values += [
                'planet_type' => $spanshBody->planet_type,
                'location_count' => $spanshBody->location_count,
                'spansh_checked_at' => Chronos::now(),
                'gravity' => $spanshBody->gravity,
                'surface_temperature' => $spanshBody->surface_temperature,
                'volcanism' => $spanshBody->volcanism,
            ];
        } elseif (
            $body !== null
            && $body->spansh_checked_at !== null
        ) {
            unset($values['radius']);
        }
        if ($body === null) {
            $body = $this->newEntity($values);
        } else {
            $body = $this->patchEntity($body, $values);
        }

        return $this->saveOrFail($body);
    }

    /**
     * @param \App\Model\Entity\Body $body Uploaded body identity.
     * @return string
     */
    private function identityKey(int $systemAddress, int $bodyId): string
    {
        $encoded = json_encode(
            ['address', $systemAddress, 'body_id', $bodyId],
            JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
        );

        return hash('sha256', $encoded);
    }
}
