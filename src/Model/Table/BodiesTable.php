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
        $body = $this->find()
            ->select([
                'id',
                'system_address',
                'system',
                'body_id',
                'body',
            ])
            ->where($this->identityConditions($uploadedBody))
            ->first();
        $values = $uploadedBody->extract([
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
     * @return array<string, mixed>
     */
    private function identityConditions(Body $body): array
    {
        $systemAddress = $body->system_address;
        $bodyId = $body->body_id;

        if ($systemAddress !== null && $bodyId !== null) {
            return [
                'system_address' => $systemAddress,
                'body_id' => $bodyId,
            ];
        }

        if ($systemAddress !== null) {
            return [
                'system_address' => $systemAddress,
                'body_id IS' => null,
                'body' => $body->body,
            ];
        }

        return [
            'system_address IS' => null,
            'system' => $body->system,
            $bodyId === null ? 'body_id IS' : 'body_id' => $bodyId,
            'body' => $body->body,
        ];
    }
}
