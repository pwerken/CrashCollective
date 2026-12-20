<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;

class SpaController extends AppController
{
    /**
     * Render the SPA entry point.
     */
    public function index(): ?Response
    {
        $this->viewBuilder()->disableAutoLayout();

        return null;
    }
}
