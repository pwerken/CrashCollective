<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Crash;
use App\Model\Entity\CrashJoinRequest;
use App\Model\Entity\CrashJoinToken;
use App\Model\Entity\CrashMembership;
use App\Model\Exception\CrashMembershipConflictException;
use App\Model\Exception\CrashNotVisibleException;
use App\Model\Exception\CrashPermissionException;
use App\Model\Exception\InvalidCrashJoinException;
use App\Model\Table\CrashMembershipsTable;
use Cake\Chronos\Chronos;
use Cake\Database\Expression\QueryExpression;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;
use Cake\Utility\Security;
use DateTimeInterface;

/**
 * Processes public, link, and code join requests.
 *
 * The service owns token validation, consumption, approval, and atomic
 * membership creation. Secret generation and token persistence stay modelled
 * as supporting operations.
 */
final class CrashJoinService
{
    private CrashMembershipsTable $memberships;

    /**
     * Resolve the membership table used by join workflows.
     */
    public function __construct()
    {
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()
            ->get('CrashMemberships');
        $this->memberships = $memberships;
    }

    /**
     * @param int $limit Page size.
     * @param string $query Name filter.
     * @param string $sort Sort field.
     * @param string $direction Sort direction.
     * @param array{sort: string, direction: string, value: int|string, id: int}|null $cursor Cursor.
     * @return array{
     *     data: list<array<string, mixed>>,
     *     next_cursor: string|null,
     *     total_count: int
     * }
     */
    public function publicCrashes(
        int $limit,
        string $query = '',
        string $sort = 'name',
        string $direction = 'asc',
        ?array $cursor = null,
    ): array {
        /** @var \App\Model\Table\CrashesTable $crashes */
        $crashes = TableRegistry::getTableLocator()->get('Crashes');
        $builder = $crashes->find()
            ->where(['is_public' => true]);
        if ($query !== '') {
            $search = '%' . mb_strtolower($this->escapeLike($query)) . '%';
            $builder->where(
                static function (
                    QueryExpression $expression,
                    SelectQuery $select,
                ) use ($search): QueryExpression {
                    $select->bind(':join_search', $search, 'string');

                    return $expression->add(
                        "LOWER(Crashes.name) LIKE :join_search ESCAPE '!'",
                    );
                },
            );
        }
        $totalCount = (clone $builder)->count();
        if ($cursor !== null) {
            if ($cursor['sort'] !== $sort || $cursor['direction'] !== $direction) {
                throw new InvalidCrashJoinException(
                    'The cursor does not match the requested sort.',
                );
            }
            $field = $sort === 'name' ? 'name' : 'created_at';
            $operator = $direction === 'asc' ? '>' : '<';
            $builder->where([
                'OR' => [
                    ["{$field} {$operator}" => $cursor['value']],
                    [
                        $field => $cursor['value'],
                        "id {$operator}" => $cursor['id'],
                    ],
                ],
            ]);
        }

        $column = $sort === 'name' ? 'Crashes.name' : 'Crashes.created_at';
        $ordering = strtoupper($direction);
        $rows = $builder
            ->orderBy([$column => $ordering, 'Crashes.id' => $ordering])
            ->limit($limit + 1)
            ->all()
            ->toArray();
        $page = array_slice($rows, 0, $limit);
        $last = end($page);
        $nextCursor = null;
        if (count($rows) > $limit && $last instanceof Crash) {
            $nextCursor = $this->encodeCursor([
                'sort' => $sort,
                'direction' => $direction,
                'value' => $sort === 'name'
                    ? (string)$last->name
                    : $last->created_at->format(DateTimeInterface::ATOM),
                'id' => (int)$last->id,
            ]);
        }

        return [
            'data' => array_map($this->publicCrashData(...), $page),
            'next_cursor' => $nextCursor,
            'total_count' => $totalCount,
        ];
    }

    /**
     * @param int $crashId Crash ID.
     * @return array<string, int|string|null>
     */
    public function publicCrash(int $crashId): array
    {
        /** @var \App\Model\Table\CrashesTable $crashes */
        $crashes = TableRegistry::getTableLocator()->get('Crashes');
        /** @var \App\Model\Entity\Crash|null $crash */
        $crash = $crashes->find()
            ->where(['id' => $crashId, 'is_public' => true])
            ->first();
        if ($crash === null) {
            throw new CrashNotVisibleException(
                'The crash is not publicly discoverable.',
            );
        }

        return $this->publicCrashData($crash);
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @return array<string, bool>
     */
    public function settings(Account $account, int $crashId): array
    {
        $this->requireModerator($account, $crashId);
        /** @var \App\Model\Table\CrashesTable $crashes */
        $crashes = TableRegistry::getTableLocator()->get('Crashes');
        /** @var \App\Model\Table\CrashJoinSettingsTable $settings */
        $settings = TableRegistry::getTableLocator()->get('CrashJoinSettings');
        /** @var \App\Model\Entity\Crash|null $crash */
        $crash = $crashes->find()
            ->where(['id' => $crashId])
            ->first();
        if ($crash === null) {
            throw new CrashNotVisibleException(
                'The crash does not exist or is not visible to this account.',
            );
        }
        $setting = $settings->find()
            ->where(['crash_id' => $crashId])
            ->first();

        return [
            'link_enabled' => $setting === null
                ? false
                : (bool)$setting->link_enabled,
            'link_requires_approval' => $setting === null
                ? true
                : (bool)$setting->link_requires_approval,
            'public_join_enabled' => (bool)$crash->is_public,
            'public_join_requires_approval' => $setting === null
                ? true
                : (bool)$setting->public_join_requires_approval,
        ];
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @param array{
     *   link_enabled: bool,
     *   link_requires_approval: bool,
     *   public_join_enabled: bool,
     *   public_join_requires_approval: bool
     * } $values Join values.
     * @return array<string, bool>
     */
    public function replaceSettings(
        Account $account,
        int $crashId,
        array $values,
    ): array {
        /** @var \App\Model\Table\CrashesTable $crashes */
        $crashes = TableRegistry::getTableLocator()->get('Crashes');
        /** @var \App\Model\Table\CrashJoinSettingsTable $settings */
        $settings = TableRegistry::getTableLocator()->get('CrashJoinSettings');

        return $crashes->getConnection()->transactional(
            function () use ($account, $crashId, $values, $crashes, $settings): array {
                $this->requireModerator($account, $crashId);
                /** @var \App\Model\Entity\Crash|null $crash */
                $crash = $crashes->find()
                    ->where(['id' => $crashId])
                    ->first();
                if ($crash === null) {
                    throw new CrashNotVisibleException(
                        'The crash does not exist or is not visible to this account.',
                    );
                }
                $crashes->patchEntity($crash, [
                    'is_public' => $values['public_join_enabled'],
                ], ['fields' => ['is_public']]);
                $crashes->saveOrFail($crash);

                $setting = $settings->find()
                    ->where(['crash_id' => $crashId])
                    ->first();
                if ($setting === null) {
                    $setting = $settings->newEntity([
                        'crash_id' => $crashId,
                        'link_enabled' => $values['link_enabled'],
                        'link_requires_approval' =>
                            $values['link_requires_approval'],
                        'public_join_requires_approval' =>
                            $values['public_join_requires_approval'],
                    ]);
                } else {
                    $settings->patchEntity($setting, [
                        'link_enabled' => $values['link_enabled'],
                        'link_requires_approval' =>
                            $values['link_requires_approval'],
                        'public_join_requires_approval' =>
                            $values['public_join_requires_approval'],
                    ]);
                }
                $settings->saveOrFail($setting);

                return $values;
            },
        );
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @return list<array<string, mixed>>
     */
    public function tokens(Account $account, int $crashId): array
    {
        $this->requireModerator($account, $crashId);
        /** @var \App\Model\Table\CrashJoinTokensTable $tokens */
        $tokens = TableRegistry::getTableLocator()->get('CrashJoinTokens');
        $rows = $tokens->find()
            ->where(['crash_id' => $crashId])
            ->orderBy(['id' => 'ASC'])
            ->all();

        return array_map(
            $this->tokenData(...),
            $rows->toArray(),
        );
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @param string $tokenType Token type.
     * @param string $usePolicy Use policy.
     * @param \Cake\Chronos\Chronos|null $expiresAt Expiry.
     * @return array<string, mixed>
     */
    public function createToken(
        Account $account,
        int $crashId,
        string $tokenType,
        string $usePolicy,
        ?Chronos $expiresAt,
    ): array {
        /** @var \App\Model\Table\CrashJoinSettingsTable $settings */
        $settings = TableRegistry::getTableLocator()->get('CrashJoinSettings');
        $this->requireModerator($account, $crashId);
        $setting = $settings->find()
            ->where(['crash_id' => $crashId])
            ->first();
        if ($setting === null || !$setting->link_enabled) {
            throw new CrashMembershipConflictException(
                'Join links and codes shall be enabled before a token is created.',
            );
        }
        if ($usePolicy === 'time-limited' && $expiresAt === null) {
            throw new InvalidCrashJoinException(
                'A time-limited token requires an expiry.',
            );
        }
        if (
            $expiresAt !== null
            && ($usePolicy !== 'time-limited'
                || $expiresAt->getTimestamp() <= Chronos::now()->getTimestamp())
        ) {
            throw new InvalidCrashJoinException(
                'The token expiry shall be in the future and apply only to a time-limited token.',
            );
        }

        /** @var \App\Model\Table\CrashJoinTokensTable $tokens */
        $tokens = TableRegistry::getTableLocator()->get('CrashJoinTokens');
        $secret = 'ccj_' . Security::randomString(48);
        $token = $tokens->newEntity([
            'crash_id' => $crashId,
            'token_type' => $tokenType,
            'token_digest' => hash('sha256', $secret),
            'created_by' => $account->id,
            'use_policy' => $usePolicy,
            'expires_at' => $expiresAt,
        ]);
        $saved = $tokens->saveOrFail($token);
        $data = $this->tokenData($saved);
        $data['token'] = $secret;

        return $data;
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @param int $tokenId Token ID.
     * @return void
     */
    public function revokeToken(
        Account $account,
        int $crashId,
        int $tokenId,
    ): void {
        $this->requireModerator($account, $crashId);
        /** @var \App\Model\Table\CrashJoinTokensTable $tokens */
        $tokens = TableRegistry::getTableLocator()->get('CrashJoinTokens');
        /** @var \App\Model\Entity\CrashJoinToken|null $token */
        $token = $tokens->find()
            ->where(['id' => $tokenId, 'crash_id' => $crashId])
            ->first();
        if ($token === null) {
            throw new CrashNotVisibleException('The join token does not exist.');
        }
        $tokens->deleteOrFail($token);
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @param string $method Public or token method.
     * @param string|null $secret Submitted token.
     * @return array<string, mixed>
     */
    public function requestJoin(
        Account $account,
        int $crashId,
        string $method,
        ?string $secret,
    ): array {
        if (
            !is_string($account->commander_display_name)
            || trim($account->commander_display_name) === ''
        ) {
            throw new CrashMembershipConflictException(
                'Set a commander display name before joining a crash.',
            );
        }

        /** @var \App\Model\Table\CrashJoinRequestsTable $requests */
        $requests = TableRegistry::getTableLocator()->get('CrashJoinRequests');

        return $requests->getConnection()->transactional(
            function () use (
                $account,
                $crashId,
                $method,
                $secret,
                $requests,
            ): array {
                if (
                    $this->hasMembership(
                        $crashId,
                        (int)$account->id,
                    )
                ) {
                    throw new CrashMembershipConflictException(
                        'The player is already a crash member.',
                    );
                }
                if (
                    $requests->exists([
                    'crash_id' => $crashId,
                    'account_id' => $account->id,
                    'status' => 'pending',
                    ])
                ) {
                    throw new CrashMembershipConflictException(
                        'The player already has a pending join request.',
                    );
                }

                [$joinMethod, $requiresApproval, $token] =
                    $this->joinMethod(
                        $crashId,
                        $method,
                        $secret,
                    );
                $now = Chronos::now();
                $request = $requests->newEntity([
                    'crash_id' => $crashId,
                    'account_id' => $account->id,
                    'join_method' => $joinMethod,
                    'join_token_id' => $token?->id,
                    'status' => $requiresApproval ? 'pending' : 'approved',
                    'requested_at' => $now,
                    'decided_at' => $requiresApproval ? null : $now,
                    'decided_by' => null,
                ]);
                $saved = $requests->saveOrFail($request);
                if (!$requiresApproval) {
                    $this->createMembership(
                        $crashId,
                        (int)$account->id,
                    );
                }
                if ($token !== null && $token->use_policy === 'one-use') {
                    /** @var \App\Model\Table\CrashJoinTokensTable $tokens */
                    $tokens = TableRegistry::getTableLocator()
                        ->get('CrashJoinTokens');
                    $deleted = $tokens->deleteAll([
                        'id' => $token->id,
                        'token_digest' => $token->token_digest,
                    ]);
                    if ($deleted !== 1) {
                        throw new CrashMembershipConflictException(
                            'The one-use join token was already consumed.',
                        );
                    }
                }

                return $this->requestData($saved);
            },
        );
    }

    /**
     * Resolve a join code to its crash, then submit the join request.
     *
     * @param \App\Model\Entity\Account $account Current account.
     * @param string $code Join code.
     * @return array<string, mixed>
     */
    public function requestJoinByCode(Account $account, string $code): array
    {
        /** @var \App\Model\Table\CrashJoinTokensTable $tokens */
        $tokens = TableRegistry::getTableLocator()->get('CrashJoinTokens');
        /** @var \App\Model\Entity\CrashJoinToken|null $token */
        $token = $tokens->find()
            ->select(['crash_id'])
            ->where(['token_digest' => hash('sha256', $code)])
            ->first();
        if ($token === null) {
            throw new InvalidCrashJoinException(
                'The join code is invalid or expired.',
            );
        }

        return $this->requestJoin(
            $account,
            (int)$token->crash_id,
            'token',
            $code,
        );
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @return list<array<string, mixed>>
     */
    public function accountRequests(Account $account): array
    {
        /** @var \App\Model\Table\CrashJoinRequestsTable $requests */
        $requests = TableRegistry::getTableLocator()->get('CrashJoinRequests');
        $rows = $requests->find()
            ->where(['account_id' => $account->id])
            ->orderBy(['requested_at' => 'DESC', 'id' => 'DESC'])
            ->all();

        return array_map($this->requestData(...), $rows->toArray());
    }

    /**
     * Cancel one pending request owned by the current account.
     *
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $requestId Request ID.
     * @return void
     */
    public function cancelAccountRequest(Account $account, int $requestId): void
    {
        /** @var \App\Model\Table\CrashJoinRequestsTable $requests */
        $requests = TableRegistry::getTableLocator()->get('CrashJoinRequests');
        /** @var \App\Model\Entity\CrashJoinRequest|null $request */
        $request = $requests->find()
            ->where([
                'id' => $requestId,
                'account_id' => $account->id,
            ])
            ->first();
        if ($request === null) {
            throw new CrashNotVisibleException(
                'The join request does not exist or is not visible to this account.',
            );
        }
        if ($request->status !== 'pending') {
            throw new CrashMembershipConflictException(
                'Only a pending join request can be canceled.',
            );
        }

        $requests->deleteOrFail($request);
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @return list<array<string, mixed>>
     */
    public function crashRequests(Account $account, int $crashId): array
    {
        $this->requireModerator($account, $crashId);
        /** @var \App\Model\Table\CrashJoinRequestsTable $requests */
        $requests = TableRegistry::getTableLocator()->get('CrashJoinRequests');
        $rows = $requests->find()
            ->where(['crash_id' => $crashId])
            ->orderBy(['requested_at' => 'DESC', 'id' => 'DESC'])
            ->all();

        return array_map($this->requestData(...), $rows->toArray());
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @param int $requestId Request ID.
     * @return array<string, mixed>
     */
    public function request(
        Account $account,
        int $crashId,
        int $requestId,
    ): array {
        $request = $this->visibleRequest($account, $crashId, $requestId);

        return $this->requestData($request);
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @param int $requestId Request ID.
     * @param string $status Approved or rejected.
     * @return array<string, mixed>
     */
    public function decideRequest(
        Account $account,
        int $crashId,
        int $requestId,
        string $status,
    ): array {
        $this->requireModerator($account, $crashId);
        /** @var \App\Model\Table\CrashJoinRequestsTable $requests */
        $requests = TableRegistry::getTableLocator()->get('CrashJoinRequests');

        return $requests->getConnection()->transactional(
            function () use (
                $account,
                $crashId,
                $requestId,
                $status,
                $requests,
            ): array {
                /** @var \App\Model\Entity\CrashJoinRequest|null $request */
                $request = $requests->find()
                    ->where(['id' => $requestId, 'crash_id' => $crashId])
                    ->first();
                if ($request === null) {
                    throw new CrashNotVisibleException(
                        'The join request does not exist.',
                    );
                }
                if ($request->status !== 'pending') {
                    throw new CrashMembershipConflictException(
                        'The join request has already been decided.',
                    );
                }
                $now = Chronos::now();
                $requests->patchEntity($request, [
                    'status' => $status,
                    'decided_at' => $now,
                    'decided_by' => $account->id,
                ]);
                $saved = $requests->saveOrFail($request);
                if ($status === 'approved') {
                    if (
                        !$this->hasMembership(
                            $crashId,
                            (int)$request->account_id,
                        )
                    ) {
                        $this->createMembership(
                            $crashId,
                            (int)$request->account_id,
                        );
                    }
                }

                return $this->requestData($saved);
            },
        );
    }

    /**
     * @param string $cursor Encoded cursor.
     * @return array{sort: string, direction: string, value: int|string, id: int}
     */
    public function decodeCursor(string $cursor): array
    {
        if ($cursor === '' || preg_match('/\A[A-Za-z0-9_-]+\z/', $cursor) !== 1) {
            throw new InvalidCrashJoinException('The cursor is malformed.');
        }
        $padding = (4 - strlen($cursor) % 4) % 4;
        $decoded = base64_decode(
            strtr($cursor, '-_', '+/') . str_repeat('=', $padding),
            true,
        );
        if ($decoded === false) {
            throw new InvalidCrashJoinException('The cursor is malformed.');
        }
        $data = json_decode($decoded, true);
        if (
            !is_array($data)
            || ($data['version'] ?? null) !== 1
            || !in_array($data['sort'] ?? null, ['name', 'created_at'], true)
            || !in_array($data['direction'] ?? null, ['asc', 'desc'], true)
            || !is_int($data['id'] ?? null)
            || (!is_string($data['value'] ?? null))
        ) {
            throw new InvalidCrashJoinException('The cursor is malformed.');
        }

        return [
            'sort' => $data['sort'],
            'direction' => $data['direction'],
            'value' => $data['value'],
            'id' => $data['id'],
        ];
    }

    /**
     * @param int $crashId Crash ID.
     * @param string $method Submitted method.
     * @param string|null $secret Token secret.
     * @return array{0: string, 1: bool, 2: \App\Model\Entity\CrashJoinToken|null}
     */
    private function joinMethod(
        int $crashId,
        string $method,
        ?string $secret,
    ): array {
        /** @var \App\Model\Table\CrashesTable $crashes */
        $crashes = TableRegistry::getTableLocator()->get('Crashes');
        /** @var \App\Model\Table\CrashJoinSettingsTable $settings */
        $settings = TableRegistry::getTableLocator()->get('CrashJoinSettings');
        /** @var \App\Model\Entity\Crash|null $crash */
        $crash = $crashes->find()
            ->where(['id' => $crashId])
            ->first();
        if ($crash === null) {
            throw new CrashNotVisibleException(
                'The crash does not exist or is not visible to this account.',
            );
        }
        $setting = $settings->find()
            ->where(['crash_id' => $crashId])
            ->first();
        if ($method === 'public') {
            if (!$crash->is_public) {
                throw new CrashNotVisibleException(
                    'The crash is not publicly discoverable.',
                );
            }

            return [
                'public',
                $setting?->public_join_requires_approval ?? true,
                null,
            ];
        }
        if ($secret === null) {
            throw new InvalidCrashJoinException('A join token is required.');
        }
        if ($setting === null || !$setting->link_enabled) {
            throw new InvalidCrashJoinException(
                'Join links and codes are not enabled for this crash.',
            );
        }
        /** @var \App\Model\Table\CrashJoinTokensTable $tokens */
        $tokens = TableRegistry::getTableLocator()->get('CrashJoinTokens');
        /** @var \App\Model\Entity\CrashJoinToken|null $token */
        $token = $tokens->find()
            ->where([
                'crash_id' => $crashId,
                'token_digest' => hash('sha256', $secret),
            ])
            ->first();
        if (
            $token === null
            || ($token->use_policy === 'time-limited'
                && ($token->expires_at === null
                    || $token->expires_at->getTimestamp()
                        <= Chronos::now()->getTimestamp()))
        ) {
            throw new InvalidCrashJoinException(
                'The join token is invalid or expired.',
            );
        }

        return [
            (string)$token->token_type,
            (bool)$setting->link_requires_approval,
            $token,
        ];
    }

    /**
     * @param \App\Model\Entity\CrashJoinToken $token Token entity.
     * @return array<string, mixed>
     */
    private function tokenData(CrashJoinToken $token): array
    {
        return [
            'id' => (int)$token->id,
            'crash_id' => (int)$token->crash_id,
            'token_type' => $token->token_type,
            'use_policy' => $token->use_policy,
            'expires_at' => $token->expires_at?->format(DateTimeInterface::ATOM),
            'created_by' => (int)$token->created_by,
            'created_at' => $token->created_at->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param \App\Model\Entity\CrashJoinRequest $request Request entity.
     * @return array<string, mixed>
     */
    private function requestData(CrashJoinRequest $request): array
    {
        return [
            'id' => (int)$request->id,
            'crash_id' => (int)$request->crash_id,
            'account_id' => (int)$request->account_id,
            'method' => $request->join_method,
            'status' => $request->status,
            'requested_at' => $request->requested_at->format(
                DateTimeInterface::ATOM,
            ),
            'decided_at' => $request->decided_at?->format(
                DateTimeInterface::ATOM,
            ),
            'decided_by' => $request->decided_by === null
                ? null
                : (int)$request->decided_by,
        ];
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @param int $requestId Request ID.
     * @return \App\Model\Entity\CrashJoinRequest
     */
    private function visibleRequest(
        Account $account,
        int $crashId,
        int $requestId,
    ): CrashJoinRequest {
        /** @var \App\Model\Table\CrashJoinRequestsTable $requests */
        $requests = TableRegistry::getTableLocator()->get('CrashJoinRequests');
        /** @var \App\Model\Entity\CrashJoinRequest|null $request */
        $request = $requests->find()
            ->where(['id' => $requestId, 'crash_id' => $crashId])
            ->first();
        if ($request === null) {
            throw new CrashNotVisibleException('The join request does not exist.');
        }
        if ((int)$request->account_id === (int)$account->id) {
            return $request;
        }
        $this->requireModerator($account, $crashId);

        return $request;
    }

    /**
     * @param \App\Model\Entity\Account $account Current account.
     * @param int $crashId Crash ID.
     * @return \App\Model\Entity\CrashMembership
     */
    private function requireModerator(
        Account $account,
        int $crashId,
    ): CrashMembership {
        /** @var \App\Model\Entity\CrashMembership|null $membership */
        $membership = $this->memberships->find()
            ->where([
                'crash_id' => $crashId,
                'account_id' => $account->id,
            ])
            ->first();
        if ($membership === null) {
            throw new CrashNotVisibleException(
                'The crash does not exist or is not visible to this account.',
            );
        }
        if (!in_array($membership->role, ['owner', 'moderator'], true)) {
            throw new CrashPermissionException(
                'The current player shall be a crash owner or moderator.',
            );
        }

        return $membership;
    }

    /**
     * @param \App\Model\Entity\Crash $crash Crash entity.
     * @return array<string, int|string|null>
     */
    private function publicCrashData(Crash $crash): array
    {
        return [
            'id' => (int)$crash->id,
            'name' => $crash->name,
            'description' => $crash->description,
            'is_public' => (bool)$crash->is_public,
            'created_at' => $crash->created_at->format(
                DateTimeInterface::ATOM,
            ),
        ];
    }

    /**
     * @param int $crashId Crash ID.
     * @param int $accountId Account ID.
     * @return bool
     */
    private function hasMembership(
        int $crashId,
        int $accountId,
    ): bool {
        return $this->memberships->exists([
            'crash_id' => $crashId,
            'account_id' => $accountId,
        ]);
    }

    /**
     * @param int $crashId Crash ID.
     * @param int $accountId Account ID.
     * @return void
     */
    private function createMembership(
        int $crashId,
        int $accountId,
    ): void {
        $membership = $this->memberships->newEntity([
            'crash_id' => $crashId,
            'account_id' => $accountId,
            'role' => 'member',
        ]);
        $this->memberships->saveOrFail($membership);
        /** @var \App\Model\Entity\Account $joinedAccount */
        $joinedAccount = $this->memberships->Accounts->get($accountId);
        (new CrashBookmarkSynchronizer())
            ->synchronizeAccountCrash($joinedAccount, $crashId);
        (new CrashBookmarkAccessService())->publishCrashCopiesForMember(
            $accountId,
            $crashId,
        );
    }

    /**
     * @param array{sort: string, direction: string, value: string, id: int} $value Cursor.
     * @return string
     */
    private function encodeCursor(array $value): string
    {
        $json = json_encode(
            ['version' => 1] + $value,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * @param string $value Search value.
     * @return string
     */
    private function escapeLike(string $value): string
    {
        return str_replace(
            ['!', '%', '_'],
            ['!!', '!%', '!_'],
            $value,
        );
    }
}
