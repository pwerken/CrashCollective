<?php
declare(strict_types=1);

namespace App\Controller;

use App\Security\PluginKeyDigest;
use Cake\Core\Configure;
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
        if (!is_array($deposits)) {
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

        $connectionName = (string)Configure::read(
            'Migrations.startup.connection',
            'default',
        );
        $account = ConnectionManager::get($connectionName)
            ->selectQuery()
            ->select(['id'])
            ->from('accounts')
            ->where(['plugin_key_digest' => PluginKeyDigest::hash($accessKey)])
            ->execute()
            ->fetch('assoc');

        return $account === false ? null : $account;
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
