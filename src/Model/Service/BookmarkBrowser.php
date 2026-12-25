<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Deposit;
use App\Model\Exception\InvalidBookmarkCursorException;
use Cake\Chronos\Chronos;
use Cake\Database\Expression\QueryExpression;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;
use DateTimeInterface;
use JsonException;
use LogicException;

/**
 * Finds bookmarks that the current account may browse.
 *
 * The browser owns filter composition, grouping, cursor paging, and access
 * scope. It does not mutate source or crash bookmarks.
 */
final class BookmarkBrowser
{
    /**
     * Build the authenticated account overview.
     *
     * @param \App\Model\Entity\Account $account Authorized account.
     * @return array{
     *     bookmark_count: int,
     *     system_count: int,
     *     crash_count: int,
     *     latest_received_at: string|null,
     *     plugin_key_active: bool,
     *     pending_deposit_count?: int,
     *     recent_bookmarks: list<array<string, bool|float|int|string|null>>
     * }
     */
    public function overview(Account $account): array
    {
        /** @var \App\Model\Table\DepositsTable $deposits */
        $deposits = TableRegistry::getTableLocator()->get('Deposits');
        $accountId = (int)$account->id;
        $bookmarkCount = $deposits
            ->find('browser', account_id: $accountId)
            ->count();
        $systems = $deposits
            ->find('browser', account_id: $accountId)
            ->innerJoinWith('Bodies.Systems')
            ->select(['Systems.system_address', 'Systems.name'])
            ->groupBy(['Systems.system_address', 'Systems.name'])
            ->disableHydration()
            ->all()
            ->count();
        /** @var \App\Model\Table\CrashMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('CrashMemberships');
        $crashCount = $memberships->find()
            ->innerJoinWith('Crashes')
            ->where(['CrashMemberships.account_id' => $accountId])
            ->count();
        $recent = $deposits
            ->find('browser', account_id: $accountId)
            ->contain(['Bodies' => ['Systems']])
            ->orderBy([
                'Deposits.received_at' => 'DESC',
                'Deposits.id' => 'DESC',
            ])
            ->limit(5)
            ->all()
            ->toList();
        $recentBookmarks = array_values(array_map(
            $this->bookmarkData(...),
            $recent,
        ));

        /** @var \App\Model\Table\PendingSourceDepositsTable $pending */
        $pending = TableRegistry::getTableLocator()
            ->get('PendingSourceDeposits');
        $pendingDepositCount = $pending->find()
            ->where(['account_id' => $accountId])
            ->count();
        $overview = [
            'bookmark_count' => $bookmarkCount,
            'system_count' => $systems,
            'crash_count' => $crashCount,
            'latest_received_at' => $recentBookmarks[0]['received_at'] ?? null,
            'plugin_key_active' => $account->plugin_key_digest !== null,
            'plugin_downloads_enabled' => (bool)$account->plugin_downloads_enabled,
            'recent_bookmarks' => $recentBookmarks,
        ];
        if ($pendingDepositCount > 0) {
            $overview['pending_deposit_count'] = $pendingDepositCount;
        }

        return $overview;
    }

    /**
     * Read one account-scoped page of bookmarks.
     *
     * @param \App\Model\Entity\Account $account Authorized account.
     * @param string|null $cursor Opaque cursor from the previous page.
     * @param int $limit Maximum number of records.
     * @param array{
     *     scope?: string,
     *     crash_id?: int,
     *     system_address?: int,
     *     system_name?: string,
     *     body_id?: int,
     *     body_record_id?: int,
     *     location_key?: int,
     *     commodity?: string,
     *     density?: string,
     *     amount?: string,
     *     rigs?: int
     * } $filters Browser filters.
     * @return array{
     *     data: list<array<string, bool|float|int|string|null>>,
     *     next_cursor: string|null,
     *     total_count: int
     * }
     * @throws \App\Model\Exception\InvalidBookmarkCursorException
     */
    public function page(
        Account $account,
        ?string $cursor,
        int $limit,
        array $filters = [],
    ): array {
        $afterId = $cursor === null ? 0 : $this->decodeCursor($cursor);

        /** @var \App\Model\Table\DepositsTable $deposits */
        $deposits = TableRegistry::getTableLocator()->get('Deposits');
        $finderOptions = $filters + ['account_id' => (int)$account->id];
        $page = $deposits->find('browser', ...$finderOptions)
            ->contain(['Bodies' => ['Systems']])
            ->where([
                'Deposits.id >' => $afterId,
            ])
            ->orderBy(['Deposits.id' => 'ASC'])
            ->limit($limit + 1)
            ->all()
            ->toList();

        $hasMore = count($page) > $limit;
        if ($hasMore) {
            array_pop($page);
        }

        $last = end($page);

        return [
            'data' => array_values(array_map($this->bookmarkData(...), $page)),
            'next_cursor' => $hasMore && $last instanceof Deposit
                ? $this->encodeCursor((int)$last->id)
                : null,
            'total_count' => $deposits
                ->find('browser', ...$finderOptions)
                ->count(),
        ];
    }

    /**
     * Read one bookmark visible to an account.
     *
     * @param \App\Model\Entity\Account $account Authorized account.
     * @param int $depositId Stable deposit ID.
     * @return array<string, bool|float|int|string|null>|null
     */
    public function find(Account $account, int $depositId): ?array
    {
        /** @var \App\Model\Table\DepositsTable $deposits */
        $deposits = TableRegistry::getTableLocator()->get('Deposits');
        $deposit = $deposits->find('browser', account_id: (int)$account->id)
            ->contain(['Bodies' => ['Systems']])
            ->where([
                'Deposits.id' => $depositId,
            ])
            ->first();

        return $deposit === null ? null : $this->bookmarkData($deposit);
    }

    /**
     * Return the latest accessible bookmarks in one crash.
     *
     * @param \App\Model\Entity\Account $account Authorized account.
     * @param int $crashId Crash ID.
     * @param int $limit Maximum bookmark count.
     * @return list<array<string, bool|float|int|string|null>>
     */
    public function recentCrashBookmarks(
        Account $account,
        int $crashId,
        int $limit,
    ): array {
        $rows = $this->browserQuery($account, [
            'scope' => 'crash',
            'crash_id' => $crashId,
        ])
            ->contain(['Bodies' => ['Systems']])
            ->orderBy([
                'Deposits.received_at' => 'DESC',
                'Deposits.id' => 'DESC',
            ])
            ->limit($limit)
            ->all()
            ->toList();

        return array_values(array_map($this->bookmarkData(...), $rows));
    }

    /**
     * Read a cursor page of accessible systems.
     *
     * @param \App\Model\Entity\Account $account Authorized account.
     * @param string|null $cursor Opaque cursor from the previous page.
     * @param int $limit Maximum number of records.
     * @param array<string, int|string> $filters Browser filters.
     * @return array{
     *     data: list<array<string, int|string|null>>,
     *     next_cursor: string|null,
     *     total_count: int
     * }
     */
    public function systems(
        Account $account,
        ?string $cursor,
        int $limit,
        array $filters = [],
    ): array {
        $after = $cursor === null ? null : $this->decodeSystemCursor($cursor);
        $depositRows = $this->browserQuery($account, $filters)
            ->select([
                'system_address' => 'Systems.system_address',
                'system_name' => 'Systems.name',
                'body_id' => 'Bodies.id',
                'bookmark_count' => $this->browserQuery($account, $filters)
                    ->func()
                    ->count('Deposits.id'),
            ])
            ->groupBy([
                'Systems.system_address',
                'Systems.name',
                'Bodies.id',
            ])
            ->disableHydration()
            ->all()
            ->toArray();
        $rows = $this->mergeSystemRows(
            $depositRows,
            $this->privateSystemBodyRows($account, $filters),
        );
        $rows = array_values(array_filter(
            $rows,
            static function (array $row) use ($after): bool {
                if ($after === null) {
                    return true;
                }
                $nameOrder = strcasecmp(
                    (string)$row['system_name'],
                    $after['name'],
                );
                if ($nameOrder !== 0) {
                    return $nameOrder > 0;
                }
                if ($after['address'] === null) {
                    return false;
                }

                return (int)$row['system_address'] > $after['address'];
            },
        ));
        $totalCount = count($this->mergeSystemRows(
            $depositRows,
            $this->privateSystemBodyRows($account, $filters),
        ));
        $rows = array_slice($rows, 0, $limit + 1);
        $page = $this->pageRows($rows, $limit);
        $last = end($page);

        return [
            'data' => array_map(static fn(array $row): array => [
                'system_address' => $row['system_address'] === null
                    ? null
                    : (int)$row['system_address'],
                'system_name' => (string)$row['system_name'],
                'body_count' => (int)$row['body_count'],
                'bookmark_count' => (int)$row['bookmark_count'],
            ], $page),
            'next_cursor' => count($rows) > $limit && is_array($last)
                ? $this->encodeSummaryCursor([
                    'kind' => 'system',
                    'name' => (string)$last['system_name'],
                    'address' => $last['system_address'] === null
                        ? null
                        : (int)$last['system_address'],
                ])
                : null,
            'total_count' => $totalCount,
        ];
    }

    /**
     * Read all accessible bodies.
     *
     * @param \App\Model\Entity\Account $account Authorized account.
     * @param array<string, int|string> $filters Browser filters.
     * @return array{
     *     data: list<array<string, int|string|null>>,
     *     next_cursor: string|null,
     *     total_count: int
     * }
     */
    public function bodies(
        Account $account,
        array $filters = [],
    ): array {
        $queryFilters = $filters;
        $exactSystemName = null;
        if (
            !isset($queryFilters['system_address'])
            && isset($queryFilters['system_name'])
        ) {
            $exactSystemName = (string)$queryFilters['system_name'];
            unset($queryFilters['system_name']);
        }
        $query = $this->browserQuery($account, $queryFilters);
        if ($exactSystemName !== null) {
            $query->where(['Systems.name' => $exactSystemName]);
        }
        $depositRows = $query
            ->select([
                'body_record_id' => 'Bodies.id',
                'body_id' => 'Bodies.body_id',
                'body_name' => 'Bodies.body',
                'location_key' => 'Deposits.location',
                'bookmark_count' => $query->func()->count('Deposits.id'),
            ])
            ->groupBy([
                'Bodies.id',
                'Bodies.body_id',
                'Bodies.body',
                'Deposits.location',
            ])
            ->disableHydration()
            ->all()
            ->toArray();
        $materialRows = $this->privateBodyRows(
            $account,
            $queryFilters,
            $exactSystemName,
        );
        $rows = $this->mergeBodyRows($depositRows, $materialRows);
        usort(
            $rows,
            static function (array $left, array $right): int {
                $nameOrder = strnatcasecmp(
                    (string)$left['body_name'],
                    (string)$right['body_name'],
                );

                return $nameOrder !== 0
                    ? $nameOrder
                    : (int)$left['body_record_id']
                        <=> (int)$right['body_record_id'];
            },
        );

        return [
            'data' => array_map(static fn(array $row): array => [
                'body_record_id' => (int)$row['body_record_id'],
                'body_id' => $row['body_id'] === null ? null : (int)$row['body_id'],
                'body_name' => (string)$row['body_name'],
                'location_count' => (int)$row['location_count'],
                'bookmark_count' => (int)$row['bookmark_count'],
            ], $rows),
            'next_cursor' => null,
            'total_count' => count($rows),
        ];
    }

    /**
     * Read all accessible locations for one body.
     *
     * @param \App\Model\Entity\Account $account Authorized account.
     * @param int $bodyRecordId Internal body record ID.
     * @param array<string, int|string> $filters Browser filters.
     * @return array{
     *     data: list<array{
     *       location_key: int,
     *       bookmark_count: int,
     *       has_commodity_record: bool,
     *       materials: list<string>
     *     }>,
     *     next_cursor: string|null,
     *     total_count: int
     * }
     */
    public function locations(
        Account $account,
        int $bodyRecordId,
        array $filters = [],
    ): array {
        $query = $this->browserQuery(
            $account,
            $filters + ['body_record_id' => $bodyRecordId],
        );
        $depositRows = $query
            ->select([
                'location_key' => 'Deposits.location',
                'bookmark_count' => $query->func()->count('Deposits.id'),
            ])
            ->groupBy(['Deposits.location'])
            ->disableHydration()
            ->all()
            ->toArray();
        $materialQuery = $this->privateMaterialQuery(
            $account,
            $filters + ['body_record_id' => $bodyRecordId],
        );
        $materialRows = $materialQuery === null
            ? []
            : $materialQuery
                ->select([
                    'LocationMaterials.location_key',
                    'LocationMaterials.material_key',
                    'LocationMaterials.deleted',
                ])
                ->orderBy([
                    'LocationMaterials.location_key' => 'ASC',
                    'LocationMaterials.material_key' => 'ASC',
                ])
                ->disableHydration()
                ->all()
                ->toArray();
        $rows = [];
        foreach ($depositRows as $row) {
            $location = (int)$row['location_key'];
            $rows[$location] = [
                'location_key' => $location,
                'bookmark_count' => (int)$row['bookmark_count'],
                'has_commodity_record' => false,
                'materials' => [],
            ];
        }
        foreach ($materialRows as $row) {
            $location = (int)$row['location_key'];
            if (!isset($rows[$location])) {
                $rows[$location] = [
                    'location_key' => $location,
                    'bookmark_count' => 0,
                    'has_commodity_record' => false,
                    'materials' => [],
                ];
            }
            $rows[$location]['has_commodity_record'] = true;
            if (
                !$row['deleted']
                && is_string($row['material_key'])
            ) {
                $rows[$location]['materials'][] = $row['material_key'];
            }
        }
        ksort($rows, SORT_NUMERIC);

        return [
            'data' => array_values($rows),
            'next_cursor' => null,
            'total_count' => count($rows),
        ];
    }

    /**
     * @param array<string, int|string> $filters Browser filters.
     * @return bool
     */
    private function privateMaterialsAllowed(array $filters): bool
    {
        $scope = (string)($filters['scope'] ?? 'all');
        if (
            !in_array($scope, ['all', 'personal'], true)
            || isset($filters['crash_id'])
        ) {
            return false;
        }

        return !isset($filters['density'])
            && !isset($filters['amount'])
            && !isset($filters['rigs']);
    }

    /**
     * @param \App\Model\Entity\Account $account Account.
     * @param array<string, int|string> $filters Browser filters.
     * @return \Cake\ORM\Query\SelectQuery|null
     */
    private function privateMaterialQuery(
        Account $account,
        array $filters,
    ): ?SelectQuery {
        if (!$this->privateMaterialsAllowed($filters)) {
            return null;
        }
        /** @var \App\Model\Table\LocationMaterialsTable $materials */
        $materials = TableRegistry::getTableLocator()
            ->get('LocationMaterials');
        $query = $materials->find()
            ->contain(['Bodies' => ['Systems']])
            ->where([
                'LocationMaterials.account_id' => $account->id,
                'LocationMaterials.deleted' => 0,
            ]);
        if (isset($filters['body_record_id'])) {
            $query->where([
                'LocationMaterials.body_record_id' =>
                    $filters['body_record_id'],
            ]);
        }
        if (isset($filters['system_address'])) {
            $query->where([
                'Bodies.system_address' => $filters['system_address'],
            ]);
        }
        if (isset($filters['system_name'])) {
            $search = '%' . mb_strtolower(
                str_replace(
                    ['!', '%', '_'],
                    ['!!', '!%', '!_'],
                    (string)$filters['system_name'],
                ),
            ) . '%';
            $query->where(
                static function (
                    QueryExpression $expression,
                    SelectQuery $select,
                ) use ($search): QueryExpression {
                    $select->bind(':material_system_search', $search, 'string');

                    return $expression->add(
                        "LOWER(Systems.name) LIKE :material_system_search ESCAPE '!'",
                    );
                },
            );
        }
        if (isset($filters['body_id'])) {
            $query->where(['Bodies.body_id' => $filters['body_id']]);
        }
        if (isset($filters['location_key'])) {
            $query->where([
                'LocationMaterials.location_key' => $filters['location_key'],
            ]);
        }
        if (isset($filters['commodity'])) {
            $query->where([
                'LocationMaterials.material_key' => $filters['commodity'],
            ]);
        }

        return $query;
    }

    /**
     * @param \App\Model\Entity\Account $account Account.
     * @param array<string, int|string> $filters Browser filters.
     * @return list<array<string, int|string>>
     */
    private function privateSystemBodyRows(
        Account $account,
        array $filters,
    ): array {
        $query = $this->privateMaterialQuery($account, $filters);
        if ($query === null) {
            return [];
        }

        return $query
            ->select([
                'system_address' => 'Systems.system_address',
                'system_name' => 'Systems.name',
                'body_id' => 'Bodies.id',
            ])
            ->groupBy([
                'Systems.system_address',
                'Systems.name',
                'Bodies.id',
            ])
            ->disableHydration()
            ->all()
            ->toArray();
    }

    /**
     * @param list<array<string, int|string>> $depositRows Deposit summaries.
     * @param list<array<string, int|string>> $materialRows Material summaries.
     * @return list<array<string, int|string|null>>
     */
    private function mergeSystemRows(
        array $depositRows,
        array $materialRows,
    ): array {
        $systems = [];
        foreach ($depositRows as $row) {
            $key = (string)$row['system_address'] . ':' . $row['system_name'];
            $systems[$key] ??= [
                'system_address' => $row['system_address'],
                'system_name' => $row['system_name'],
                'body_ids' => [],
                'bookmark_count' => 0,
            ];
            $systems[$key]['body_ids'][(int)$row['body_id']] = true;
            $systems[$key]['bookmark_count'] += (int)$row['bookmark_count'];
        }
        foreach ($materialRows as $row) {
            $key = (string)$row['system_address'] . ':' . $row['system_name'];
            $systems[$key] ??= [
                'system_address' => $row['system_address'],
                'system_name' => $row['system_name'],
                'body_ids' => [],
                'bookmark_count' => 0,
            ];
            $systems[$key]['body_ids'][(int)$row['body_id']] = true;
        }
        $rows = array_values(array_map(
            static fn(array $system): array => [
                'system_address' => $system['system_address'],
                'system_name' => $system['system_name'],
                'body_count' => count($system['body_ids']),
                'bookmark_count' => $system['bookmark_count'],
            ],
            $systems,
        ));
        usort($rows, static function (
            array $left,
            array $right,
        ): int {
            $name = strcasecmp(
                (string)$left['system_name'],
                (string)$right['system_name'],
            );

            return $name !== 0
                ? $name
                : (int)$left['system_address']
                    <=> (int)$right['system_address'];
        });

        return $rows;
    }

    /**
     * @param \App\Model\Entity\Account $account Account.
     * @param array<string, int|string> $filters Browser filters.
     * @param string|null $exactSystemName Exact system name.
     * @return list<array<string, int|string>>
     */
    private function privateBodyRows(
        Account $account,
        array $filters,
        ?string $exactSystemName,
    ): array {
        $query = $this->privateMaterialQuery($account, $filters);
        if ($query === null) {
            return [];
        }
        if ($exactSystemName !== null) {
            $query->where(['Systems.name' => $exactSystemName]);
        }

        return $query
            ->select([
                'body_record_id' => 'Bodies.id',
                'body_id' => 'Bodies.body_id',
                'body_name' => 'Bodies.body',
                'location_key' => 'LocationMaterials.location_key',
            ])
            ->groupBy([
                'Bodies.id',
                'Bodies.body_id',
                'Bodies.body',
                'LocationMaterials.location_key',
            ])
            ->disableHydration()
            ->all()
            ->toArray();
    }

    /**
     * @param list<array<string, int|string>> $depositRows Deposit summaries.
     * @param list<array<string, int|string>> $materialRows Material locations.
     * @return list<array<string, int|string|null>>
     */
    private function mergeBodyRows(
        array $depositRows,
        array $materialRows,
    ): array {
        $bodies = [];
        foreach ($depositRows as $row) {
            $id = (int)$row['body_record_id'];
            $bodies[$id] ??= [
                'body_record_id' => $id,
                'body_id' => $row['body_id'],
                'body_name' => $row['body_name'],
                'bookmark_count' => 0,
                'location_keys' => [],
            ];
            $bodies[$id]['bookmark_count'] += (int)$row['bookmark_count'];
            $bodies[$id]['location_keys'][(int)$row['location_key']] = true;
        }
        foreach ($materialRows as $row) {
            $id = (int)$row['body_record_id'];
            $bodies[$id] ??= [
                'body_record_id' => $id,
                'body_id' => $row['body_id'],
                'body_name' => $row['body_name'],
                'bookmark_count' => 0,
                'location_keys' => [],
            ];
            $bodies[$id]['location_keys'][(int)$row['location_key']] =
                true;
        }
        foreach ($bodies as &$body) {
            $body['location_count'] = count($body['location_keys']);
            unset($body['location_keys']);
        }
        unset($body);

        return array_values($bodies);
    }

    /**
     * Read available values for browser filter controls.
     *
     * @param \App\Model\Entity\Account $account Authorized account.
     * @param array<string, int|string> $filters Browser filters.
     * @return array<string, list<int|string>>
     */
    public function facets(Account $account, array $filters = []): array
    {
        return [
            'commodities' => $this->facetValues(
                $account,
                $filters,
                'commodity',
                'Deposits.material',
            ),
            'densities' => $this->facetValues(
                $account,
                $filters,
                'density',
                'Deposits.density',
            ),
            'amounts' => $this->facetValues(
                $account,
                $filters,
                'amount',
                'Deposits.amount',
            ),
            'rigs' => array_map(
                intval(...),
                $this->facetValues(
                    $account,
                    $filters,
                    'rigs',
                    'Deposits.rigs',
                ),
            ),
        ];
    }

    /**
     * @param \App\Model\Entity\Deposit $deposit Source deposit.
     * @return array<string, bool|float|int|string|null>
     */
    private function bookmarkData(Deposit $deposit): array
    {
        $body = $deposit->get('body');
        if ($body === null) {
            throw new LogicException('The browser bookmark has no body.');
        }
        $system = $body->get('system_record');
        if ($system === null) {
            throw new LogicException('The browser bookmark has no system.');
        }

        return [
            'id' => (int)$deposit->id,
            'deposit_type' => $deposit->deposit_type,
            'crash_id' => $deposit->crash_id === null
                ? null
                : (int)$deposit->crash_id,
            'system_address' => (int)$system->system_address,
            'system_name' => $system->name,
            'body_id' => $body->body_id === null ? null : (int)$body->body_id,
            'body_record_id' => (int)$body->id,
            'body_name' => $body->body,
            'location_key' => (int)$deposit->location,
            'commander' => $deposit->commander,
            'latitude' => $deposit->latitude === null ? null : (float)$deposit->latitude,
            'longitude' => $deposit->longitude === null ? null : (float)$deposit->longitude,
            'heading' => $deposit->heading === null ? null : (float)$deposit->heading,
            'planet_radius' => $this->bodyRadius($body),
            'material' => $deposit->material,
            'rigs' => $deposit->rigs === null ? null : (int)$deposit->rigs,
            'amount' => $deposit->amount,
            'density' => $deposit->density,
            'terrain' => $deposit->terrain,
            'depleted' => $deposit->depleted === null ? null : (bool)$deposit->depleted,
            'depleted_at' => $this->date($deposit->depleted_at),
            'mined_again_at' => $this->date($deposit->mined_again_at),
            'marked_at' => $this->date($deposit->marked_at),
            'updated_at' => $this->date($deposit->updated_at),
            'received_at' => $this->date($deposit->received_at),
        ];
    }

    /**
     * @param \Cake\Chronos\Chronos|null $date Date value.
     * @return string|null
     */
    private function date(?Chronos $date): ?string
    {
        return $date?->format(DateTimeInterface::ATOM);
    }

    /**
     * @param mixed $body Body entity.
     * @return float|null
     */
    private function bodyRadius(mixed $body): ?float
    {
        $radius = $body->radius ?? null;

        return $radius === null ? null : (float)$radius;
    }

    /**
     * @param int $depositId Last returned deposit ID.
     * @return string
     */
    private function encodeCursor(int $depositId): string
    {
        $json = json_encode(
            ['version' => 1, 'id' => $depositId],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * @param array<string, int|string|null> $value Cursor payload.
     * @return string
     */
    private function encodeSummaryCursor(array $value): string
    {
        return $this->encodeCursorPayload(['version' => 2] + $value);
    }

    /**
     * @param string $cursor Encoded cursor.
     * @return int
     * @throws \App\Model\Exception\InvalidBookmarkCursorException
     */
    private function decodeCursor(string $cursor): int
    {
        if ($cursor === '' || preg_match('/\A[A-Za-z0-9_-]+\z/', $cursor) !== 1) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        $padding = (4 - strlen($cursor) % 4) % 4;
        $json = base64_decode(
            strtr($cursor, '-_', '+/') . str_repeat('=', $padding),
            true,
        );
        if ($json === false) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        try {
            $value = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        if (
            !is_array($value)
            || array_keys($value) !== ['version', 'id']
            || $value['version'] !== 1
            || !is_int($value['id'])
            || $value['id'] < 1
        ) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        return $value['id'];
    }

    /**
     * @param array<string, int|string|null> $value Cursor payload.
     * @return string
     */
    private function encodeCursorPayload(array $value): string
    {
        $json = json_encode(
            $value,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * @param string $cursor Encoded cursor.
     * @return array<string, int|string|null>
     */
    private function decodeSummaryCursor(string $cursor): array
    {
        if ($cursor === '' || preg_match('/\A[A-Za-z0-9_-]+\z/', $cursor) !== 1) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        $padding = (4 - strlen($cursor) % 4) % 4;
        $json = base64_decode(
            strtr($cursor, '-_', '+/') . str_repeat('=', $padding),
            true,
        );
        if ($json === false) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        try {
            $value = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        if (!is_array($value) || ($value['version'] ?? null) !== 2) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        return $value;
    }

    /**
     * @param string $cursor Encoded cursor.
     * @return array{name: string, address: int|null}
     */
    private function decodeSystemCursor(string $cursor): array
    {
        $value = $this->decodeSummaryCursor($cursor);
        if (
            array_keys($value) !== ['version', 'kind', 'name', 'address']
            || $value['kind'] !== 'system'
            || !is_string($value['name'])
            || (
                $value['address'] !== null
                && (!is_int($value['address']) || $value['address'] < 1)
            )
        ) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        return ['name' => $value['name'], 'address' => $value['address']];
    }

    /**
     * @param string $cursor Encoded cursor.
     * @return array{name: string, id: int}
     */
    private function decodeBodyCursor(string $cursor): array
    {
        $value = $this->decodeSummaryCursor($cursor);
        if (
            array_keys($value) !== ['version', 'kind', 'name', 'id']
            || $value['kind'] !== 'body'
            || !is_string($value['name'])
            || !is_int($value['id'])
            || $value['id'] < 1
        ) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        return ['name' => $value['name'], 'id' => $value['id']];
    }

    /**
     * @param string $cursor Encoded cursor.
     * @return int
     */
    private function decodeLocationCursor(string $cursor): int
    {
        $value = $this->decodeSummaryCursor($cursor);
        if (
            array_keys($value) !== ['version', 'kind', 'location']
            || $value['kind'] !== 'location'
            || !is_int($value['location'])
            || $value['location'] < 0
        ) {
            throw new InvalidBookmarkCursorException('The cursor is malformed.');
        }

        return $value['location'];
    }

    /**
     * @param \App\Model\Entity\Account $account Authorized account.
     * @param array<string, int|string> $filters Browser filters.
     * @return \Cake\ORM\Query\SelectQuery
     */
    private function browserQuery(Account $account, array $filters): SelectQuery
    {
        /** @var \App\Model\Table\DepositsTable $deposits */
        $deposits = TableRegistry::getTableLocator()->get('Deposits');
        $options = $filters + ['account_id' => (int)$account->id];

        return $deposits->find('browser', ...$options);
    }

    /**
     * @param list<array<string, mixed>> $rows Query rows.
     * @param int $limit Page size.
     * @return list<array<string, mixed>>
     */
    private function pageRows(array $rows, int $limit): array
    {
        return array_slice($rows, 0, $limit);
    }

    /**
     * @param \App\Model\Entity\Account $account Authorized account.
     * @param array<string, int|string> $filters Browser filters.
     * @param string $filterName Filter dimension to omit.
     * @param string $column Selected column.
     * @return list<int|string>
     */
    private function facetValues(
        Account $account,
        array $filters,
        string $filterName,
        string $column,
    ): array {
        unset($filters[$filterName]);
        $query = $this->browserQuery($account, $filters);
        $rows = $query
            ->select(['value' => $column])
            ->distinct()
            ->where([$column . ' IS NOT' => null])
            ->orderBy([$column => 'ASC'])
            ->disableHydration()
            ->all()
            ->toArray();

        return array_map(
            static fn(array $row): int|string => $row['value'],
            $rows,
        );
    }
}
