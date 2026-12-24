<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Exception\InvalidBookmarkCursorException;
use App\Model\Service\BookmarkBrowser;
use App\Model\Service\SourceBookmarkRemover;
use Cake\Http\Response;

/**
 * Handles the browser bookmark collection and resource routes.
 *
 * The controller translates HTTP data and responses. Browsing and access
 * workflows stay in model services.
 */
class BookmarksController extends AppController
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authorization->skipAuthorization();
    }

    /**
     * Return the latest bookmarks visible in one crash.
     *
     * @param string $crashId Crash ID.
     * @return \Cake\Http\Response
     */
    public function recentCrash(
        string $crashId,
        BookmarkBrowser $browser,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }
        if (preg_match('/\A[1-9][0-9]*\z/', $crashId) !== 1) {
            return $this->validationProblem([[
                'field' => 'crash_id',
                'code' => 'invalid',
                'message' => 'The crash ID shall be a positive integer.',
            ]]);
        }

        return $this->jsonResponse(200, [
            'data' => $browser->recentCrashBookmarks(
                $account,
                (int)$crashId,
                5,
            ),
        ]);
    }

    /**
     * Return the authenticated synchronization list.
     *
     * @return \Cake\Http\Response
     */
    public function index(BookmarkBrowser $browser): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }

        $errors = $this->paginationErrors();
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }

        $limit = $this->limit();
        $cursor = $this->request->getQuery('cursor');
        try {
            $page = $browser->page(
                $account,
                $cursor === null ? null : (string)$cursor,
                $limit,
                $this->filters(),
            );
        } catch (InvalidBookmarkCursorException $exception) {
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
     * Return systems that have accessible bookmarks matching the filters.
     *
     * @return \Cake\Http\Response
     */
    public function systems(BookmarkBrowser $browser): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }

        $errors = $this->paginationErrors([
            'limit',
            'cursor',
            'scope',
            'crash_id',
            'query',
            'commodity',
            'density',
            'amount',
            'rigs',
        ]);
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }

        $filters = $this->filters();
        $query = $this->request->getQuery('query');
        if (is_string($query) && $query !== '') {
            $filters['system_name'] = $query;
        }

        try {
            $page = $browser->systems(
                $account,
                $this->cursor(),
                $this->limit(),
                $filters,
            );
        } catch (InvalidBookmarkCursorException $exception) {
            return $this->cursorValidationProblem($exception);
        }

        return $this->collectionResponse($page);
    }

    /**
     * Return bodies that have accessible bookmarks matching the filters.
     *
     * @return \Cake\Http\Response
     */
    public function bodies(BookmarkBrowser $browser): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }

        $errors = $this->paginationErrors([
            'scope',
            'crash_id',
            'system_address',
            'system_name',
            'commodity',
            'density',
            'amount',
            'rigs',
        ]);
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }

        try {
            $page = $browser->bodies(
                $account,
                $this->filters(),
            );
        } catch (InvalidBookmarkCursorException $exception) {
            return $this->cursorValidationProblem($exception);
        }

        return $this->collectionResponse($page);
    }

    /**
     * Return bookmark locations for one accessible body.
     *
     * @param string $id Internal body record ID.
     * @return \Cake\Http\Response
     */
    public function locations(
        string $id,
        BookmarkBrowser $browser,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }

        if (preg_match('/\A[1-9][0-9]*\z/', $id) !== 1) {
            return $this->validationProblem([[
                'field' => 'body_id',
                'code' => 'invalid',
                'message' => 'The body ID shall be a positive integer.',
            ]]);
        }

        $errors = $this->paginationErrors([
            'scope',
            'crash_id',
            'commodity',
            'density',
            'amount',
            'rigs',
        ]);
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }

        try {
            $page = $browser->locations(
                $account,
                (int)$id,
                $this->filters(),
            );
        } catch (InvalidBookmarkCursorException $exception) {
            return $this->cursorValidationProblem($exception);
        }

        return $this->collectionResponse($page);
    }

    /**
     * Return compatible values for browser filter controls.
     *
     * @return \Cake\Http\Response
     */
    public function facets(BookmarkBrowser $browser): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }

        $errors = $this->paginationErrors([
            'scope',
            'crash_id',
            'system_address',
            'system_name',
            'body_id',
            'body_record_id',
            'location_key',
            'commodity',
            'density',
            'amount',
            'rigs',
        ]);
        if ($errors !== []) {
            return $this->validationProblem($errors);
        }

        return $this->jsonResponse(200, [
            'data' => $browser->facets(
                $account,
                $this->filters(),
            ),
        ]);
    }

    /**
     * Return one bookmark visible to the current account.
     *
     * @param string $id Stable deposit ID.
     * @return \Cake\Http\Response
     */
    public function view(
        string $id,
        BookmarkBrowser $browser,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }

        if (preg_match('/\A[1-9][0-9]*\z/', $id) !== 1) {
            return $this->validationProblem([[
                'field' => 'deposit_id',
                'code' => 'invalid',
                'message' => 'The deposit ID shall be a positive integer.',
            ]]);
        }

        $bookmark = $browser->find($account, (int)$id);
        if ($bookmark === null) {
            return $this->problemResponse(
                404,
                'https://crashcollective.invalid/problems/not-found',
                'Resource not found',
                'The bookmark does not exist or is not visible to this account.',
            );
        }
        $deposit = $this->fetchTable('Deposits')->get((int)$id);
        $this->Authorization->authorize($deposit, 'view');

        return $this->jsonResponse(200, ['data' => $bookmark]);
    }

    /**
     * Remove one source bookmark owned by the current account.
     *
     * @param string $id Stable deposit ID.
     * @return \Cake\Http\Response
     */
    public function delete(
        string $id,
        SourceBookmarkRemover $remover,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }

        if (preg_match('/\A[1-9][0-9]*\z/', $id) !== 1) {
            return $this->validationProblem([[
                'field' => 'deposit_id',
                'code' => 'invalid',
                'message' => 'The deposit ID shall be a positive integer.',
            ]]);
        }

        $deposit = $this->fetchTable('Deposits')->find()
            ->where([
                'id' => $id,
                'deposit_type' => 'source',
                'account_id' => $account->id,
            ])
            ->first();
        if (
            $deposit === null
            || !$this->Authorization->can($deposit, 'delete')
        ) {
            return $this->problemResponse(
                404,
                'https://crashcollective.invalid/problems/not-found',
                'Resource not found',
                'The bookmark does not exist or is not visible to this account.',
            );
        }
        $removed = $remover->remove($account, (int)$id);
        if (!$removed) {
            return $this->problemResponse(
                404,
                'https://crashcollective.invalid/problems/not-found',
                'Resource not found',
                'The bookmark does not exist or is not visible to this account.',
            );
        }

        return $this->response
            ->withStatus(204)
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * @return list<array{field: string, code: string, message: string}>
     */
    private function paginationErrors(?array $supported = null): array
    {
        $errors = [];
        $supported ??= [
            'limit',
            'cursor',
            'scope',
            'crash_id',
            'system_address',
            'system_name',
            'body_id',
            'body_record_id',
            'location_key',
            'commodity',
            'density',
            'amount',
            'rigs',
        ];
        foreach (array_keys($this->request->getQueryParams()) as $field) {
            if (!in_array($field, $supported, true)) {
                $errors[] = [
                    'field' => $field,
                    'code' => 'unknown',
                    'message' => 'The query parameter is not supported.',
                ];
            }
        }

        $limit = $this->request->getQuery('limit');
        if (
            $limit !== null
            && (
                !is_string($limit)
                || preg_match('/\A[1-9][0-9]*\z/', $limit) !== 1
                || (int)$limit > 100
            )
        ) {
            $errors[] = [
                'field' => 'limit',
                'code' => 'invalid',
                'message' => 'The limit shall be an integer from 1 through 100.',
            ];
        }

        $cursor = $this->request->getQuery('cursor');
        if ($cursor !== null && (!is_string($cursor) || $cursor === '')) {
            $errors[] = [
                'field' => 'cursor',
                'code' => 'invalid',
                'message' => 'The cursor shall be an opaque string.',
            ];
        }

        $scope = $this->request->getQuery('scope');
        if (
            $scope !== null
            && (!is_string($scope) || !in_array($scope, ['all', 'personal', 'crash'], true))
        ) {
            $errors[] = [
                'field' => 'scope',
                'code' => 'invalid',
                'message' => 'The scope shall be all, personal, or crash.',
            ];
        }

        foreach (['crash_id', 'body_id', 'body_record_id'] as $field) {
            $this->validateIntegerQuery($errors, $field, 1);
        }
        $this->validateIntegerQuery($errors, 'system_address', 1);
        $this->validateIntegerQuery($errors, 'location_key', 0);
        $this->validateIntegerQuery($errors, 'rigs', 1, 6);

        foreach (['query', 'system_name', 'commodity', 'density', 'amount'] as $field) {
            $value = $this->request->getQuery($field);
            if (
                $value !== null
                && (!is_string($value) || mb_strlen($value) > 255)
            ) {
                $errors[] = [
                    'field' => $field,
                    'code' => 'invalid',
                    'message' => "The {$field} field shall contain 1 to 255 characters.",
                ];
            }
        }
        $this->validateChoiceQuery($errors, 'density', ['High', 'Medium', 'Low']);
        $this->validateChoiceQuery($errors, 'amount', [
            'High',
            'Medium',
            'Low',
            'Depleted',
        ]);

        return $errors;
    }

    /**
     * @param list<array{field: string, code: string, message: string}> $errors Validation errors.
     * @param string $field Query field.
     * @param list<string> $choices Supported values.
     * @return void
     */
    private function validateChoiceQuery(array &$errors, string $field, array $choices): void
    {
        $value = $this->request->getQuery($field);
        if (is_string($value) && $value !== '' && !in_array($value, $choices, true)) {
            $errors[] = [
                'field' => $field,
                'code' => 'invalid',
                'message' => "The {$field} field has an unsupported value.",
            ];
        }
    }

    /**
     * @param list<array{field: string, code: string, message: string}> $errors Validation errors.
     * @param string $field Query field.
     * @param int $minimum Minimum value.
     * @param int|null $maximum Maximum value.
     * @return void
     */
    private function validateIntegerQuery(
        array &$errors,
        string $field,
        int $minimum,
        ?int $maximum = null,
    ): void {
        $value = $this->request->getQuery($field);
        if ($value === '') {
            return;
        }
        if (
            $value !== null
            && (
                !is_string($value)
                || preg_match('/\A[0-9]+\z/', $value) !== 1
                || (int)$value < $minimum
                || ($maximum !== null && (int)$value > $maximum)
            )
        ) {
            $range = $maximum === null
                ? "at least {$minimum}"
                : "from {$minimum} through {$maximum}";
            $errors[] = [
                'field' => $field,
                'code' => 'invalid',
                'message' => "The {$field} field shall be an integer {$range}.",
            ];
        }
    }

    /**
     * @return array<string, int|string>
     */
    private function filters(): array
    {
        $filters = [];
        foreach (
            [
            'crash_id',
            'system_address',
            'body_id',
            'body_record_id',
            'location_key',
            'rigs',
            ] as $field
        ) {
            $value = $this->request->getQuery($field);
            if (is_string($value) && $value !== '') {
                $filters[$field] = (int)$value;
            }
        }
        foreach (['scope', 'system_name', 'commodity', 'density', 'amount'] as $field) {
            $value = $this->request->getQuery($field);
            if (is_string($value) && $value !== '') {
                $filters[$field] = $value;
            }
        }

        return $filters;
    }

    /**
     * @return string|null
     */
    private function cursor(): ?string
    {
        $cursor = $this->request->getQuery('cursor');

        return $cursor === null ? null : (string)$cursor;
    }

    /**
     * @return int
     */
    private function limit(): int
    {
        $limit = $this->request->getQuery('limit');

        return $limit === null ? 25 : (int)$limit;
    }

    /**
     * @param array{
     *     data: list<array<string, bool|float|int|string|null>>,
     *     next_cursor: string|null,
     *     total_count: int
     * } $page Cursor page.
     * @return \Cake\Http\Response
     */
    private function collectionResponse(array $page): Response
    {
        return $this->jsonResponse(200, [
            'data' => $page['data'],
            'meta' => [
                'next_cursor' => $page['next_cursor'],
                'total_count' => $page['total_count'],
            ],
        ]);
    }

    /**
     * @param \App\Model\Exception\InvalidBookmarkCursorException $exception Invalid cursor.
     * @return \Cake\Http\Response
     */
    private function cursorValidationProblem(
        InvalidBookmarkCursorException $exception,
    ): Response {
        return $this->validationProblem([[
            'field' => 'cursor',
            'code' => 'invalid',
            'message' => $exception->getMessage(),
        ]]);
    }

    /**
     * @param list<array{field: string, code: string, message: string}> $errors Validation errors.
     * @return \Cake\Http\Response
     */
    private function validationProblem(array $errors): Response
    {
        return $this->problemResponse(
            422,
            'https://crashcollective.invalid/problems/validation-error',
            'Unprocessable Content',
            'One or more request values are invalid.',
            $errors,
        );
    }
}
