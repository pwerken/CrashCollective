<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Body;
use App\Model\Integration\SpanshBodyMetadata;
use Cake\Chronos\Chronos;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use InvalidArgumentException;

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
            'foreignKey' => 'system_id',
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
            ->requirePresence('system', 'create')
            ->notEmptyString('system')
            ->requirePresence('body', 'create')
            ->notEmptyString('body')
            ->integer('system_address')
            ->requirePresence('system_address', 'create')
            ->integer('body_id')
            ->requirePresence('body_id', 'create')
            ->decimal('radius')
            ->greaterThan('radius', 0)
            ->requirePresence('radius', 'create')
            ->integer('system_id');

        return $validator;
    }

    /**
     * Store the body represented by an uploaded deposit.
     *
     * @param \App\Model\Entity\Body $uploadedBody Uploaded body identity.
     * @return \App\Model\Entity\Body
     */
    public function storeUploadIdentity(Body $uploadedBody): Body
    {
        $identityKey = $this->identityKey($uploadedBody);
        $uploadedBody->identity_key = $identityKey;
        /** @var \App\Model\Table\SystemsTable $systems */
        $systems = TableRegistry::getTableLocator()->get('Systems');
        $system = $systems->findOrCreateIdentity(
            $uploadedBody->system_address,
            $uploadedBody->system,
        );
        $uploadedBody->system_id = $system->id;
        $body = $this->find()
            ->select([
                'id',
                'identity_key',
                'system_address',
                'system',
                'body_id',
                'body',
                'radius',
                'planet_type',
                'spansh_checked_at',
                'system_id',
            ])
            ->where(['identity_key' => $identityKey])
            ->first();
        $values = $uploadedBody->extract([
            'identity_key',
            'system_address',
            'system',
            'body_id',
            'body',
            'radius',
            'system_id',
        ]);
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
            $body = $uploadedBody;
        } else {
            $body = $this->patchEntity($body, $values);
        }

        return $this->saveOrFail($body);
    }

    /**
     * Store one complete explicit Spansh metadata result.
     *
     * @param \App\Model\Entity\Body $body Stored body.
     * @param \App\Model\Integration\SpanshBodyMetadata $metadata Spansh result.
     * @return \App\Model\Entity\Body
     */
    public function storeSpanshMetadata(
        Body $body,
        SpanshBodyMetadata $metadata,
    ): Body {
        if (
            (int)$body->system_address !== $metadata->systemAddress
            || (int)$body->body_id !== $metadata->bodyId
            || $body->body !== $metadata->bodyName
        ) {
            throw new InvalidArgumentException(
                'The Spansh metadata does not identify the stored body.',
            );
        }
        $this->patchEntity($body, [
            'planet_type' => $metadata->planetType,
            'location_count' => $metadata->locationCount,
            'spansh_checked_at' => Chronos::now(),
            'gravity' => $metadata->gravity,
            'surface_temperature' => $metadata->surfaceTemperature,
            'volcanism' => $metadata->volcanism,
            'radius' => $metadata->radius,
        ]);
        /** @var \App\Model\Table\SystemsTable $systems */
        $systems = TableRegistry::getTableLocator()->get('Systems');
        $system = $systems->get((int)$body->system_id);
        $systems->patchEntity($system, [
            'coordinate_x' => $metadata->systemX,
            'coordinate_y' => $metadata->systemY,
            'coordinate_z' => $metadata->systemZ,
            'spansh_checked_at' => Chronos::now(),
        ]);
        $systems->saveOrFail($system);

        return $this->saveOrFail($body);
    }

    /**
     * @param \App\Model\Entity\Body $body Uploaded body identity.
     * @return string
     */
    private function identityKey(Body $body): string
    {
        $systemAddress = $body->system_address;
        $bodyId = $body->body_id;

        if ($systemAddress !== null && $bodyId !== null) {
            $identity = ['address', $systemAddress, 'body_id', $bodyId];
        } elseif ($systemAddress !== null) {
            $identity = ['address', $systemAddress, 'body', $body->body];
        } elseif ($bodyId !== null) {
            $identity = ['system', $body->system, 'body_id', $bodyId];
        } else {
            $identity = ['system', $body->system, 'body', $body->body];
        }

        $encoded = json_encode($identity, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);

        return hash('sha256', $encoded);
    }
}
