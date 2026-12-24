<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Service\BookmarkBrowser;
use Cake\Http\Response;

class OverviewController extends AppController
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
     * Return the authenticated overview.
     *
     * @return \Cake\Http\Response
     */
    public function view(BookmarkBrowser $browser): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }

        return $this->jsonResponse(200, [
            'data' => $browser->overview($account),
        ]);
    }
}
