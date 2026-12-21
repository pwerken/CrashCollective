<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;

/**
 * Handles browser session creation, inspection, and deletion routes.
 *
 * The controller translates HTTP requests. Authentication state belongs to
 * the session model service and CakePHP session middleware.
 */
class SessionsController extends AppController
{
}
