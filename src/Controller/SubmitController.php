<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Exception\InvalidFeedCursorException;
use App\Model\Exception\InvalidUploadException;
use App\Model\Service\RhinoSpotterUploadService;
use Cake\Core\Configure;
use Cake\Http\Response;

class SubmitController extends AppController
{
    /**
     * Authenticate and acknowledge a RhinoSpotter upload.
     *
     * @return \Cake\Http\Response
     */
    public function submit(): Response
    {
        if (!Configure::read('debug')) {
            return $this->invalidAccessKeyResponse();
        }

        $accessKey = $this->request->getData('access_key');
        $account = $this->fetchTable('Accounts')->findByPluginKey($accessKey);

        if ($account === null) {
            return $this->invalidAccessKeyResponse();
        }

        $deposits = $this->request->getData('deposits');
        if (!is_array($deposits) || !array_is_list($deposits)) {
            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'invalid_deposits',
                    'message' => 'The deposits field shall be an array.',
                ],
            ]);
        }

        if (count($deposits) > 50) {
            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'too_many_deposits',
                    'message' => 'An upload shall contain at most 50 deposits.',
                ],
            ]);
        }

        if ($deposits === []) {
            $after = $this->afterCursor();
            if ($after === null) {
                return $this->invalidCursorResponse(
                    'The after field shall be a non-negative integer.',
                );
            }

            try {
                $page = $this->fetchTable('PluginFeedEvents')->pageAfter(
                    (int)$account->id,
                    $after,
                    $this->supportsDeleted(),
                );
            } catch (InvalidFeedCursorException $exception) {
                return $this->invalidCursorResponse($exception->getMessage());
            }

            return $this->jsonResponse(200, [
                'rev' => $page['revision'],
                'deposits' => $page['deposits'],
                'more' => $page['more'],
            ]);
        }

        try {
            $body = (new RhinoSpotterUploadService())->upload($account, $deposits);
        } catch (InvalidUploadException $exception) {
            return $this->jsonResponse(400, [
                'error' => [
                    'code' => 'invalid_deposit',
                    'message' => $exception->getMessage(),
                    'index' => $exception->index,
                ],
            ]);
        }

        return $this->jsonResponse(200, $body);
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
     * Check whether the client accepts RhinoSpotter deletion tombstones.
     *
     * @return bool
     */
    private function supportsDeleted(): bool
    {
        $features = $this->request->getData('features');

        return is_array($features)
            && in_array('deleted', $features, true);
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
