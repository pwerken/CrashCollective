<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Entity\Account;
use App\Model\Service\AccountSessionManager;
use Cake\Http\Response;

/**
 * Handles browser session inspection and deletion routes.
 *
 * The controller translates HTTP requests. Authentication state belongs to
 * the session model service and CakePHP session middleware.
 */
class SessionsController extends AppController
{
    /**
     * Return the current session state.
     *
     * @return \Cake\Http\Response
     */
    public function view(): Response
    {
        $manager = new AccountSessionManager($this->request->getSession());
        $account = $manager->currentAccount();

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
        (new AccountSessionManager($this->request->getSession()))->signOut();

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
        $data = [
            'id' => $account->id,
            'commander_display_name' => $account->commander_display_name,
            'attribution_enabled' => $account->attribution_enabled,
        ];
        if ($account->email !== null) {
            $data['email'] = $account->email;
        }

        return $data;
    }
}
