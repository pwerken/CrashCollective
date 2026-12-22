<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Service\AccountSessionManager;
use App\Model\Service\BookmarkBrowser;
use Cake\Http\Response;

class OverviewController extends AppController
{
    /**
     * Return the authenticated overview.
     *
     * @return \Cake\Http\Response
     */
    public function view(): Response
    {
        $account = (new AccountSessionManager(
            $this->request->getSession(),
        ))->currentAccount();
        if ($account === null) {
            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }

        return $this->jsonResponse(200, [
            'data' => (new BookmarkBrowser())->overview($account),
        ]);
    }
}
