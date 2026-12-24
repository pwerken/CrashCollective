<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Entity\Account;
use App\Model\Exception\InvalidPendingUploadCursorException;
use App\Model\Exception\InvalidQueueCursorException;
use App\Model\Exception\PendingUploadConflictException;
use App\Model\Service\PendingUploadManager;
use App\Model\Service\SpanshJobQueue;
use Authorization\Exception\ForbiddenException;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Http\Response;

final class AdminController extends AppController
{
    /**
     * List Spansh jobs for administrators.
     *
     * @param \App\Model\Service\SpanshJobQueue $jobs Queue query service.
     * @return \Cake\Http\Response
     */
    public function queue(SpanshJobQueue $jobs): Response
    {
        $authorization = $this->authorizeAdmin();
        if ($authorization instanceof Response) {
            return $authorization;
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
            $page = $jobs->page($cursor, $limit);
        } catch (InvalidQueueCursorException) {
            return $this->cursorProblem();
        }

        return $this->jsonResponse(200, [
            'data' => $page['data'],
            'meta' => [
                'next_cursor' => $page['next_cursor'],
                'total_count' => $page['total_count'],
                'worker' => $page['worker'],
            ],
        ]);
    }

    /**
     * List all pending and failed uploads for administrators.
     *
     * @param \App\Model\Service\PendingUploadManager $manager Workflow service.
     * @return \Cake\Http\Response
     */
    public function pending(PendingUploadManager $manager): Response
    {
        $authorization = $this->authorizeAdmin();
        if ($authorization instanceof Response) {
            return $authorization;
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
            $page = $manager->adminPage($cursor, $limit);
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
     * Retry one failed pending upload.
     *
     * @param \App\Model\Service\PendingUploadManager $manager Workflow service.
     * @param int $id Pending upload ID.
     * @return \Cake\Http\Response
     */
    public function retry(
        PendingUploadManager $manager,
        int $id,
    ): Response {
        $authorization = $this->authorizeAdmin();
        if ($authorization instanceof Response) {
            return $authorization;
        }
        try {
            $job = $manager->retryFailedAsAdmin($id);
        } catch (RecordNotFoundException) {
            return $this->notFoundProblem();
        } catch (PendingUploadConflictException $exception) {
            return $this->pendingConflict($exception);
        }

        return $this->jsonResponse(202, [
            'data' => ['job_id' => (int)$job->id],
        ]);
    }

    /**
     * Remove one failed pending upload.
     *
     * @param \App\Model\Service\PendingUploadManager $manager Workflow service.
     * @param int $id Pending upload ID.
     * @return \Cake\Http\Response
     */
    public function remove(
        PendingUploadManager $manager,
        int $id,
    ): Response {
        $authorization = $this->authorizeAdmin();
        if ($authorization instanceof Response) {
            return $authorization;
        }
        try {
            $manager->removeFailedAsAdmin($id);
        } catch (RecordNotFoundException) {
            return $this->notFoundProblem();
        } catch (PendingUploadConflictException $exception) {
            return $this->pendingConflict($exception);
        }

        return $this->response->withStatus(204);
    }

    /**
     * @return \App\Model\Entity\Account|\Cake\Http\Response
     */
    private function authorizeAdmin(): Account|Response
    {
        $account = $this->currentAccount();
        if ($account === null) {
            $this->Authorization->skipAuthorization();

            return $this->problemResponse(
                401,
                'https://crashcollective.invalid/problems/authentication-required',
                'Authentication required',
                'The browser API requires an authenticated account.',
            );
        }
        try {
            $this->Authorization->authorize($account, 'administerSite');
        } catch (ForbiddenException) {
            return $this->problemResponse(
                403,
                'https://crashcollective.invalid/problems/forbidden',
                'Administration access required',
                'The authenticated account is not a site administrator.',
            );
        }

        return $account;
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
            'The requested pending upload does not exist.',
        );
    }

    /**
     * @param \App\Model\Exception\PendingUploadConflictException $exception State failure.
     * @return \Cake\Http\Response
     */
    private function pendingConflict(
        PendingUploadConflictException $exception,
    ): Response {
        return $this->problemResponse(
            409,
            'https://crashcollective.invalid/problems/pending-upload-state',
            'Pending upload state conflict',
            $exception->getMessage(),
        );
    }
}
