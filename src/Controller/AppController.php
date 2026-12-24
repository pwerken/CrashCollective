<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     0.2.9
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App\Controller;

use App\Model\Entity\Account;
use Cake\Controller\Controller;
use Cake\Http\Response;

/**
 * Application Controller
 *
 * Add your application-wide methods in the class below, your controllers
 * will inherit them.
 *
 * @link https://book.cakephp.org/5/en/controllers.html#the-app-controller
 */
class AppController extends Controller
{
    /**
     * Initialization hook method.
     *
     * Use this method to add common initialization code like loading components.
     *
     * e.g. `$this->loadComponent('FormProtection');`
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadComponent('Flash');
        $this->loadComponent('Authentication.Authentication', [
            'requireIdentity' => false,
        ]);
        $this->loadComponent('Authorization.Authorization');

        /*
         * Enable the following component for recommended CakePHP form protection settings.
         * see https://book.cakephp.org/5/en/controllers/components/form-protection.html
         */
        //$this->loadComponent('FormProtection');
    }

    /**
     * Return the authenticated account from the middleware identity.
     *
     * @return \App\Model\Entity\Account|null
     */
    protected function currentAccount(): ?Account
    {
        $identity = $this->Authentication->getIdentity();
        if ($identity === null) {
            return null;
        }
        $account = $identity->getOriginalData();

        return $account instanceof Account ? $account : null;
    }

    /**
     * Translate ORM validation errors to API field errors.
     *
     * @param array<string, array<string, string>> $entityErrors Entity errors.
     * @return list<array{field: string, code: string, message: string}>
     */
    protected function validationErrors(array $entityErrors): array
    {
        $errors = [];
        foreach ($entityErrors as $field => $messages) {
            foreach ($messages as $code => $message) {
                $errors[] = [
                    'field' => $field,
                    'code' => $code,
                    'message' => $message,
                ];
            }
        }

        return $errors;
    }

    /**
     * Build a non-cacheable JSON response.
     *
     * @param int $status HTTP status.
     * @param array<string, mixed> $body Response body.
     * @return \Cake\Http\Response
     */
    protected function jsonResponse(int $status, array $body): Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withStringBody((string)json_encode(
                $body,
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
            ));
    }

    /**
     * Build an RFC 9457 problem response.
     *
     * @param int $status HTTP status.
     * @param string $type Problem type identifier.
     * @param string $title Short problem title.
     * @param string $detail Problem detail.
     * @param list<array{field: string, code: string, message: string}> $errors Validation errors.
     * @return \Cake\Http\Response
     */
    protected function problemResponse(
        int $status,
        string $type,
        string $title,
        string $detail,
        array $errors = [],
    ): Response {
        $body = [
            'type' => $type,
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
        ];
        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return $this->response
            ->withStatus($status)
            ->withType('application/problem+json')
            ->withHeader('Cache-Control', 'no-store')
            ->withStringBody((string)json_encode(
                $body,
                JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
            ));
    }
}
