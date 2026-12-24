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
 * @since     3.3.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App;

use App\Command\StartupCommand;
use App\Middleware\HostHeaderMiddleware;
use App\Model\Integration\FrontierOAuthProvider;
use App\Model\Integration\HttpSpanshProvider;
use App\Model\Integration\SpanshProvider;
use App\Model\Service\BookmarkBrowser;
use App\Model\Service\CrashJoinService;
use App\Model\Service\CrashMembershipManager;
use App\Model\Service\CrashOwnershipManager;
use App\Model\Service\FrontierAccountService;
use App\Model\Service\PendingUploadManager;
use App\Model\Service\PluginKeyManager;
use App\Model\Service\RhinoSpotterSeenMaterialService;
use App\Model\Service\RhinoSpotterUploadService;
use App\Model\Service\SourceBookmarkRemover;
use App\Model\Service\SpanshJobQueue;
use App\Model\Service\SpanshJobWorker;
use App\Startup\ContainerStartupCoordinator;
use Authentication\AuthenticationService;
use Authentication\AuthenticationServiceInterface;
use Authentication\AuthenticationServiceProviderInterface;
use Authentication\Authenticator\PrimaryKeySessionAuthenticator;
use Authentication\Middleware\AuthenticationMiddleware;
use Authorization\AuthorizationService;
use Authorization\AuthorizationServiceInterface;
use Authorization\AuthorizationServiceProviderInterface;
use Authorization\Middleware\AuthorizationMiddleware;
use Authorization\Policy\OrmResolver;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Datasource\FactoryLocator;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Event\EventManagerInterface;
use Cake\Http\BaseApplication;
use Cake\Http\Cookie\CookieInterface;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\Http\ServerRequest;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Application setup class.
 *
 * This defines the bootstrapping logic and middleware layers you
 * want to use in your application.
 *
 * @extends \Cake\Http\BaseApplication<\App\Application>
 */
class Application extends BaseApplication implements
    AuthenticationServiceProviderInterface,
    AuthorizationServiceProviderInterface
{
    /**
     * Load all the application configuration and bootstrap logic.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        // Call parent to load bootstrap from files.
        parent::bootstrap();

        // By default, does not allow fallback classes.
        FactoryLocator::add(
            'Table',
            (new TableLocator())->allowFallbackClass(false),
        );
    }

    /**
     * Setup the middleware queue your application will use.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue to setup.
     * @return \Cake\Http\MiddlewareQueue The updated middleware queue.
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $session = (array)Configure::read('Session.ini');
        $csrf = new CsrfProtectionMiddleware([
            'httponly' => true,
            'secure' => $session['session.cookie_secure'] === '1',
            'samesite' => CookieInterface::SAMESITE_LAX,
        ]);
        $csrf->skipCheckCallback(
            static fn(ServerRequest $request): bool => $request->getPath() === '/submit',
        );

        $middlewareQueue
            // Catch any exceptions in the lower layers,
            // and make an error page/response
            ->add(new ErrorHandlerMiddleware(Configure::read('Error'), $this))

            // Validate the canonical host or derive it from a trusted proxy.
            ->add(new HostHeaderMiddleware())

            // Handle plugin/theme assets like CakePHP normally does.
            ->add(new AssetMiddleware([
                'cacheTime' => Configure::read('Asset.cacheTime'),
            ]))

            // Add routing middleware.
            // If you have a large number of routes connected, turning on routes
            // caching in production could improve performance.
            // See https://github.com/CakeDC/cakephp-cached-routing
            ->add(new RoutingMiddleware($this))

            // Parse various types of encoded request bodies so that they are
            // available as array through $request->getData()
            // https://book.cakephp.org/5/en/controllers/middleware.html#body-parser-middleware
            ->add(new BodyParserMiddleware())

            ->add(new AuthenticationMiddleware($this))

            ->add(new AuthorizationMiddleware($this, [
                'requireAuthorizationCheck' => true,
            ]))

            // Cross Site Request Forgery (CSRF) Protection Middleware
            // https://book.cakephp.org/5/en/security/csrf.html#cross-site-request-forgery-csrf-middleware
            ->add($csrf);

        return $middlewareQueue;
    }

    /**
     * Build browser session authentication.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Current request.
     * @return \Authentication\AuthenticationServiceInterface
     */
    public function getAuthenticationService(
        ServerRequestInterface $request,
    ): AuthenticationServiceInterface {
        return new AuthenticationService([
            'authenticators' => [
                PrimaryKeySessionAuthenticator::class => [
                    'sessionKey' => 'CrashCollective.account_id',
                    'identifierKey' => 'key',
                    'idField' => 'id',
                    'identifier' => [
                        'Authentication.Token' => [
                            'tokenField' => 'id',
                            'dataField' => 'key',
                            'resolver' => [
                                'className' => 'Authentication.Orm',
                                'userModel' => 'Accounts',
                            ],
                        ],
                    ],
                ],
            ],
        ]);
    }

    /**
     * Build the application authorization service.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Current request.
     * @return \Authorization\AuthorizationServiceInterface
     */
    public function getAuthorizationService(
        ServerRequestInterface $request,
    ): AuthorizationServiceInterface {
        return new AuthorizationService(new OrmResolver());
    }

    /**
     * Register application container services.
     *
     * @param \Cake\Core\ContainerInterface $container The Container to update.
     * @return void
     * @link https://book.cakephp.org/5/en/development/dependency-injection.html#dependency-injection
     */
    public function services(ContainerInterface $container): void
    {
        $container->add(
            FrontierOAuthProvider::class,
            static fn(): FrontierOAuthProvider => FrontierOAuthProvider::fromConfig(),
        );
        $container->add(
            SpanshProvider::class,
            static fn(): SpanshProvider => HttpSpanshProvider::fromConfig(),
        );
        $container->add(SpanshJobWorker::class);
        $container->add(BookmarkBrowser::class);
        $container->add(CrashJoinService::class);
        $container->add(CrashMembershipManager::class);
        $container->add(CrashOwnershipManager::class);
        $container->add(PluginKeyManager::class);
        $container->add(SpanshJobQueue::class);
        $container->add(PendingUploadManager::class)
            ->addArgument(SpanshJobQueue::class);
        $container->add(RhinoSpotterUploadService::class);
        $container->add(RhinoSpotterSeenMaterialService::class);
        $container->add(SourceBookmarkRemover::class);
        $container->add(ContainerStartupCoordinator::class);
        $container->add(StartupCommand::class)
            ->addArgument(ContainerStartupCoordinator::class);
        $container->add(FrontierAccountService::class)
            ->addArgument(FrontierOAuthProvider::class);
    }

    /**
     * Register custom event listeners here
     *
     * @param \Cake\Event\EventManagerInterface $eventManager
     * @return \Cake\Event\EventManagerInterface
     * @link https://book.cakephp.org/5/en/core-libraries/events.html#registering-listeners
     */
    public function events(EventManagerInterface $eventManager): EventManagerInterface
    {
        // $eventManager->on(new SomeCustomListenerClass());

        return $eventManager;
    }
}
