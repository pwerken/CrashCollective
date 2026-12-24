<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Exception\CrashMembershipConflictException;
use App\Model\Exception\CrashNotVisibleException;
use App\Model\Exception\CrashPermissionException;
use App\Model\Exception\InvalidCrashJoinException;
use App\Model\Service\CrashJoinService;
use Cake\Chronos\Chronos;
use Cake\Http\Response;
use DateMalformedStringException;

/**
 * Handles crash join settings, token, and request routes.
 *
 * The controller owns HTTP translation. Token and approval transactions stay
 * in the crash join model service.
 */
class CrashJoinController extends AppController
{
    /**
     * Read join settings for moderators.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function settings(
        string $crashId,
        CrashJoinService $service,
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
            if (!$this->Authorization->can($crash, 'manage')) {
                throw new CrashPermissionException(
                    'The current player shall be a crash owner or moderator.',
                );
            }
            $data = $service->settings($account, $validId);
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashPermissionException $exception) {
            return $this->forbiddenProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, ['data' => $data]);
    }

    /**
     * Replace join settings for moderators.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function replaceSettings(
        string $crashId,
        CrashJoinService $service,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validId = $this->routeId($crashId, 'crash_id');
        if ($validId instanceof Response) {
            return $validId;
        }
        $values = $this->settingValues($this->request->getData());
        if ($values instanceof Response) {
            return $values;
        }

        try {
            $this->requireCrashPermission($validId, 'manage');
            $data = $service->replaceSettings($account, $validId, $values);
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashPermissionException $exception) {
            return $this->forbiddenProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, ['data' => $data]);
    }

    /**
     * List token metadata for moderators.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function tokenIndex(
        string $crashId,
        CrashJoinService $service,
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
            $this->requireCrashPermission($validId, 'manage');
            $data = $service->tokens($account, $validId);
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashPermissionException $exception) {
            return $this->forbiddenProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, [
            'data' => $data,
            'meta' => ['next_cursor' => null],
        ]);
    }

    /**
     * Create a join token and return its secret once.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function tokenAdd(
        string $crashId,
        CrashJoinService $service,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validId = $this->routeId($crashId, 'crash_id');
        if ($validId instanceof Response) {
            return $validId;
        }
        $values = $this->tokenValues($this->request->getData());
        if ($values instanceof Response) {
            return $values;
        }

        try {
            $this->requireCrashPermission($validId, 'manage');
            $data = $service->createToken(
                $account,
                $validId,
                $values['token_type'],
                $values['use_policy'],
                $values['expires_at'],
            );
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashPermissionException $exception) {
            return $this->forbiddenProblem($exception->getMessage());
        } catch (InvalidCrashJoinException $exception) {
            return $this->validationProblem([[
                'field' => 'token',
                'code' => 'invalid',
                'message' => $exception->getMessage(),
            ]]);
        } catch (CrashMembershipConflictException $exception) {
            return $this->conflictProblem($exception->getMessage());
        }

        return $this->jsonResponse(201, ['data' => $data])
            ->withHeader(
                'Location',
                "/api/v1/crashes/{$validId}/join-tokens/{$data['id']}",
            );
    }

    /**
     * Revoke a join token.
     *
     * @param string $crashId Crash ID.
     * @param string $tokenId Token ID.
     * @return \Cake\Http\Response
     */
    public function tokenDelete(
        string $crashId,
        string $tokenId,
        CrashJoinService $service,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validCrashId = $this->routeId($crashId, 'crash_id');
        if ($validCrashId instanceof Response) {
            return $validCrashId;
        }
        $validTokenId = $this->routeId($tokenId, 'token_id');
        if ($validTokenId instanceof Response) {
            return $validTokenId;
        }

        try {
            $this->requireCrashPermission($validCrashId, 'manage');
            $service->revokeToken($account, $validCrashId, $validTokenId);
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashPermissionException $exception) {
            return $this->forbiddenProblem($exception->getMessage());
        }

        return $this->response
            ->withStatus(204)
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * Submit a public or token join request.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function requestAdd(
        string $crashId,
        CrashJoinService $service,
    ): Response {
        $this->Authorization->skipAuthorization();
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validId = $this->routeId($crashId, 'crash_id');
        if ($validId instanceof Response) {
            return $validId;
        }
        $values = $this->requestValues($this->request->getData());
        if ($values instanceof Response) {
            return $values;
        }

        try {
            $data = $service->requestJoin(
                $account,
                $validId,
                $values['method'],
                $values['token'],
            );
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (InvalidCrashJoinException $exception) {
            return $this->validationProblem([[
                'field' => 'token',
                'code' => 'invalid',
                'message' => $exception->getMessage(),
            ]]);
        } catch (CrashMembershipConflictException $exception) {
            return $this->conflictProblem($exception->getMessage());
        }

        return $this->jsonResponse(201, ['data' => $data])
            ->withHeader(
                'Location',
                "/api/v1/crashes/{$validId}/join-requests/{$data['id']}",
            );
    }

    /**
     * Submit a join request resolved from a join code.
     *
     * @return \Cake\Http\Response
     */
    public function codeRequestAdd(CrashJoinService $service): Response
    {
        $this->Authorization->skipAuthorization();
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $values = $this->requestValues($this->request->getData());
        if ($values instanceof Response) {
            return $values;
        }
        if ($values['method'] !== 'token' || $values['token'] === null) {
            return $this->validationProblem([[
                'field' => 'method',
                'code' => 'invalid',
                'message' => 'The method field shall be token for a join code.',
            ]]);
        }

        try {
            $data = $service->requestJoinByCode(
                $account,
                $values['token'],
            );
        } catch (InvalidCrashJoinException $exception) {
            return $this->validationProblem([[
                'field' => 'token',
                'code' => 'invalid',
                'message' => $exception->getMessage(),
            ]]);
        } catch (CrashMembershipConflictException $exception) {
            return $this->conflictProblem($exception->getMessage());
        }

        return $this->jsonResponse(201, ['data' => $data])
            ->withHeader(
                'Location',
                "/api/v1/crashes/{$data['crash_id']}/join-requests/{$data['id']}",
            );
    }

    /**
     * List requests for the current player.
     *
     * @return \Cake\Http\Response
     */
    public function accountRequestIndex(CrashJoinService $service): Response
    {
        $this->Authorization->skipAuthorization();
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }

        return $this->jsonResponse(200, [
            'data' => $service->accountRequests($account),
            'meta' => ['next_cursor' => null],
        ]);
    }

    /**
     * Cancel one pending request owned by the current player.
     *
     * @param string $requestId Request ID.
     * @return \Cake\Http\Response
     */
    public function accountRequestDelete(
        string $requestId,
        CrashJoinService $service,
    ): Response {
        $this->Authorization->skipAuthorization();
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validId = $this->routeId($requestId, 'request_id');
        if ($validId instanceof Response) {
            return $validId;
        }

        try {
            $service->cancelAccountRequest($account, $validId);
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
     * List requests for crash moderators.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function requestIndex(
        string $crashId,
        CrashJoinService $service,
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
            $this->requireCrashPermission($validId, 'manage');
            $data = $service->crashRequests($account, $validId);
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashPermissionException $exception) {
            return $this->forbiddenProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, [
            'data' => $data,
            'meta' => ['next_cursor' => null],
        ]);
    }

    /**
     * Read one request visible to its player or crash moderators.
     *
     * @param string $crashId Crash ID.
     * @param string $requestId Request ID.
     * @return \Cake\Http\Response
     */
    public function requestView(
        string $crashId,
        string $requestId,
        CrashJoinService $service,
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
        $validRequestId = $this->routeId($requestId, 'request_id');
        if ($validRequestId instanceof Response) {
            return $validRequestId;
        }

        try {
            $data = $service->request(
                $account,
                $validCrashId,
                $validRequestId,
            );
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashPermissionException $exception) {
            return $this->forbiddenProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, ['data' => $data]);
    }

    /**
     * Approve or reject a pending request.
     *
     * @param string $crashId Crash ID.
     * @param string $requestId Request ID.
     * @return \Cake\Http\Response
     */
    public function requestDecide(
        string $crashId,
        string $requestId,
        CrashJoinService $service,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $validCrashId = $this->routeId($crashId, 'crash_id');
        if ($validCrashId instanceof Response) {
            return $validCrashId;
        }
        $validRequestId = $this->routeId($requestId, 'request_id');
        if ($validRequestId instanceof Response) {
            return $validRequestId;
        }
        $values = $this->decisionValues($this->request->getData());
        if ($values instanceof Response) {
            return $values;
        }

        try {
            $this->requireCrashPermission($validCrashId, 'manage');
            $data = $service->decideRequest(
                $account,
                $validCrashId,
                $validRequestId,
                $values['status'],
            );
        } catch (CrashNotVisibleException $exception) {
            return $this->notFoundProblem($exception->getMessage());
        } catch (CrashPermissionException $exception) {
            return $this->forbiddenProblem($exception->getMessage());
        } catch (CrashMembershipConflictException $exception) {
            return $this->conflictProblem($exception->getMessage());
        }

        return $this->jsonResponse(200, ['data' => $data]);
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
     * Enforce a crash policy action at the HTTP boundary.
     *
     * @param int $crashId Crash ID.
     * @param string $action Policy action.
     * @return void
     */
    private function requireCrashPermission(
        int $crashId,
        string $action,
    ): void {
        /** @var \App\Model\Entity\Crash|null $crash */
        $crash = $this->fetchTable('Crashes')->find()
            ->where(['id' => $crashId])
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
        if ($this->Authorization->can($crash, $action)) {
            return;
        }
        throw new CrashPermissionException(
            'The current player shall be a crash owner or moderator.',
        );
    }

    /**
     * @param mixed $data Request data.
     * @return \Cake\Http\Response|array{
     *   link_enabled: bool,
     *   link_requires_approval: bool,
     *   public_join_enabled: bool,
     *   public_join_requires_approval: bool
     * }
     */
    private function settingValues(mixed $data): array|Response
    {
        $fields = [
            'link_enabled',
            'link_requires_approval',
            'public_join_enabled',
            'public_join_requires_approval',
        ];
        if (
            !is_array($data)
            || array_is_list($data)
            || !$this->hasFields($data, $fields)
        ) {
            return $this->invalidObjectProblem($fields);
        }
        $errors = [];
        foreach ($fields as $field) {
            if (!is_bool($data[$field])) {
                $errors[] = [
                    'field' => $field,
                    'code' => 'invalid',
                    'message' => "The {$field} field shall be boolean.",
                ];
            }
        }
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }

        return $data;
    }

    /**
     * @param mixed $data Request data.
     * @return \Cake\Http\Response|array{
     *   token_type: string,
     *   use_policy: string,
     *   expires_at: \Cake\Chronos\Chronos|null
     * }
     */
    private function tokenValues(mixed $data): array|Response
    {
        if (!is_array($data) || array_is_list($data)) {
            return $this->invalidObjectProblem([
                'token_type',
                'use_policy',
                'expires_at',
            ]);
        }
        $errors = [];
        foreach (array_keys($data) as $field) {
            if (!in_array($field, ['token_type', 'use_policy', 'expires_at'], true)) {
                $errors[] = [
                    'field' => (string)$field,
                    'code' => 'not_allowed',
                    'message' => 'The request contains an unsupported token field.',
                ];
            }
        }
        $tokenType = $data['token_type'] ?? null;
        if (!is_string($tokenType) || !in_array($tokenType, ['link', 'code'], true)) {
            $errors[] = [
                'field' => 'token_type',
                'code' => 'invalid',
                'message' => 'The token_type field shall be link or code.',
            ];
        }
        $usePolicy = $data['use_policy'] ?? null;
        if (
            !is_string($usePolicy)
            || !in_array(
                $usePolicy,
                ['one-use', 'time-limited', 'permanent'],
                true,
            )
        ) {
            $errors[] = [
                'field' => 'use_policy',
                'code' => 'invalid',
                'message' => 'The use_policy field is invalid.',
            ];
        }
        $expiresAt = null;
        if (array_key_exists('expires_at', $data)) {
            $submittedExpiry = $data['expires_at'];
            if (
                !is_string($submittedExpiry)
                || preg_match(
                    '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?'
                    . '(?:Z|[+-]\d{2}:\d{2})\z/',
                    $submittedExpiry,
                ) !== 1
            ) {
                $errors[] = [
                    'field' => 'expires_at',
                    'code' => 'invalid',
                    'message' => 'The expires_at field shall be an RFC 3339 date-time.',
                ];
            } else {
                try {
                    $expiresAt = Chronos::parse($submittedExpiry)->setTimezone('UTC');
                } catch (DateMalformedStringException) {
                    $errors[] = [
                        'field' => 'expires_at',
                        'code' => 'invalid',
                        'message' => 'The expires_at field is not a valid date-time.',
                    ];
                }
            }
        }
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }
        if ($usePolicy === 'time-limited' && !array_key_exists('expires_at', $data)) {
            return $this->validationProblem([[
                'field' => 'expires_at',
                'code' => 'required',
                'message' => 'A time-limited token requires an expiry.',
            ]]);
        }
        if ($usePolicy !== 'time-limited' && array_key_exists('expires_at', $data)) {
            return $this->validationProblem([[
                'field' => 'expires_at',
                'code' => 'not_allowed',
                'message' => 'Only a time-limited token may have an expiry.',
            ]]);
        }

        return [
            'token_type' => $tokenType,
            'use_policy' => $usePolicy,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * @param mixed $data Request data.
     * @return \Cake\Http\Response|array{method: string, token: string|null}
     */
    private function requestValues(mixed $data): array|Response
    {
        if (!is_array($data) || array_is_list($data)) {
            return $this->invalidObjectProblem(['method', 'token']);
        }
        $method = $data['method'] ?? null;
        if ($method === 'public') {
            if (!$this->hasFields($data, ['method'])) {
                return $this->invalidObjectProblem(['method']);
            }

            return ['method' => 'public', 'token' => null];
        }
        if ($method === 'token') {
            if (
                !$this->hasFields($data, ['method', 'token'])
                || !is_string($data['token'] ?? null)
                || $data['token'] === ''
                || mb_strlen($data['token']) > 255
            ) {
                return $this->validationProblem([[
                    'field' => 'token',
                    'code' => 'invalid',
                    'message' => 'The token field shall contain the join code.',
                ]]);
            }

            return ['method' => 'token', 'token' => $data['token']];
        }

        return $this->validationProblem([[
            'field' => 'method',
            'code' => 'invalid',
            'message' => 'The method field shall be public or token.',
        ]]);
    }

    /**
     * @param mixed $data Request data.
     * @return \Cake\Http\Response|array{status: string}
     */
    private function decisionValues(mixed $data): array|Response
    {
        if (
            !is_array($data)
            || array_is_list($data)
            || array_keys($data) !== ['status']
            || !is_string($data['status'] ?? null)
            || !in_array($data['status'], ['approved', 'rejected'], true)
        ) {
            return $this->validationProblem([[
                'field' => 'status',
                'code' => 'invalid',
                'message' => 'The status field shall be approved or rejected.',
            ]]);
        }

        return ['status' => $data['status']];
    }

    /**
     * @param array<string, mixed> $data Request data.
     * @param list<string> $fields Expected fields.
     * @return bool
     */
    private function hasFields(array $data, array $fields): bool
    {
        $keys = array_keys($data);
        sort($keys);
        sort($fields);

        return $keys === $fields;
    }

    /**
     * @param list<string> $fields Expected fields.
     * @return \Cake\Http\Response
     */
    private function invalidObjectProblem(array $fields): Response
    {
        return $this->validationProblem([[
            'field' => 'request',
            'code' => 'invalid',
            'message' => 'The request shall contain only: '
                . implode(', ', $fields) . '.',
        ]]);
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
