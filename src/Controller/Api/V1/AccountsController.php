<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Entity\Account;
use Cake\Http\Response;

/**
 * Handles account profile and preference routes.
 *
 * The controller owns HTTP translation. Credential and lifecycle rules stay in
 * account model services.
 */
class AccountsController extends AppController
{
    /**
     * Return the authenticated account.
     *
     * @return \Cake\Http\Response
     */
    public function view(): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }

        return $this->jsonResponse(200, ['data' => $this->accountData($account)]);
    }

    /**
     * Update the authenticated account preferences.
     *
     * @return \Cake\Http\Response
     */
    public function update(): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }

        $data = $this->request->getData();
        if (!is_array($data) || array_is_list($data) || $data === []) {
            return $this->validationProblem([[
                'field' => 'account',
                'code' => 'invalid',
                'message' => 'The request shall contain an account object with a field to update.',
            ]]);
        }
        $allowed = array_intersect_key(
            $data,
            array_flip([
                'commander_display_name',
                'plugin_downloads_enabled',
            ]),
        );
        if (count($allowed) !== count($data)) {
            return $this->validationProblem([[
                'field' => 'account',
                'code' => 'not_allowed',
                'message' => 'The request contains an unsupported account field.',
            ]]);
        }
        if (array_key_exists('commander_display_name', $allowed)) {
            $commanderDisplayName = $allowed['commander_display_name'];
            if (
                !is_string($commanderDisplayName)
                || trim($commanderDisplayName) === ''
            ) {
                return $this->validationProblem([[
                    'field' => 'commander_display_name',
                    'code' => 'blank',
                    'message' => 'The commander display name shall not be blank.',
                ]]);
            }
            $allowed['commander_display_name'] = trim($commanderDisplayName);
        }

        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = $this->fetchTable('Accounts');
        $account = $accounts->patchEntity($account, $allowed, [
            'fields' => array_keys($allowed),
        ]);
        $saved = $accounts->save($account);
        if (!$saved instanceof Account) {
            return $this->validationProblem([[
                'field' => 'account',
                'code' => 'invalid',
                'message' => 'The account preferences are invalid.',
            ]]);
        }

        return $this->jsonResponse(200, ['data' => $this->accountData($saved)]);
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
        ];
    }

    /**
     * Return the standard authentication problem.
     *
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
     * @param list<array{field: string, code: string, message: string}> $errors Validation errors.
     * @return \Cake\Http\Response
     */
    private function validationProblem(array $errors): Response
    {
        return $this->problemResponse(
            422,
            'https://crashcollective.invalid/problems/validation',
            'Validation failed',
            'The request contains invalid values.',
            $errors,
        );
    }
}
