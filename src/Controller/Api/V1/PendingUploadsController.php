<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Exception\InvalidPendingUploadCursorException;
use App\Model\Exception\PendingUploadConflictException;
use App\Model\Service\PendingUploadManager;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Http\Response;

final class PendingUploadsController extends AppController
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
     * List the current account's pending and failed uploads.
     *
     * @param \App\Model\Service\PendingUploadManager $manager Workflow service.
     * @return \Cake\Http\Response
     */
    public function index(PendingUploadManager $manager): Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        $limit = $this->pageLimit();
        if ($limit === null) {
            return $this->limitProblem();
        }
        $cursor = $this->request->getQuery('cursor');
        if ($cursor !== null && !is_string($cursor)) {
            return $this->cursorProblem();
        }
        try {
            $page = $manager->accountPage($account, $cursor, $limit);
        } catch (InvalidPendingUploadCursorException) {
            return $this->cursorProblem();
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
     * Remove one failed upload owned by the current account.
     *
     * @param \App\Model\Service\PendingUploadManager $manager Workflow service.
     * @param int $id Pending upload ID.
     * @return \Cake\Http\Response
     */
    public function delete(
        PendingUploadManager $manager,
        int $id,
    ): Response {
        $account = $this->currentAccount();
        if ($account === null) {
            return $this->authenticationProblem();
        }
        try {
            $manager->removeFailed($account, $id);
        } catch (RecordNotFoundException) {
            return $this->notFoundProblem();
        } catch (PendingUploadConflictException $exception) {
            return $this->problemResponse(
                409,
                'https://crashcollective.invalid/problems/pending-upload-state',
                'Pending upload state conflict',
                $exception->getMessage(),
            );
        }

        return $this->response->withStatus(204);
    }

    /**
     * @return int|null
     */
    private function pageLimit(): ?int
    {
        $value = $this->request->getQuery('limit', '25');
        if (
            !is_string($value)
            || preg_match('/\A[0-9]+\z/', $value) !== 1
        ) {
            return null;
        }
        $limit = (int)$value;

        return $limit >= 1 && $limit <= 100 ? $limit : null;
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
     * @return \Cake\Http\Response
     */
    private function limitProblem(): Response
    {
        return $this->problemResponse(
            422,
            'https://crashcollective.invalid/problems/validation',
            'Validation failed',
            'The limit shall be an integer from 1 through 100.',
        );
    }

    /**
     * @return \Cake\Http\Response
     */
    private function cursorProblem(): Response
    {
        return $this->problemResponse(
            422,
            'https://crashcollective.invalid/problems/validation',
            'Validation failed',
            'The cursor is malformed.',
        );
    }

    /**
     * @return \Cake\Http\Response
     */
    private function notFoundProblem(): Response
    {
        return $this->problemResponse(
            404,
            'https://crashcollective.invalid/problems/pending-upload-not-found',
            'Pending upload not found',
            'The requested pending upload is not available to this account.',
        );
    }
}
