<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Body;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use LogicException;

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
            ->requirePresence('system')
            ->notEmptyString('system')
            ->requirePresence('body')
            ->notEmptyString('body');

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
        $body = $this->find()
            ->select([
                'id',
                'identity_key',
                'system_address',
                'system',
                'body_id',
                'body',
            ])
            ->where(['identity_key' => $identityKey])
            ->first();
        $values = $uploadedBody->extract([
            'identity_key',
            'system_address',
            'system',
            'body_id',
            'body',
        ]);

        if ($body === null) {
            $body = $uploadedBody;
        } elseif ($body instanceof Body) {
            $body = $this->patchEntity($body, $values);
        } else {
            throw new LogicException('BodiesTable returned an unexpected entity.');
        }

        $saved = $this->saveOrFail($body);
        if (!$saved instanceof Body) {
            throw new LogicException('BodiesTable saved an unexpected entity.');
        }

        return $saved;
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
