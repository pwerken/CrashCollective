<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Body;
use App\Model\Integration\SpanshBodyMetadata;
use App\Model\Integration\SpanshSystemBody;
use App\Model\Integration\UploadedBodyIdentity;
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
            (int)$body->body_id !== $metadata->bodyId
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
        $system = $systems->get((int)$body->system_address);
        if ((int)$system->system_address !== $metadata->systemAddress) {
            throw new InvalidArgumentException(
                'The Spansh metadata does not identify the stored system.',
            );
        }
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
     * Create or update a body from a complete Spansh result.
     *
     * @param \App\Model\Integration\SpanshSystemBody $metadata Spansh result.
     * @return \App\Model\Entity\Body
     */
    public function storeSpanshBody(
        SpanshSystemBody $metadata,
    ): Body {
        $identityKey = $this->identityKey(
            $metadata->systemAddress,
            $metadata->bodyId,
        );
        $body = $this->find()
            ->where(['identity_key' => $identityKey])
            ->first();
        $values = [
            'identity_key' => $identityKey,
            'body_id' => $metadata->bodyId,
            'body' => $metadata->bodyName,
            'system_address' => $metadata->systemAddress,
            'radius' => $metadata->radius,
        ];
        if ($metadata->hasCompleteMetadata()) {
            $values += [
                'planet_type' => $metadata->planetType,
                'location_count' => $metadata->locationCount,
                'spansh_checked_at' => Chronos::now(),
                'gravity' => $metadata->gravity,
                'surface_temperature' => $metadata->surfaceTemperature,
                'volcanism' => $metadata->volcanism,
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
