<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Entity\Account;
use Cake\Http\Response;

/**
 * Handles browser session inspection and deletion routes.
 *
 * The controller translates HTTP requests. CakePHP Authentication middleware
 * owns browser session identity.
 */
class SessionsController extends AppController
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authorization->skipAuthorization();
    }

    /**
     * Return the current session state.
     *
     * @return \Cake\Http\Response
     */
    public function view(): Response
    {
        $account = $this->currentAccount();

        return $this->jsonResponse(200, [
            'data' => $account === null
                ? ['authenticated' => false]
                : [
                    'authenticated' => true,
                    'account' => $this->accountData($account),
                ],
        ]);
    }

    /**
     * Sign out and invalidate the current session.
     *
     * @return \Cake\Http\Response
     */
    public function delete(): Response
    {
        $this->Authentication->logout();

        return $this->response->withStatus(204);
    }

    /**
     * Build a public account representation.
     *
     * @param \App\Model\Entity\Account $account Account.
     * @return array<string, bool|int|string|null>
     */
    private function accountData(Account $account): array
    {
        return [
            'id' => $account->id,
            'commander_display_name' => $account->commander_display_name,
            'plugin_downloads_enabled' => (bool)$account->plugin_downloads_enabled,
            'is_admin' => (bool)$account->is_admin,
        ];
    }
}
