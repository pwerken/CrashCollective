<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Entity\Account;
use App\Model\Exception\PluginKeyAlreadyExistsException;
use App\Model\Service\AccountSessionManager;
use App\Model\Service\PluginKeyManager;
use Cake\Http\Response;

/**
 * Handles plugin access-key view, issue, and revocation routes.
 *
 * The controller owns no-store response handling. Key lifecycle transactions
 * and encryption stay in model and security services.
 */
class PluginAccessKeysController extends AppController
{
    /**
     * Return the current plugin access key.
     *
     * @return \Cake\Http\Response
     */
    public function view(): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }

        $key = (new PluginKeyManager())->current($account);
        if ($key === null) {
            return $this->keyNotFoundProblem();
        }

        return $this->jsonResponse(200, ['data' => $key]);
    }

    /**
     * Issue the plugin access key.
     *
     * @return \Cake\Http\Response
     */
    public function add(): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }

        try {
            $key = (new PluginKeyManager())->issue($account);
        } catch (PluginKeyAlreadyExistsException $exception) {
            return $this->problemResponse(
                409,
                'https://crashcollective.invalid/problems/key-already-exists',
                'Plugin access key already exists',
                $exception->getMessage() . ' Revoke it before generating a new key.',
            );
        }

        return $this->jsonResponse(201, ['data' => $key])
            ->withHeader(
                'Location',
                '/api/v1/account/plugin-access-key',
            );
    }

    /**
     * Revoke the plugin access key.
     *
     * @return \Cake\Http\Response
     */
    public function delete(): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }

        (new PluginKeyManager())->revoke($account);

        return $this->response
            ->withStatus(204)
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * @return \App\Model\Entity\Account|null
     */
    private function currentAccount(): ?Account
    {
        return (new AccountSessionManager($this->request->getSession()))
            ->currentAccount();
    }

    /**
     * @return \Cake\Http\Response
     */
    private function authenticationProblem(): Response
    {
        return $this->problemResponse(
            401,
            'https://crashcollective.invalid/problems/authentication-required',
            'Authentication required',
            'The browser API requires an authenticated account.',
        );
    }

    /**
     * @return \Cake\Http\Response
     */
    private function keyNotFoundProblem(): Response
    {
        return $this->problemResponse(
            404,
            'https://crashcollective.invalid/problems/not-found',
            'Resource not found',
            'The account has no plugin access key.',
        );
    }
}
