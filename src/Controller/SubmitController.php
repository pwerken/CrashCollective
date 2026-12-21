<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Exception\InvalidFeedCursorException;
use App\Model\Exception\InvalidUploadException;
use App\Model\Service\PluginDownloadFeed;
use App\Model\Service\RhinoSpotterUploadService;
use App\Model\Table\BodiesTable;
use App\Model\Table\DepositsTable;
use App\Model\Table\PluginFeedEventsTable;
use Cake\Http\Response;
use LogicException;

class SubmitController extends AppController
{
    /**
     * Authenticate and acknowledge a RhinoSpotter upload.
     *
     * @return \Cake\Http\Response
     */
    public function submit(): Response
    {
        $accessKey = $this->request->getData('access_key');
        $account = $this->fetchTable('Accounts')->findByPluginKey($accessKey);

        if ($account === null) {
            return $this->jsonResponse(401, [
                'error' => [
                    'code' => 'invalid_access_key',
                    'message' => 'The access key is not valid.',
                ],
            ]);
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
                $body = $this->downloadFeed()->pageAfter($account, $after);
            } catch (InvalidFeedCursorException $exception) {
                return $this->invalidCursorResponse($exception->getMessage());
            }

            return $this->jsonResponse(200, $body);
        }

        try {
            $body = $this->uploadService()->upload($account, $deposits);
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

    /**
     * Build the upload workflow with CakePHP's configured tables.
     *
     * @return \App\Model\Service\RhinoSpotterUploadService
     */
    private function uploadService(): RhinoSpotterUploadService
    {
        return new RhinoSpotterUploadService(
            $this->table('Bodies', BodiesTable::class),
            $this->table('Deposits', DepositsTable::class),
            $this->table('PluginFeedEvents', PluginFeedEventsTable::class),
        );
    }

    /**
     * Build the feed workflow with CakePHP's configured table.
     *
     * @return \App\Model\Service\PluginDownloadFeed
     */
    private function downloadFeed(): PluginDownloadFeed
    {
        return new PluginDownloadFeed(
            $this->table('PluginFeedEvents', PluginFeedEventsTable::class),
        );
    }

    /**
     * @template T of \Cake\ORM\Table
     * @param string $name Table alias.
     * @param class-string<T> $class Expected table class.
     * @return T
     */
    private function table(string $name, string $class): object
    {
        $table = $this->fetchTable($name);
        if (!$table instanceof $class) {
            throw new LogicException(sprintf('%s table resolved to an unexpected class.', $name));
        }

        return $table;
    }
}
