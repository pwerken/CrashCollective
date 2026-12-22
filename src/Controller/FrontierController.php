<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Integration\FrontierIdentityProvider;
use App\Model\Integration\FrontierIdentityProviderException;
use App\Model\Service\FrontierIdentityLinker;
use App\Model\Service\FrontierIdentityLinkingException;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Utility\Security;

/**
 * Handles Frontier sign-in redirect and callback routes.
 *
 * The controller owns redirect translation. Provider exchange and account
 * linking stay in the model integration and account service.
 */
class FrontierController extends AppController
{
    private const STATE_KEY = 'CrashCollective.frontier_state';
    private const CODE_VERIFIER_KEY = 'CrashCollective.frontier_code_verifier';

    /**
     * Redirect the visitor to Frontier for authorization.
     *
     * @param \App\Model\Integration\FrontierIdentityProvider $provider Provider.
     * @return \Cake\Http\Response
     */
    public function start(FrontierIdentityProvider $provider): Response
    {
        $state = bin2hex(Security::randomBytes(32));
        $codeVerifier = rtrim(
            strtr(
                base64_encode(Security::randomBytes(32)),
                '+/',
                '-_',
            ),
            '=',
        );
        $this->request->getSession()->write([
            self::STATE_KEY => $state,
            self::CODE_VERIFIER_KEY => $codeVerifier,
        ]);

        try {
            return $this->redirect(
                $provider->authorizationUrl($state, $codeVerifier),
            );
        } catch (FrontierIdentityProviderException $exception) {
            Log::warning('Frontier sign-in provider failure: ' . $exception->getMessage());

            return $this->problemResponse(
                503,
                'https://crashcollective.invalid/problems/provider-unavailable',
                'Provider unavailable',
                'Frontier sign-in is not available.',
            );
        }
    }

    /**
     * Complete a Frontier sign-in callback.
     *
     * @param \App\Model\Integration\FrontierIdentityProvider $provider Provider.
     * @return \Cake\Http\Response
     */
    public function callback(FrontierIdentityProvider $provider): Response
    {
        $state = $this->request->getQuery('state');
        $code = $this->request->getQuery('code');
        $expectedState = $this->request->getSession()->read(self::STATE_KEY);
        $codeVerifier = $this->request->getSession()
            ->read(self::CODE_VERIFIER_KEY);
        $this->request->getSession()->delete(self::STATE_KEY);
        $this->request->getSession()->delete(self::CODE_VERIFIER_KEY);
        $providerError = $this->request->getQuery('error');
        if (is_string($providerError) && $providerError !== '') {
            $description = $this->request->getQuery('error_description');
            $detail = is_string($description) && $description !== ''
                ? ': ' . $description
                : '';
            Log::notice(
                'Frontier sign-in was rejected: ' . $providerError . $detail,
            );

            return $this->problemResponse(
                400,
                'https://crashcollective.invalid/problems/provider-rejected',
                'Provider sign-in rejected',
                'Frontier sign-in was not completed.',
            );
        }
        if (
            !is_string($state)
            || !is_string($code)
            || !is_string($expectedState)
            || !is_string($codeVerifier)
            || !hash_equals($expectedState, $state)
        ) {
            return $this->problemResponse(
                400,
                'https://crashcollective.invalid/problems/invalid-provider-callback',
                'Invalid provider callback',
                'The Frontier sign-in callback is invalid or expired.',
            );
        }

        try {
            $account = (new FrontierIdentityLinker($provider))->signIn(
                $code,
                $state,
                $codeVerifier,
            );
        } catch (FrontierIdentityLinkingException $exception) {
            return $this->problemResponse(
                403,
                'https://crashcollective.invalid/problems/identity-link-required',
                'Identity link unavailable',
                $exception->getMessage(),
            );
        } catch (FrontierIdentityProviderException $exception) {
            Log::warning(
                'Frontier sign-in provider failure: '
                . $exception->getMessage(),
            );

            return $this->problemResponse(
                502,
                'https://crashcollective.invalid/problems/provider-failure',
                'Provider failure',
                'Frontier sign-in could not be completed.',
            );
        }

        /** @var \Authentication\AuthenticationServiceInterface $service */
        $service = $this->request->getAttribute('authentication');
        $result = $service->persistIdentity(
            $this->request,
            $this->response,
            $account,
        );

        $this->response = $result['response'];

        return $this->redirect('/');
    }
}
