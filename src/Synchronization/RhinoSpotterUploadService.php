<?php
declare(strict_types=1);

namespace App\Synchronization;

use App\Model\Entity\Body;
use App\Model\Entity\Deposit;
use App\Model\Table\BodiesTable;
use App\Model\Table\DepositsTable;
use LogicException;

class RhinoSpotterUploadService
{
    /**
     * @param \App\Model\Table\BodiesTable $bodies Bodies model.
     * @param \App\Model\Table\DepositsTable $deposits Deposits model.
     */
    public function __construct(
        private BodiesTable $bodies,
        private DepositsTable $deposits,
    ) {
    }

    /**
     * Store a batch of RhinoSpotter bookmarks.
     *
     * @param list<array{body: \App\Model\Entity\Body, deposit: \App\Model\Entity\Deposit}> $uploads
     * @return void
     */
    public function store(array $uploads): void
    {
        $this->deposits->getConnection()->transactional(
            function () use ($uploads): void {
                foreach ($uploads as $upload) {
                    $body = $upload['body'];
                    $deposit = $upload['deposit'];
                    if (!$body instanceof Body || !$deposit instanceof Deposit) {
                        throw new LogicException(
                            'The upload service received unexpected entities.',
                        );
                    }

                    $storedBody = $this->bodies->storeUploadIdentity($body);
                    $this->deposits->upsertSource($storedBody, $deposit);
                }
            },
        );
    }
}
