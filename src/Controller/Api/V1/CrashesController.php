<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Exception\CrashMembershipConflictException;
use App\Model\Exception\CrashNotVisibleException;
use App\Model\Exception\CrashPermissionException;
use App\Model\Exception\InvalidCrashJoinException;
use App\Model\Service\CrashJoinService;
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
    public function index(CrashMembershipManager $manager): Response
    {
        $this->Authorization->skipAuthorization();
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }

        return $this->jsonResponse(200, [
            'data' => $manager->crashesFor($account),
            'meta' => ['next_cursor' => null],
        ]);
    }

    /**
     * Create a crash and its owner membership.
     *
     * @return \Cake\Http\Response
     */
    public function add(CrashMembershipManager $manager): Response
    {
        $this->Authorization->skipAuthorization();
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }

        $data = $this->request->getData();
        $values = $this->crashValues($data);
        if ($values instanceof Response) {
            return $values;
        }

        try {
            $crash = $manager->create($account, $values);
        } catch (CrashMembershipConflictException $exception) {
            return $this->problemResponse(
                409,
                'https://crashcollective.invalid/problems/conflict',
                'State conflict',
                $exception->getMessage(),
            );
        }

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
     * List authenticated public crash discovery results.
     *
     * @return \Cake\Http\Response
     */
    public function publicIndex(CrashJoinService $service): Response
    {
        $this->Authorization->skipAuthorization();
        if ($this->currentAccount() === null) {
            return $this->authenticationProblem();
        }
        $values = $this->publicQueryValues();
        if ($values instanceof Response) {
            return $values;
        }
        try {
            $cursor = $values['cursor'] === null
                ? null
                : $service->decodeCursor($values['cursor']);
            $page = $service->publicCrashes(
                $values['limit'],
                $values['query'],
                $values['sort'],
                $values['direction'],
                $cursor,
            );
        } catch (InvalidCrashJoinException $exception) {
            return $this->validationProblem([[
                'field' => 'cursor',
                'code' => 'invalid',
                'message' => $exception->getMessage(),
            ]]);
        }

        return $this->jsonResponse(200, [
            'data' => $page['data'],
            'meta' => [
                'next_cursor' => $page['next_cursor'],
                'total_count' => $page['total_count'],
            ],
        ]);
    }

    /**
     * Read one authenticated public crash discovery result.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function publicView(
        string $crashId,
        CrashJoinService $service,
    ): Response {
        $this->Authorization->skipAuthorization();
        if ($this->currentAccount() === null) {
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
            $data = $service->publicCrash((int)$crashId);
        } catch (CrashNotVisibleException $exception) {
            return $this->problemResponse(
                404,
                'https://crashcollective.invalid/problems/not-found',
                'Resource not found',
                $exception->getMessage(),
            );
        }

        return $this->jsonResponse(200, ['data' => $data]);
    }

    /**
     * Delete a crash when it has no members other than its owner.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function delete(
        string $crashId,
        CrashOwnershipManager $manager,
    ): Response {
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
            $crash = $this->fetchTable('Crashes')->get((int)$crashId);
            if (!$this->Authorization->can($crash, 'delete')) {
                return $this->problemResponse(
                    403,
                    'https://crashcollective.invalid/problems/forbidden',
                    'Permission denied',
                    'Only the crash owner can delete the crash.',
                );
            }
            $manager->delete($account, (int)$crashId);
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
     * @param mixed $data Request data.
     * @return \Cake\Http\Response|array{name: string, description: string|null}
     */
    private function crashValues(mixed $data): array|Response
    {
        if (!is_array($data) || array_is_list($data)) {
            return $this->validationProblem([[
                'field' => 'crash',
                'code' => 'invalid',
                'message' => 'The request shall contain a crash object.',
            ]]);
        }
        $errors = [];
        foreach (array_keys($data) as $field) {
            if (!in_array($field, ['name', 'description'], true)) {
                $errors[] = [
                    'field' => (string)$field,
                    'code' => 'not_allowed',
                    'message' => 'The request contains an unsupported crash field.',
                ];
            }
        }

        $values = [
            'name' => is_string($data['name'] ?? null)
                ? trim($data['name'])
                : $data['name'] ?? null,
            'description' => $data['description'] ?? null,
        ];
        /** @var \App\Model\Table\CrashesTable $crashes */
        $crashes = $this->fetchTable('Crashes');
        $crash = $crashes->newEntity($values);
        if ($crash->hasErrors()) {
            $errors = array_merge(
                $errors,
                $this->validationErrors($crash->getErrors()),
            );
        }
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }

        return $values;
    }

    /**
     * @return \Cake\Http\Response|array{
     *   query: string,
     *   sort: string,
     *   direction: string,
     *   limit: int,
     *   cursor: string|null
     * }
     */
    private function publicQueryValues(): array|Response
    {
        $errors = [];
        $query = $this->request->getQuery('query', '');
        if (!is_string($query) || mb_strlen($query) > 100) {
            $errors[] = [
                'field' => 'query',
                'code' => 'invalid',
                'message' => 'The query field shall contain at most 100 characters.',
            ];
        }
        $sort = $this->request->getQuery('sort', 'name');
        if (!is_string($sort) || !in_array($sort, ['name', 'created_at'], true)) {
            $errors[] = [
                'field' => 'sort',
                'code' => 'invalid',
                'message' => 'The sort field shall be name or created_at.',
            ];
        }
        $direction = $this->request->getQuery('direction', 'asc');
        if (
            !is_string($direction)
            || !in_array($direction, ['asc', 'desc'], true)
        ) {
            $errors[] = [
                'field' => 'direction',
                'code' => 'invalid',
                'message' => 'The direction field shall be asc or desc.',
            ];
        }
        $limitValue = $this->request->getQuery('limit', '25');
        if (
            !is_string($limitValue)
            || preg_match('/\A(?:[1-9]|[1-9][0-9]|100)\z/', $limitValue) !== 1
        ) {
            $errors[] = [
                'field' => 'limit',
                'code' => 'invalid',
                'message' => 'The limit field shall be between 1 and 100.',
            ];
        }
        $cursor = $this->request->getQuery('cursor');
        if ($cursor !== null && (!is_string($cursor) || $cursor === '')) {
            $errors[] = [
                'field' => 'cursor',
                'code' => 'invalid',
                'message' => 'The cursor field shall be an opaque string.',
            ];
        }
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }

        return [
            'query' => $query,
            'sort' => $sort,
            'direction' => $direction,
            'limit' => (int)$limitValue,
            'cursor' => $cursor,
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
