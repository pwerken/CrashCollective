<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Account;
use App\Model\Entity\Deposit;
use App\Model\Exception\InvalidBookmarkCursorException;
use Cake\Chronos\Chronos;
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
     *     location_key?: int,
     *     commodity?: string,
     *     density?: string,
     *     amount?: string,
     *     rigs?: int
     * } $filters Browser filters.
     * @return array{
     *     data: list<array<string, bool|float|int|string|null>>,
     *     next_cursor: string|null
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
            ->where([
                'Deposits.id' => $depositId,
            ])
            ->first();

        return $deposit === null ? null : $this->bookmarkData($deposit);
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

        return [
            'id' => (int)$deposit->id,
            'deposit_type' => $deposit->deposit_type,
            'system_address' => $body->system_address === null
                ? null
                : (int)$body->system_address,
            'system_name' => $body->system,
            'body_id' => $body->body_id === null ? null : (int)$body->body_id,
            'body_name' => $body->body,
            'location_key' => (int)$deposit->location,
            'commander' => $deposit->commander,
            'latitude' => $deposit->latitude === null ? null : (float)$deposit->latitude,
            'longitude' => $deposit->longitude === null ? null : (float)$deposit->longitude,
            'heading' => $deposit->heading === null ? null : (float)$deposit->heading,
            'planet_radius' => $deposit->planet_radius === null
                ? null
                : (float)$deposit->planet_radius,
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
}
