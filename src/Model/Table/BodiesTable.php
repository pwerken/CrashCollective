<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Body;
use Cake\ORM\Table;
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
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');
    }

    /**
     * Store the body represented by an uploaded deposit.
     *
     * @param array<string, mixed> $deposit Normalized deposit.
     * @param string $receivedAt Server receipt time.
     * @return \App\Model\Entity\Body
     */
    public function storeUploadIdentity(array $deposit, string $receivedAt): Body
    {
        $body = $this->find()
            ->where($this->identityConditions($deposit))
            ->first();
        $values = [
            'system_address' => $deposit['system_address'],
            'system_name' => $deposit['system_name'],
            'body_id' => $deposit['body_id'],
            'name' => $deposit['body_name'],
            'updated_at' => $receivedAt,
        ];

        if ($body === null) {
            $values['created_at'] = $receivedAt;
            $body = $this->newEntity($values);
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
     * @param array<string, mixed> $deposit Normalized deposit.
     * @return array<string, mixed>
     */
    private function identityConditions(array $deposit): array
    {
        $systemAddress = $deposit['system_address'];
        $bodyId = $deposit['body_id'];

        if ($systemAddress !== null && $bodyId !== null) {
            return [
                'system_address' => $systemAddress,
                'body_id' => $bodyId,
            ];
        }

        if ($systemAddress !== null) {
            return [
                'system_address' => $systemAddress,
                'body_id' => null,
                'name' => $deposit['body_name'],
            ];
        }

        return [
            'system_address' => null,
            'system_name' => $deposit['system_name'],
            'body_id' => $bodyId,
            'name' => $deposit['body_name'],
        ];
    }
}
