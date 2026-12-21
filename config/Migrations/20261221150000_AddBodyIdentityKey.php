<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddBodyIdentityKey extends BaseMigration
{
    /**
     * Add a canonical key for concurrency-safe body identity.
     *
     * @return void
     */
    public function change(): void
    {
        $this->table('bodies')
            ->addColumn('identity_key', 'string', ['limit' => 64, 'null' => true])
            ->update();

        $rows = $this->fetchAll(
            'SELECT id, system_address, system, body_id, body FROM bodies ORDER BY id',
        );
        $identityIds = [];
        foreach ($rows as $row) {
            $identityKey = $this->identityKey($row);
            $bodyId = (int)$row['id'];
            if (isset($identityIds[$identityKey])) {
                $keeperId = $identityIds[$identityKey];
                $this->execute(
                    sprintf(
                        'UPDATE deposits SET body_record_id = %d WHERE body_record_id = %d',
                        $keeperId,
                        $bodyId,
                    ),
                );
                $this->execute(sprintf('DELETE FROM bodies WHERE id = %d', $bodyId));

                continue;
            }

            $identityIds[$identityKey] = $bodyId;
            $this->execute(
                sprintf(
                    "UPDATE bodies SET identity_key = '%s' WHERE id = %d",
                    $identityKey,
                    $bodyId,
                ),
            );
        }

        $this->table('bodies')
            ->changeColumn('identity_key', 'string', ['limit' => 64, 'null' => false])
            ->addIndex(['identity_key'], ['unique' => true, 'name' => 'bodies_identity_unique'])
            ->update();
    }

    /**
     * @param array<string, mixed> $body Body row.
     * @return string
     */
    private function identityKey(array $body): string
    {
        $systemAddress = $body['system_address'];
        $bodyId = $body['body_id'];

        if ($systemAddress !== null && $bodyId !== null) {
            $identity = ['address', (int)$systemAddress, 'body_id', (int)$bodyId];
        } elseif ($systemAddress !== null) {
            $identity = ['address', (int)$systemAddress, 'body', $body['body']];
        } elseif ($bodyId !== null) {
            $identity = ['system', $body['system'], 'body_id', (int)$bodyId];
        } else {
            $identity = ['system', $body['system'], 'body', $body['body']];
        }

        return hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
    }
}
