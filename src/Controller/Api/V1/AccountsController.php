<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Entity\Account;
use App\Model\Service\AccountSessionManager;
use Cake\Http\Response;
use Cake\ORM\Exception\PersistenceFailedException;

/**
 * Handles registration, account profile, preference, and deletion routes.
 *
 * The controller owns HTTP translation. Credential and lifecycle rules stay in
 * account model services.
 */
class AccountsController extends AppController
{
    /**
     * Create a local account.
     *
     * @return \Cake\Http\Response
     */
    public function create(): Response
    {
        $email = $this->request->getData('email');
        $password = $this->request->getData('password');
        $errors = [];
        if (
            !is_string($email)
            || trim($email) === ''
            || !filter_var(
                trim($email),
                FILTER_VALIDATE_EMAIL,
            )
        ) {
            $errors[] = [
                'field' => 'email',
                'code' => 'invalid',
                'message' => 'Enter a valid email address.',
            ];
        }
        if (!is_string($password) || strlen($password) < 12) {
            $errors[] = [
                'field' => 'password',
                'code' => 'invalid',
                'message' => 'The password must contain at least 12 characters.',
            ];
        }
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }

        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = $this->fetchTable('Accounts');
        try {
            $accounts->register(trim($email), $password);
        } catch (PersistenceFailedException $exception) {
            $entity = $exception->getEntity();
            if (isset($entity->getErrors()['email']['unique_email'])) {
                return $this->problemResponse(
                    409,
                    'https://crashcollective.invalid/problems/account-conflict',
                    'Account already exists',
                    'An account already uses this email address.',
                );
            }

            return $this->validationProblem([[
                'field' => 'email',
                'code' => 'invalid',
                'message' => 'The account could not be created.',
            ]]);
        }

        return $this->response
            ->withStatus(201)
            ->withType('application/json')
            ->withHeader('Location', '/api/v1/session')
            ->withHeader('Cache-Control', 'no-store')
            ->withStringBody((string)json_encode([
                'data' => ['authenticated' => false],
            ], JSON_THROW_ON_ERROR));
    }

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
        $allowed = array_intersect_key($data, array_flip([
            'commander_display_name',
            'attribution_enabled',
        ]));
        if (count($allowed) !== count($data)) {
            return $this->validationProblem([[
                'field' => 'account',
                'code' => 'not_allowed',
                'message' => 'The request contains an unsupported account field.',
            ]]);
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
     * Return the authenticated account, if present.
     *
     * @return \App\Model\Entity\Account|null
     */
    private function currentAccount(): ?Account
    {
        return (new AccountSessionManager($this->request->getSession()))
            ->currentAccount();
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
