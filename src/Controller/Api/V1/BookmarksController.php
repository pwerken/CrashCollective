<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Exception\InvalidBookmarkCursorException;
use App\Model\Service\AccountSessionManager;
use App\Model\Service\BookmarkBrowser;
use Cake\Http\Response;

/**
 * Handles the browser bookmark collection and resource routes.
 *
 * The controller translates HTTP data and responses. The development
 * synchronization list and future access workflows stay in model services.
 */
class BookmarksController extends AppController
{
    /**
     * Return the development synchronization list.
     *
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        $account = (new AccountSessionManager())->currentAccount();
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
            $page = (new BookmarkBrowser())->page(
                $account,
                $cursor === null ? null : (string)$cursor,
                $limit,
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
            'meta' => ['next_cursor' => $page['next_cursor']],
        ]);
    }

    /**
     * Return one bookmark visible to the current account.
     *
     * @param string $id Stable deposit ID.
     * @return \Cake\Http\Response
     */
    public function view(string $id): Response
    {
        $account = (new AccountSessionManager())->currentAccount();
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

        $bookmark = (new BookmarkBrowser())->find($account, (int)$id);
        if ($bookmark === null) {
            return $this->problemResponse(
                404,
                'https://crashcollective.invalid/problems/not-found',
                'Resource not found',
                'The bookmark does not exist or is not visible to this account.',
            );
        }

        return $this->jsonResponse(200, ['data' => $bookmark]);
    }

    /**
     * @return list<array{field: string, code: string, message: string}>
     */
    private function paginationErrors(): array
    {
        $errors = [];
        foreach (array_keys($this->request->getQueryParams()) as $field) {
            if (!in_array($field, ['limit', 'cursor'], true)) {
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

        return $errors;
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
