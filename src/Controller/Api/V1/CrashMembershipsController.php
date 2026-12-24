<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Exception\CrashMembershipConflictException;
use App\Model\Exception\CrashNotVisibleException;
use App\Model\Exception\CrashPermissionException;
use App\Model\Service\CrashMembershipManager;
use App\Model\Service\CrashOwnershipManager;
use Cake\Http\Response;

/**
 * Handles crash member list, role, removal, and leave routes.
 *
 * The controller translates browser requests. Membership and owner invariants
 * stay in the crash model services.
 */
class CrashMembershipsController extends AppController
{
    /**
     * List members of a crash visible to the current player.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function index(
        string $crashId,
        CrashMembershipManager $manager,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validId = $this->routeId($crashId, 'crash_id');
        if ($validId instanceof Response) {
            return $validId;
        }

        try {
            $crash = $this->fetchTable('Crashes')->get($validId);
            if (!$this->Authorization->can($crash, 'view')) {
                throw new CrashNotVisibleException(
                    'The crash does not exist or is not visible to this account.',
                );
            }
            $members = $manager->members(
                $account,
                $validId,
            );
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, [
            'data' => $members,
            'meta' => ['next_cursor' => null],
        ]);
    }

    /**
     * Change a member's role.
     *
     * @param string $crashId Crash ID.
     * @param string $accountId Account ID.
     * @return \Cake\Http\Response
     */
    public function update(
        string $crashId,
        string $accountId,
        CrashOwnershipManager $ownership,
        CrashMembershipManager $manager,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validCrashId = $this->routeId($crashId, 'crash_id');
        if ($validCrashId instanceof Response) {
            return $validCrashId;
        }
        $validAccountId = $this->routeId($accountId, 'account_id');
        if ($validAccountId instanceof Response) {
            return $validAccountId;
        }

        $data = $this->request->getData();
        $role = null;
        if (is_array($data) && !array_is_list($data)) {
            $role = $data['role'] ?? null;
        }
        if (
            !is_array($data)
            || array_is_list($data)
            || array_keys($data) !== ['role']
            || !is_string($role)
            || !in_array($role, ['member', 'moderator', 'owner'], true)
        ) {
            return $this->validationProblem([[
                'field' => 'role',
                'code' => 'invalid',
                'message' => 'The role shall be member, moderator, or owner.',
            ]]);
        }

        try {
            /** @var \App\Model\Entity\Crash|null $crash */
            $crash = $this->fetchTable('Crashes')->find()
                ->where(['id' => $validCrashId])
                ->first();
            if ($crash === null) {
                throw new CrashNotVisibleException(
                    'The crash does not exist or is not visible to this account.',
                );
            }
            if (!$this->Authorization->can($crash, 'view')) {
                throw new CrashNotVisibleException(
                    'The crash does not exist or is not visible to this account.',
                );
            }
            if (!$this->Authorization->can($crash, 'manage')) {
                throw new CrashPermissionException(
                    'The current player shall be a crash owner or moderator.',
                );
            }
            $membership = $role === 'owner'
                ? $ownership->transfer(
                    $account,
                    $validCrashId,
                    $validAccountId,
                )
                : $manager->changeRole(
                    $account,
                    $validCrashId,
                    $validAccountId,
                    $role,
                );
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashPermissionException $exception) {
            return $this->forbiddenProblem($exception->getMessage());
        } catch (CrashMembershipConflictException $exception) {
            return $this->conflictProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, ['data' => $membership]);
    }

    /**
     * Remove a member from a crash.
     *
     * @param string $crashId Crash ID.
     * @param string $accountId Account ID.
     * @return \Cake\Http\Response
     */
    public function delete(
        string $crashId,
        string $accountId,
        CrashMembershipManager $manager,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validCrashId = $this->routeId($crashId, 'crash_id');
        if ($validCrashId instanceof Response) {
            return $validCrashId;
        }
        $validAccountId = $this->routeId($accountId, 'account_id');
        if ($validAccountId instanceof Response) {
            return $validAccountId;
        }

        try {
            /** @var \App\Model\Entity\Crash|null $crash */
            $crash = $this->fetchTable('Crashes')->find()
                ->where(['id' => $validCrashId])
                ->first();
            if ($crash === null) {
                throw new CrashNotVisibleException(
                    'The crash does not exist or is not visible to this account.',
                );
            }
            if (!$this->Authorization->can($crash, 'view')) {
                throw new CrashNotVisibleException(
                    'The crash does not exist or is not visible to this account.',
                );
            }
            if (!$this->Authorization->can($crash, 'manage')) {
                throw new CrashPermissionException(
                    'The current player shall be a crash owner or moderator.',
                );
            }
            $manager->remove(
                $account,
                $validCrashId,
                $validAccountId,
            );
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashPermissionException $exception) {
            return $this->forbiddenProblem($exception->getMessage());
        } catch (CrashMembershipConflictException $exception) {
            return $this->conflictProblem($exception->getMessage());
        }

        return $this->response
            ->withStatus(204)
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Leave a crash as the current player.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function leave(
        string $crashId,
        CrashMembershipManager $manager,
    ): Response {
        $this->Authorization->skipAuthorization();
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validCrashId = $this->routeId($crashId, 'crash_id');
        if ($validCrashId instanceof Response) {
            return $validCrashId;
        }

        try {
            $manager->leave(
                $account,
                $validCrashId,
            );
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashMembershipConflictException $exception) {
            return $this->conflictProblem($exception->getMessage());
        }

        return $this->response
            ->withStatus(204)
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * @return \Cake\Http\Response|int
     */
    private function routeId(string $value, string $field): int|Response
    {
        if (preg_match('/\A[1-9][0-9]*\z/', $value) !== 1) {
            return $this->validationProblem([[
                'field' => $field,
                'code' => 'invalid',
                'message' => "The {$field} field shall be a positive integer.",
            ]]);
        }

        return (int)$value;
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

    /**
     * @param string $detail Problem detail.
     * @return \Cake\Http\Response
     */
    private function notFoundProblem(string $detail): Response
    {
        return $this->problemResponse(
            404,
            'https://crashcollective.invalid/problems/not-found',
            'Resource not found',
            $detail,
        );
    }

    /**
     * @param string $detail Problem detail.
     * @return \Cake\Http\Response
     */
    private function forbiddenProblem(string $detail): Response
    {
        return $this->problemResponse(
            403,
            'https://crashcollective.invalid/problems/forbidden',
            'Permission denied',
            $detail,
        );
    }

    /**
     * @param string $detail Problem detail.
     * @return \Cake\Http\Response
     */
    private function conflictProblem(string $detail): Response
    {
        return $this->problemResponse(
            409,
            'https://crashcollective.invalid/problems/conflict',
            'State conflict',
            $detail,
        );
    }
}
