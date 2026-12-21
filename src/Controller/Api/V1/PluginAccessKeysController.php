<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;

/**
 * Handles plugin access-key view, issue, rotation, and revocation routes.
 *
 * The controller owns no-store response handling. Key lifecycle transactions
 * and encryption stay in model and security services.
 */
class PluginAccessKeysController extends AppController
{
}
