<?php
declare(strict_types=1);

namespace App\Controller;

use App\Security\PluginKeyDigest;
use App\Synchronization\InvalidUploadException;
use App\Synchronization\RhinoSpotterUploadService;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Response;

class SubmitController extends AppController
{
    /**
     * Authenticate and acknowledge a RhinoSpotter upload.
     *
     * @return \Cake\Http\Response
     */
    public function submit(): Response
    {
        $accessKey = $this->request->getData('access_key');
        $account = $this->findAccount($accessKey);

        if ($account === null) {
            return $this->jsonResponse(401, [
                'error' => [
                    'code' => 'invalid_access_key',
                    'message' => 'The access key is not valid.',
                ],
            ]);
        }

        $deposits = $this->request->getData('deposits');
        if (!is_array($deposits) || !array_is_list($deposits)) {
            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'invalid_deposits',
                    'message' => 'The deposits field shall be an array.',
                ],
            ]);
        }

        if (count($deposits) > 50) {
            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'too_many_deposits',
                    'message' => 'An upload shall contain at most 50 deposits.',
                ],
            ]);
        }

        try {
            (new RhinoSpotterUploadService($this->connection()))->store(
                (int)$account['id'],
                $deposits,
            );
        } catch (InvalidUploadException $exception) {
            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'invalid_deposit',
                    'message' => $exception->getMessage(),
                    'index' => $exception->index,
                ],
            ]);
        }

        return $this->jsonResponse(200, [
            'rev' => 0,
            'deposits' => [],
            'more' => false,
        ]);
    }

    /**
     * Find the account that owns a plugin key.
     *
     * @param mixed $accessKey Submitted plugin key.
     * @return array<string, mixed>|null
     */
    private function findAccount(mixed $accessKey): ?array
    {
        if (!is_string($accessKey) || $accessKey === '') {
            return null;
        }

        $account = $this->connection()
            ->selectQuery()
            ->select(['id'])
            ->from('accounts')
            ->where(['plugin_key_digest' => PluginKeyDigest::hash($accessKey)])
            ->execute()
            ->fetch('assoc');

        return $account === false ? null : $account;
    }

    /**
     * Get the configured database connection.
     *
     * @return \Cake\Database\Connection
     */
    private function connection(): Connection
    {
        $connectionName = (string)Configure::read(
            'Migrations.startup.connection',
            'default',
        );
        $connection = ConnectionManager::get($connectionName);
        assert($connection instanceof Connection);

        return $connection;
    }

    /**
     * Build a non-cacheable JSON response.
     *
     * @param int $status HTTP status.
     * @param array<string, mixed> $body Response body.
     * @return \Cake\Http\Response
     */
    private function jsonResponse(int $status, array $body): Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withStringBody((string)json_encode($body, JSON_THROW_ON_ERROR));
    }
}
