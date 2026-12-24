<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Exception\InvalidFeedCursorException;
use App\Model\Exception\InvalidUploadException;
use App\Model\Service\RhinoSpotterSeenMaterialService;
use App\Model\Service\RhinoSpotterUploadService;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Utility\Security;

class SubmitController extends AppController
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
     * Authenticate and acknowledge a RhinoSpotter upload.
     *
     * @return \Cake\Http\Response
     */
    public function submit(
        RhinoSpotterUploadService $service,
        RhinoSpotterSeenMaterialService $seenService,
    ): Response {
        $requestId = bin2hex(Security::randomBytes(8));
        $this->response = $this->response->withHeader(
            'X-Request-Id',
            $requestId,
        );
        $accessKey = $this->request->getData('access_key');
        $account = $this->fetchTable('Accounts')->findByPluginKey($accessKey);

        if ($account === null) {
            $this->logRejected(
                $requestId,
                'invalid_access_key',
                $accessKey,
            );

            return $this->invalidAccessKeyResponse();
        }

        $deposits = $this->request->getData('deposits');
        if (!is_array($deposits) || !array_is_list($deposits)) {
            $this->logRejected(
                $requestId,
                'invalid_deposits',
                accountId: (int)$account->id,
                depositCount: is_countable($deposits) ? count($deposits) : null,
            );

            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'invalid_deposits',
                    'message' => 'The deposits field shall be an array.',
                ],
            ]);
        }

        if (count($deposits) > 50) {
            $this->logRejected(
                $requestId,
                'too_many_deposits',
                accountId: (int)$account->id,
                depositCount: count($deposits),
            );

            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'too_many_deposits',
                    'message' => 'An upload shall contain at most 50 deposits.',
                ],
            ]);
        }

        $requestData = $this->request->getData();
        $hasSeen = is_array($requestData)
            && array_key_exists('seen', $requestData);
        if ($hasSeen) {
            if ($deposits !== []) {
                return $this->jsonResponse(400, [
                    'error' => [
                        'code' => 'invalid_seen',
                        'message' => 'A seen upload shall contain no deposits.',
                    ],
                ]);
            }
            $seen = $this->request->getData('seen');
            if (!is_array($seen) || !array_is_list($seen)) {
                return $this->jsonResponse(400, [
                    'error' => [
                        'code' => 'invalid_seen',
                        'message' => 'The seen field shall be an array.',
                    ],
                ]);
            }
            try {
                $counts = $seenService->upload($account, $seen);
            } catch (InvalidUploadException $exception) {
                $this->logRejected(
                    $requestId,
                    'invalid_seen',
                    accountId: (int)$account->id,
                    depositCount: count($seen),
                    index: $exception->index,
                );

                return $this->jsonResponse(400, [
                    'error' => [
                        'code' => 'invalid_seen',
                        'message' => $exception->getMessage(),
                        'index' => $exception->index,
                    ],
                ]);
            }

            Log::info($this->eventMessage([
                'result' => 'success',
                'request_id' => $requestId,
                'status' => 200,
                'account_id' => (int)$account->id,
                'action' => 'seen-upload',
                'seen_count' => count($seen),
                'accepted' => $counts['accepted'],
                'pending' => $counts['pending'],
                'skipped' => $counts['skipped'],
            ]), ['scope' => 'submit']);

            return $this->jsonResponse(200, [
                'rev' => $this->fetchTable('PluginFeedEvents')
                    ->currentRevision((int)$account->id),
                'deposits' => [],
                'more' => false,
                'seen_counts' => [
                    'uploaded' => $counts['accepted'] + $counts['pending'],
                    'skipped' => $counts['skipped'],
                ],
                'seen_rev' => $seenService->currentRevision($account),
            ]);
        }

        if ($deposits === []) {
            $after = $this->afterCursor();
            if ($after === null) {
                $this->logRejected(
                    $requestId,
                    'invalid_after',
                    accountId: (int)$account->id,
                );

                return $this->invalidCursorResponse(
                    'The after field shall be a non-negative integer.',
                );
            }

            $features = $this->request->getData('features');
            $includeDeleted = is_array($features)
                && in_array('deleted', $features, true);
            if ($after > (int)$account->plugin_feed_revision) {
                return $this->invalidCursorResponse(
                    'The after field shall not exceed the current revision.',
                );
            }
            $seenAfter = $this->seenAfterCursor();
            if (
                $this->request->getData('seen_after') !== null
                && $seenAfter === null
            ) {
                return $this->jsonResponse(400, [
                    'error' => [
                        'code' => 'invalid_seen_after',
                        'message' => 'The seen_after field shall be a non-negative integer.',
                    ],
                ]);
            }
            if (
                $seenAfter !== null
                && $seenAfter > $seenService->currentRevision($account)
            ) {
                return $this->jsonResponse(400, [
                    'error' => [
                        'code' => 'invalid_seen_after',
                        'message' => 'The seen_after field shall not exceed the current revision.',
                    ],
                ]);
            }
            if (!$account->plugin_downloads_enabled) {
                Log::info($this->eventMessage([
                    'result' => 'success',
                    'request_id' => $requestId,
                    'status' => 200,
                    'account_id' => (int)$account->id,
                    'action' => 'probe',
                    'after' => $after,
                    'returned' => 0,
                    'revision' => $after,
                    'more' => 'false',
                    'downloads_enabled' => 'false',
                ]), ['scope' => 'submit']);

                $body = [
                    'rev' => $after,
                    'deposits' => [],
                    'more' => false,
                ];
                if ($seenAfter !== null) {
                    $body += [
                        'seen' => [],
                        'seen_rev' => $seenAfter,
                        'seen_more' => false,
                    ];
                }

                return $this->jsonResponse(200, $body);
            }
            try {
                $page = $this->fetchTable('PluginFeedEvents')->pageAfter(
                    (int)$account->id,
                    $after,
                    $includeDeleted,
                );
            } catch (InvalidFeedCursorException $exception) {
                $this->logRejected(
                    $requestId,
                    'invalid_after',
                    accountId: (int)$account->id,
                );

                return $this->invalidCursorResponse($exception->getMessage());
            }

            $seenPage = $seenAfter === null
                ? null
                : $seenService->page($account, $seenAfter);
            Log::info($this->eventMessage([
                'result' => 'success',
                'request_id' => $requestId,
                'status' => 200,
                'account_id' => (int)$account->id,
                'action' => 'probe',
                'after' => $after,
                'returned' => count($page['deposits']),
                'revision' => $page['revision'],
                'more' => $page['more'] ? 'true' : 'false',
            ]), ['scope' => 'submit']);

            $body = [
                'rev' => $page['revision'],
                'deposits' => $page['deposits'],
                'more' => $page['more'],
            ];
            if ($seenPage !== null) {
                $body += $seenPage;
            }

            return $this->jsonResponse(200, $body);
        }

        try {
            $body = $service->upload($account, $deposits);
        } catch (InvalidUploadException $exception) {
            $this->logRejected(
                $requestId,
                'invalid_deposit',
                accountId: (int)$account->id,
                depositCount: count($deposits),
                index: $exception->index,
            );

            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'invalid_deposit',
                    'message' => $exception->getMessage(),
                    'index' => $exception->index,
                ],
            ]);
        }

        Log::info($this->eventMessage([
            'result' => 'success',
            'request_id' => $requestId,
            'status' => 200,
            'account_id' => (int)$account->id,
            'action' => 'upload',
            'deposit_count' => count($deposits),
            'revision' => $body['rev'],
            'returned' => count($body['deposits']),
        ]), ['scope' => 'submit']);

        return $this->jsonResponse(200, $body);
    }

    /**
     * Log a rejected request without logging request credentials or payloads.
     *
     * @param string $requestId Request correlation ID.
     * @param string $code Response error code.
     * @param mixed $accessKey Submitted key, when the rejection is authentication.
     * @param int|null $accountId Authenticated account ID.
     * @param int|null $depositCount Submitted deposit count.
     * @param int|null $index Invalid deposit index.
     * @return void
     */
    private function logRejected(
        string $requestId,
        string $code,
        mixed $accessKey = null,
        ?int $accountId = null,
        ?int $depositCount = null,
        ?int $index = null,
    ): void {
        $fields = [
            'result' => 'rejected',
            'request_id' => $requestId,
            'status' => $code === 'invalid_access_key' ? 401 : 400,
            'code' => $code,
        ];
        if ($accountId !== null) {
            $fields['account_id'] = $accountId;
        }
        if ($depositCount !== null) {
            $fields['deposit_count'] = $depositCount;
        }
        if ($index !== null) {
            $fields['index'] = $index;
        }
        if ($code === 'invalid_access_key') {
            $fields['key_present'] = is_string($accessKey) && $accessKey !== ''
                ? 'true'
                : 'false';
            if (is_string($accessKey)) {
                $fields['key_length'] = strlen($accessKey);
                if ($accessKey !== '') {
                    $fields['key_fingerprint'] = substr(
                        hash_hmac('sha256', $accessKey, Security::getSalt()),
                        0,
                        12,
                    );
                }
            }
        }

        Log::warning($this->eventMessage($fields), ['scope' => 'submit']);
    }

    /**
     * Build a single-line structured log event.
     *
     * @param array<string, bool|int|string> $fields Event fields.
     * @return string
     */
    private function eventMessage(array $fields): string
    {
        $pairs = [];
        foreach ($fields as $name => $value) {
            $pairs[] = $name . '=' . (is_bool($value)
                ? ($value ? 'true' : 'false')
                : $value);
        }

        return 'RhinoSpotter submit: ' . implode(' ', $pairs);
    }

    /**
     * Build the response for an unavailable plugin credential.
     *
     * @return \Cake\Http\Response
     */
    private function invalidAccessKeyResponse(): Response
    {
        return $this->jsonResponse(401, [
            'error' => [
                'code' => 'invalid_access_key',
                'message' => 'The access key is not valid.',
            ],
        ]);
    }

    /**
     * Read the optional download cursor.
     *
     * @return int|null
     */
    private function afterCursor(): ?int
    {
        $value = $this->request->getData('after');
        if ($value === null) {
            return 0;
        }

        if (!is_int($value) && !is_string($value)) {
            return null;
        }

        $cursor = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]],
        );

        return $cursor === false ? null : $cursor;
    }

    /**
     * Read the optional seen-material download cursor.
     *
     * @return int|null
     */
    private function seenAfterCursor(): ?int
    {
        $value = $this->request->getData('seen_after');
        if ($value === null) {
            return null;
        }
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $cursor = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]],
        );

        return $cursor === false ? null : $cursor;
    }

    /**
     * Build a cursor validation response.
     *
     * @param string $message Validation message.
     * @return \Cake\Http\Response
     */
    private function invalidCursorResponse(string $message): Response
    {
        return $this->jsonResponse(400, [
            'error' => [
                'code' => 'invalid_after',
                'message' => $message,
            ],
        ]);
    }
}
