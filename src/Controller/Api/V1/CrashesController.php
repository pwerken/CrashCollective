<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Entity\Account;
use App\Model\Exception\CrashMembershipConflictException;
use App\Model\Exception\CrashNotVisibleException;
use App\Model\Exception\CrashPermissionException;
use App\Model\Service\AccountSessionManager;
use App\Model\Service\CrashMembershipManager;
use App\Model\Service\CrashOwnershipManager;
use Cake\Http\Response;

/**
 * Handles crash creation, discovery, browsing, update, and deletion routes.
 *
 * The controller owns HTTP translation. Ownership and discovery policy stay in
 * model services and tables.
 */
class CrashesController extends AppController
{
    /**
     * List crashes where the current player is a member.
     *
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }

        return $this->jsonResponse(200, [
            'data' => (new CrashMembershipManager())->crashesFor($account),
            'meta' => ['next_cursor' => null],
        ]);
    }

    /**
     * Create a crash and its owner membership.
     *
     * @return \Cake\Http\Response
     */
    public function add(): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }

        $data = $this->request->getData();
        $values = $this->crashValues($data);
        if ($values instanceof Response) {
            return $values;
        }

        $crash = (new CrashMembershipManager())->create($account, $values);

        return $this->jsonResponse(201, [
            'data' => [
                'id' => $crash->id,
                'name' => $crash->name,
                'description' => $crash->description,
                'is_public' => (bool)$crash->is_public,
                'role' => 'owner',
            ],
        ])->withHeader('Location', '/api/v1/crashes/' . $crash->id);
    }

    /**
     * Delete a crash when it has no members other than its owner.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function delete(string $crashId): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        if (preg_match('/\A[1-9][0-9]*\z/', $crashId) !== 1) {
            return $this->validationProblem([[
                'field' => 'crash_id',
                'code' => 'invalid',
                'message' => 'The crash_id field shall be a positive integer.',
            ]]);
        }

        try {
            (new CrashOwnershipManager())->delete($account, (int)$crashId);
        } catch (CrashNotVisibleException $exception) {
            return $this->problemResponse(
                404,
                'https://crashcollective.invalid/problems/not-found',
                'Resource not found',
                $exception->getMessage(),
            );
        } catch (CrashPermissionException $exception) {
            return $this->problemResponse(
                403,
                'https://crashcollective.invalid/problems/forbidden',
                'Permission denied',
                $exception->getMessage(),
            );
        } catch (CrashMembershipConflictException $exception) {
            return $this->problemResponse(
                409,
                'https://crashcollective.invalid/problems/conflict',
                'State conflict',
                $exception->getMessage(),
            );
        }

        return $this->response
            ->withStatus(204)
            ->withHeader('Cache-Control', 'no-store');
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
     * @param mixed $data Request data.
     * @return \Cake\Http\Response|array{name: string, description: string|null}
     */
    private function crashValues(mixed $data): array|Response
    {
        $errors = [];
        if (!is_array($data) || array_is_list($data)) {
            return $this->validationProblem([[
                'field' => 'crash',
                'code' => 'invalid',
                'message' => 'The request shall contain a crash object.',
            ]]);
        }
        foreach (array_keys($data) as $field) {
            if (!in_array($field, ['name', 'description'], true)) {
                $errors[] = [
                    'field' => (string)$field,
                    'code' => 'not_allowed',
                    'message' => 'The request contains an unsupported crash field.',
                ];
            }
        }

        $name = $data['name'] ?? null;
        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > 255) {
            $errors[] = [
                'field' => 'name',
                'code' => 'invalid',
                'message' => 'The crash name shall contain 1 to 255 characters.',
            ];
        }
        $description = $data['description'] ?? null;
        if (
            $description !== null
            && (!is_string($description) || mb_strlen($description) > 2000)
        ) {
            $errors[] = [
                'field' => 'description',
                'code' => 'invalid',
                'message' => 'The crash description shall contain at most 2000 characters or be null.',
            ];
        }
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }

        return [
            'name' => trim($name),
            'description' => $description,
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
