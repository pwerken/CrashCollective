<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Body;
use App\Model\Entity\LocationMaterial;
use App\Model\Entity\PendingLocationMaterial;
use App\Model\Exception\InvalidUploadException;
use App\Model\Table\LocationMaterialsTable;
use App\Model\Table\MaterialsTable;
use App\Model\Table\PendingLocationMaterialsTable;
use Cake\Chronos\Chronos;
use Cake\ORM\TableRegistry;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use LogicException;
use Throwable;

final class RhinoSpotterSeenMaterialService
{
    private const MAX_ROWS_PER_SET = 38;

    public const MAX_SETS_PER_REQUEST = 50;

    public const MAX_LOCATION = 50;

    private LocationMaterialsTable $materials;

    private PendingLocationMaterialsTable $pending;

    private MaterialsTable $catalogue;

    private SpanshJobQueue $spanshJobs;

    /**
     * Resolve material tables for upload validation and storage.
     */
    public function __construct()
    {
        $locator = TableRegistry::getTableLocator();
        /** @var \App\Model\Table\LocationMaterialsTable $materials */
        $materials = $locator->get('LocationMaterials');
        /** @var \App\Model\Table\PendingLocationMaterialsTable $pending */
        $pending = $locator->get('PendingLocationMaterials');
        /** @var \App\Model\Table\MaterialsTable $catalogue */
        $catalogue = $locator->get('Materials');
        $this->materials = $materials;
        $this->pending = $pending;
        $this->catalogue = $catalogue;
        $this->spanshJobs = new SpanshJobQueue();
    }

    /**
     * Replace private plugin-owned location sets from one RhinoSpotter batch.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @param list<mixed> $sets RhinoSpotter seen sets.
     * @return array{accepted: int, pending: int, skipped: int}
     */
    public function upload(Account $account, array $sets): array
    {
        $materialNames = $this->catalogue->names();
        $parsed = $this->parseBatch($sets, $materialNames);
        $result = ['accepted' => 0, 'pending' => 0, 'skipped' => 0];

        $this->materials->getConnection()->transactional(
            function () use ($account, $parsed, &$result): void {
                foreach ($parsed as $set) {
                    $this->lockAccountForMaterialWrite($account);
                    $body = $this->knownBody($set);
                    if ($body === null) {
                        if ($this->storePending($account, $set)) {
                            $result['pending']++;
                        } else {
                            $result['skipped']++;
                        }
                        continue;
                    }

                    if (
                        $body->location_count !== null
                        && $set['location'] > (int)$body->location_count
                    ) {
                        throw new InvalidUploadException(
                            $set['index'],
                            'The location exceeds the body location count.',
                        );
                    }
                    $latestPending = $this->latestPending($account, $set);
                    if (
                        $latestPending !== null
                        && $set['saved_at'] < $latestPending->saved_at
                    ) {
                        $result['skipped']++;
                        continue;
                    }
                    if (
                        $latestPending !== null
                        && $set['saved_at'] == $latestPending->saved_at
                        && $set['materials']
                            !== $this->pendingMaterials($latestPending)
                    ) {
                        throw new InvalidUploadException(
                            $set['index'],
                            'A different seen set has the same saved_at value.',
                        );
                    }
                    $changed = $this->replaceKnown($account, $body, $set);
                    $this->deletePendingThrough($account, $set);
                    if ($changed) {
                        $result['accepted']++;
                    } else {
                        $result['skipped']++;
                    }
                }
            },
        );

        return $result;
    }

    /**
     * Read a private seen-material page in RhinoSpotter wire format.
     *
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @param int $after Last seen revision.
     * @param int $limit Maximum compact rows.
     * @return array{
     *   seen: list<array<string, bool|int|string>>,
     *   seen_rev: int,
     *   seen_more: bool
     * }
     */
    public function page(Account $account, int $after, int $limit = 50): array
    {
        $loaded = $this->materials->find()
            ->contain(['Bodies' => ['Systems']])
            ->where([
                'LocationMaterials.account_id' => $account->id,
                'LocationMaterials.revision >' => $after,
            ])
            ->orderBy([
                'LocationMaterials.revision' => 'ASC',
                'LocationMaterials.id' => 'ASC',
            ])
            ->limit($limit + self::MAX_ROWS_PER_SET + 1)
            ->all()
            ->toList();
        $groups = [];
        foreach ($loaded as $row) {
            $groups[(int)$row->revision][] = $row;
        }
        $rows = [];
        $more = false;
        foreach ($groups as $group) {
            if (
                $rows !== []
                && count($rows) + count($group) > $limit
            ) {
                $more = true;
                break;
            }
            array_push($rows, ...$group);
        }
        if (count($loaded) > count($rows)) {
            $more = true;
        }
        $last = end($rows);
        $revision = $last instanceof LocationMaterial
            ? (int)$last->revision
            : $after;
        $seen = [];
        foreach ($rows as $row) {
            if ($row->material === null) {
                continue;
            }
            $body = $row->body;
            if (!$body instanceof Body || $body->system_record === null) {
                throw new LogicException(
                    'A location material has incomplete body identity.',
                );
            }
            $seen[] = [
                'system' => (string)$body->system_record->name,
                'body' => (string)$body->body,
                'location' => (int)$row->location_key,
                'material' => (string)$row->material,
                'seen_by' => $this->seenBy($account),
                'saved_at' => $row->saved_at->format(DateTimeInterface::ATOM),
                'deleted' => (bool)$row->deleted,
                'mine' => true,
                'rev' => (int)$row->revision,
            ];
        }

        return [
            'seen' => $seen,
            'seen_rev' => $revision,
            'seen_more' => $more,
        ];
    }

    /**
     * @param \App\Model\Entity\Account $account Authenticated account.
     * @return int
     */
    public function currentRevision(Account $account): int
    {
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');
        $stored = $accounts->find()
            ->select(['plugin_seen_revision'])
            ->where(['id' => $account->id])
            ->firstOrFail();

        return (int)$stored->plugin_seen_revision;
    }

    /**
     * Apply one pending version still owned by a Spansh job.
     *
     * @param \App\Model\Entity\PendingLocationMaterial $expected Claimed state.
     * @param int $processingJobId Claiming queue job.
     * @return bool True when the pending state was resolved.
     */
    public function promotePending(
        PendingLocationMaterial $expected,
        int $processingJobId,
    ): bool {
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');

        return $this->materials->getConnection()->transactional(
            function () use ($accounts, $expected, $processingJobId): bool {
                /** @var \App\Model\Entity\Account $account */
                $account = $accounts->get((int)$expected->account_id);
                $this->lockAccountForMaterialWrite($account);
                /** @var \App\Model\Entity\PendingLocationMaterial|null $pending */
                $pending = $this->pending->find()
                    ->where([
                        'id' => $expected->id,
                        'version' => $expected->version,
                        'status' => 'pending',
                        'processing_job_id' => $processingJobId,
                        'payload_snapshot' => $expected->payload_snapshot,
                        'saved_at IS' => $expected->saved_at,
                        'received_at IS' => $expected->received_at,
                        'claimed_at IS' => $expected->claimed_at,
                    ])
                    ->first();
                if ($pending === null) {
                    return false;
                }
                $newer = $this->latestPending($account, [
                    'system' => (string)$pending->system_name,
                    'body' => (string)$pending->body_name,
                    'location' => (int)$pending->location_key,
                ]);
                if (
                    $newer instanceof PendingLocationMaterial
                    && $newer->saved_at > $pending->saved_at
                ) {
                    $this->deletePendingVersion($pending, $processingJobId);

                    return true;
                }
                $body = $this->knownBody([
                    'system' => (string)$pending->system_name,
                    'body' => (string)$pending->body_name,
                    'location' => (int)$pending->location_key,
                ]);
                if ($body === null) {
                    throw new LogicException(
                        'The pending seen-material body was not stored.',
                    );
                }
                if (
                    $body->location_count !== null
                    && (int)$pending->location_key
                        > (int)$body->location_count
                ) {
                    throw new InvalidUploadException(
                        -1,
                        'The location exceeds the body location count.',
                    );
                }
                $set = [
                    'index' => -1,
                    'system' => (string)$pending->system_name,
                    'body' => (string)$pending->body_name,
                    'location' => (int)$pending->location_key,
                    'materials' => $this->pendingMaterials($pending),
                    'saved_at' => $pending->saved_at,
                ];
                $this->replaceKnown($account, $body, $set);
                $this->deletePendingVersion($pending, $processingJobId);

                return true;
            },
        );
    }

    /**
     * @param list<mixed> $sets Raw seen sets.
     * @param list<string> $materialNames Ordered catalogue names.
     * @return list<array{
     *   index: int,
     *   system: string,
     *   body: string,
     *   location: int,
     *   materials: list<string>,
     *   saved_at: \DateTimeImmutable
     * }>
     */
    private function parseBatch(array $sets, array $materialNames): array
    {
        if (count($sets) > self::MAX_SETS_PER_REQUEST) {
            throw new InvalidUploadException(
                -1,
                'A seen-material upload shall contain at most 50 sets.',
            );
        }

        $parsed = [];
        $identities = [];
        foreach ($sets as $index => $raw) {
            $set = $this->parseSet($raw, $index, $materialNames);
            $identity = $this->identity(
                $set['system'],
                $set['body'],
                $set['location'],
            );
            if (isset($identities[$identity])) {
                throw new InvalidUploadException(
                    $index,
                    'A system, body, and location shall occur only once.',
                );
            }
            $identities[$identity] = true;
            $parsed[] = $set;
        }

        return $parsed;
    }

    /**
     * @param mixed $raw Raw set.
     * @param int $index Set index.
     * @param list<string> $materialNames Ordered catalogue names.
     * @return array{
     *   index: int,
     *   system: string,
     *   body: string,
     *   location: int,
     *   materials: list<string>,
     *   saved_at: \DateTimeImmutable
     * }
     */
    private function parseSet(
        mixed $raw,
        int $index,
        array $materialNames,
    ): array {
        if (!is_array($raw) || array_is_list($raw)) {
            throw new InvalidUploadException(
                $index,
                'Each seen set shall be an object.',
            );
        }
        $fields = ['system', 'body', 'location', 'materials', 'saved_at'];
        if (array_diff(array_keys($raw), $fields) !== []) {
            throw new InvalidUploadException(
                $index,
                'A seen set contains an unsupported field.',
            );
        }
        foreach ($fields as $field) {
            if (!array_key_exists($field, $raw)) {
                throw new InvalidUploadException(
                    $index,
                    sprintf('The %s field shall be present.', $field),
                );
            }
        }
        $system = $this->name($raw['system'], $index, 'system');
        $body = $this->name($raw['body'], $index, 'body');
        $location = $raw['location'];
        if (
            !is_int($location)
            || $location < 1
            || $location > self::MAX_LOCATION
        ) {
            throw new InvalidUploadException(
                $index,
                'The location field shall be an integer from 1 to 50.',
            );
        }
        if (!is_array($raw['materials'])) {
            throw new InvalidUploadException(
                $index,
                'The materials field shall be an array.',
            );
        }
        $materials = $this->catalogue->validSelectionFromNames(
            $raw['materials'],
            $materialNames,
        );
        if ($materials === null) {
            throw new InvalidUploadException(
                $index,
                'The materials field contains an invalid or duplicate value.',
            );
        }

        return [
            'index' => $index,
            'system' => $system,
            'body' => $body,
            'location' => $location,
            'materials' => $materials,
            'saved_at' => $this->dateTime($raw['saved_at'], $index),
        ];
    }

    /**
     * @param array{
     *   system: string,
     *   body: string,
     *   location: int
     * } $set Set identity.
     * @return \App\Model\Entity\Body|null
     */
    private function knownBody(array $set): ?Body
    {
        /** @var \App\Model\Table\BodiesTable $bodies */
        $bodies = TableRegistry::getTableLocator()->get('Bodies');
        $matches = $bodies->find()
            ->contain(['Systems'])
            ->where([
                'Systems.name' => $set['system'],
                'Bodies.body' => $set['body'],
            ])
            ->limit(2)
            ->all()
            ->toList();

        return count($matches) === 1 ? $matches[0] : null;
    }

    /**
     * @param \App\Model\Entity\Account $account Account.
     * @param \App\Model\Entity\Body $body Resolved body.
     * @param array{
     *   index: int,
     *   system: string,
     *   body: string,
     *   location: int,
     *   materials: list<string>,
     *   saved_at: \DateTimeImmutable
     * } $set Incoming set.
     * @return bool True when the state changed.
     */
    private function replaceKnown(
        Account $account,
        Body $body,
        array $set,
    ): bool {
        $rows = $this->materials->find()
            ->where([
                'account_id' => $account->id,
                'body_record_id' => $body->id,
                'location_key' => $set['location'],
            ])
            ->all()
            ->toList();
        $active = array_values(array_filter(
            $rows,
            static fn(LocationMaterial $row): bool => !(bool)$row->deleted,
        ));
        $comparison = $this->compareActiveState($active, $set);
        if ($comparison !== true) {
            if ($comparison === false) {
                return false;
            }

            throw new InvalidUploadException(
                $set['index'],
                'A different seen set has the same saved_at value.',
            );
        }
        $revision = $this->nextRevision($account);
        $desired = $set['materials'] === []
            ? [LocationMaterialsTable::EMPTY_MATERIAL_KEY => null]
            : array_combine(
                $set['materials'],
                $set['materials'],
            );
        if ($desired === false) {
            throw new LogicException('The material set could not be indexed.');
        }
        $byKey = [];
        foreach ($rows as $row) {
            $byKey[(string)$row->material_key] = $row;
        }
        foreach ($byKey as $key => $row) {
            $isCurrent = array_key_exists($key, $desired);
            if (!$isCurrent && (bool)$row->deleted) {
                continue;
            }
            $this->materials->patchEntity($row, [
                'saved_at' => $set['saved_at'],
                'revision' => $revision,
                'deleted' => !$isCurrent,
            ], [
                'fields' => ['saved_at', 'revision', 'deleted'],
            ]);
            $this->materials->saveOrFail($row);
        }
        foreach ($desired as $key => $material) {
            if (isset($byKey[$key])) {
                continue;
            }
            $row = $this->materials->newEntity([
                'account_id' => $account->id,
                'body_record_id' => $body->id,
                'location_key' => $set['location'],
                'material_key' => $key,
                'material' => $material,
                'saved_at' => $set['saved_at'],
                'revision' => $revision,
                'deleted' => false,
            ]);
            $this->materials->saveOrFail($row);
        }

        return true;
    }

    /**
     * Compare an incoming set with the active rows.
     *
     * @param list<\App\Model\Entity\LocationMaterial> $active Active rows.
     * @param array{
     *   materials: list<string>,
     *   saved_at: \DateTimeImmutable
     * } $set Incoming set.
     * @return bool|null True for a newer state, false for stale/idempotent state, null for conflict.
     */
    private function compareActiveState(array $active, array $set): ?bool
    {
        if ($active === []) {
            return true;
        }
        $latest = $active[0]->saved_at;
        foreach ($active as $row) {
            if ($row->saved_at > $latest) {
                $latest = $row->saved_at;
            }
        }
        if ($set['saved_at'] < $latest) {
            return false;
        }
        $current = array_values(array_map(
            static fn(LocationMaterial $row): ?string => $row->material,
            $active,
        ));
        $current = array_values(array_filter(
            $current,
            static fn(?string $value): bool => $value !== null,
        ));
        sort($current, SORT_STRING);
        if ($set['saved_at'] > $latest) {
            return true;
        }
        if ($current === $set['materials']) {
            return false;
        }

        return null;
    }

    /**
     * @param \App\Model\Entity\Account $account Account.
     * @param array{
     *   index: int,
     *   system: string,
     *   body: string,
     *   location: int,
     *   materials: list<string>,
     *   saved_at: \DateTimeImmutable
     * } $set Pending set.
     * @return bool True when the pending state changed.
     */
    private function storePending(Account $account, array $set): bool
    {
        $existing = $this->latestPending($account, $set);
        if (
            $existing instanceof PendingLocationMaterial
            && $set['saved_at'] <= $existing->saved_at
        ) {
            if (
                $set['saved_at'] == $existing->saved_at
                && $set['materials'] !== $this->pendingMaterials($existing)
            ) {
                throw new InvalidUploadException(
                    $set['index'],
                    'A different seen set has the same saved_at value.',
                );
            }

            return false;
        }
        $values = [
            'account_id' => $account->id,
            'system_name' => $set['system'],
            'body_name' => $set['body'],
            'location_key' => $set['location'],
            'payload_snapshot' => json_encode(
                $this->wireSet($set),
                JSON_THROW_ON_ERROR,
            ),
            'saved_at' => $set['saved_at'],
            'status' => 'pending',
            'processing_job_id' => null,
            'claimed_at' => null,
            'version' => 1,
            'last_error' => null,
            'resolution_attempts' => 0,
            'received_at' => Chronos::now(),
        ];
        $pending = $this->pending->newEntity($values);
        $pending = $this->pending->saveOrFail($pending);
        $this->spanshJobs->pendingSystem($pending);

        return true;
    }

    /**
     * @param \App\Model\Entity\PendingLocationMaterial $pending Pending row.
     * @return list<string>
     */
    private function pendingMaterials(
        PendingLocationMaterial $pending,
    ): array {
        $payload = json_decode(
            (string)$pending->payload_snapshot,
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $materials = is_array($payload)
            ? ($payload['materials'] ?? null)
            : null;
        if (
            !is_array($materials)
            || !array_is_list($materials)
        ) {
            throw new LogicException(
                'A pending location material payload is invalid.',
            );
        }

        /** @var list<string> $materials */
        return $materials;
    }

    /**
     * @param \App\Model\Entity\Account $account Account.
     * @param array{
     *   system: string,
     *   body: string,
     *   location: int
     * } $set Set identity.
     * @return \App\Model\Entity\PendingLocationMaterial|null
     */
    private function latestPending(
        Account $account,
        array $set,
    ): ?PendingLocationMaterial {
        /** @var \App\Model\Entity\PendingLocationMaterial|null $pending */
        $pending = $this->pending->find()
            ->where([
                'account_id' => $account->id,
                'system_name' => $set['system'],
                'body_name' => $set['body'],
                'location_key' => $set['location'],
            ])
            ->orderBy([
                'saved_at' => 'DESC',
                'id' => 'DESC',
            ])
            ->first();

        return $pending;
    }

    /**
     * @param \App\Model\Entity\Account $account Account.
     * @param array{
     *   system: string,
     *   body: string,
     *   location: int,
     *   saved_at: \DateTimeImmutable
     * } $set Set identity and state time.
     * @return void
     */
    private function deletePendingThrough(
        Account $account,
        array $set,
    ): void {
        $this->pending->deleteAll([
            'account_id' => $account->id,
            'system_name' => $set['system'],
            'body_name' => $set['body'],
            'location_key' => $set['location'],
            'saved_at <=' => $set['saved_at'],
        ]);
    }

    /**
     * @param \App\Model\Entity\PendingLocationMaterial $pending Pending set.
     * @param int $processingJobId Claiming queue job.
     * @return void
     */
    private function deletePendingVersion(
        PendingLocationMaterial $pending,
        int $processingJobId,
    ): void {
        $deleted = $this->pending->deleteAll([
            'id' => $pending->id,
            'version' => $pending->version,
            'status' => 'pending',
            'processing_job_id' => $processingJobId,
            'payload_snapshot' => $pending->payload_snapshot,
            'saved_at IS' => $pending->saved_at,
            'received_at IS' => $pending->received_at,
            'claimed_at IS' => $pending->claimed_at,
        ]);
        if ($deleted !== 1) {
            throw new LogicException(
                'The pending seen-material set changed before promotion.',
            );
        }
    }

    /**
     * @param \App\Model\Entity\Account $account Account.
     * @return int
     */
    private function nextRevision(Account $account): int
    {
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');
        $expression = $accounts->selectQuery()
            ->expr('plugin_seen_revision + 1');
        $updated = $accounts->updateAll(
            ['plugin_seen_revision' => $expression],
            ['id' => $account->id],
        );
        if ($updated !== 1) {
            throw new LogicException(
                'The plugin seen-material account does not exist.',
            );
        }
        $stored = $accounts->find()
            ->select(['plugin_seen_revision'])
            ->where(['id' => $account->id])
            ->firstOrFail();

        return (int)$stored->plugin_seen_revision;
    }

    /**
     * @param array{
     *   system: string,
     *   body: string,
     *   location: int,
     *   materials: list<string>,
     *   saved_at: \DateTimeImmutable
     * } $set Wire set.
     * @return array<string, int|string|list<string>>
     */
    private function wireSet(array $set): array
    {
        return [
            'system' => $set['system'],
            'body' => $set['body'],
            'location' => $set['location'],
            'materials' => $set['materials'],
            'saved_at' => $set['saved_at']->format(DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param mixed $value Name.
     * @param int $index Set index.
     * @param string $field Field name.
     * @return string
     */
    private function name(mixed $value, int $index, string $field): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidUploadException(
                $index,
                sprintf('The %s field shall be a non-empty string.', $field),
            );
        }

        return trim($value);
    }

    /**
     * @param mixed $value Timestamp.
     * @param int $index Set index.
     * @return \DateTimeImmutable
     */
    private function dateTime(mixed $value, int $index): DateTimeImmutable
    {
        if (
            !is_string($value)
            || preg_match(
                '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z/',
                $value,
            ) !== 1
        ) {
            throw new InvalidUploadException(
                $index,
                'The saved_at field shall be an ISO 8601 timestamp.',
            );
        }
        try {
            $date = new DateTimeImmutable($value);
        } catch (Throwable) {
            throw new InvalidUploadException(
                $index,
                'The saved_at field shall be an ISO 8601 timestamp.',
            );
        }
        $errors = DateTimeImmutable::getLastErrors();
        if (
            is_array($errors)
            && (
                $errors['warning_count'] > 0
                || $errors['error_count'] > 0
            )
        ) {
            throw new InvalidUploadException(
                $index,
                'The saved_at field shall be a valid ISO 8601 timestamp.',
            );
        }
        if ($date->getOffset() !== 0) {
            throw new InvalidUploadException(
                $index,
                'The saved_at field shall use UTC.',
            );
        }

        return $date->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * Serialize material changes for one account before comparing state.
     *
     * @param \App\Model\Entity\Account $account Account.
     * @return void
     */
    private function lockAccountForMaterialWrite(Account $account): void
    {
        /** @var \App\Model\Table\AccountsTable $accounts */
        $accounts = TableRegistry::getTableLocator()->get('Accounts');
        $accounts->updateAll(
            ['updated_at' => Chronos::now()],
            ['id' => $account->id],
        );
    }

    /**
     * @param string $system System name.
     * @param string $body Body name.
     * @param int $location Location key.
     * @return string
     */
    private function identity(
        string $system,
        string $body,
        int $location,
    ): string {
        return json_encode(
            [$system, $body, $location],
            JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @param \App\Model\Entity\Account $account Account.
     * @return string
     */
    private function seenBy(Account $account): string
    {
        $name = trim((string)$account->commander_display_name);

        return $name === '' ? '@Team' : $name;
    }
}
