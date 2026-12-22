<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Service;

use App\Model\Entity\Account;
use App\Model\Integration\FrontierIdentityClaims;
use App\Model\Service\FrontierIdentityLinker;
use App\Model\Service\FrontierIdentityLinkingException;
use App\Test\Support\SubstituteFrontierIdentityProvider;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

class FrontierIdentityLinkerTest extends TestCase
{
    private const CODE_VERIFIER =
        'pkce-verifier-1234567890-abcdefghijklmnopqrstuvwxyz';

    private const SUBJECTS = [
        'frontier-linker-existing',
        'frontier-linker-new',
        'frontier-linker-returning',
        'frontier-linker-unverified',
        'frontier-linker-other',
        'frontier-linker-duplicate',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->removeTestData();
    }

    protected function tearDown(): void
    {
        $this->removeTestData();

        parent::tearDown();
    }

    public function testCreatesAccountFromFrontierSubjectWithoutStoringEmail(): void
    {
        $provider = new SubstituteFrontierIdentityProvider(
            new FrontierIdentityClaims(
                'frontier-linker-new',
                'new-frontier@example.test',
            ),
        );

        $account = (new FrontierIdentityLinker($provider))
            ->signIn('new-code', 'new-state', self::CODE_VERIFIER);

        $this->assertInstanceOf(Account::class, $account);
        $this->assertSame('frontier-linker-new', $account->frontier_subject);
        $this->assertFalse($account->attribution_enabled);
        $this->assertSame(
            [[
                'new-code',
                'new-state',
                self::CODE_VERIFIER,
            ]],
            $provider->exchanges,
        );
        $this->assertSame(
            $account->id,
            $this->getTableLocator()
                ->get('Accounts')
                ->find()
                ->where(['frontier_subject' => 'frontier-linker-new'])
                ->firstOrFail()
                ->id,
        );
    }

    public function testReturningSubjectSignsInWithoutVerifiedEmail(): void
    {
        $firstProvider = new SubstituteFrontierIdentityProvider(
            new FrontierIdentityClaims(
                'frontier-linker-returning',
                'returning-frontier@example.test',
            ),
        );
        $firstAccount = (new FrontierIdentityLinker($firstProvider))
            ->signIn('first-code', 'first-state', self::CODE_VERIFIER);
        $returningProvider = new SubstituteFrontierIdentityProvider(
            new FrontierIdentityClaims('frontier-linker-returning', null),
        );

        $returningAccount = (new FrontierIdentityLinker($returningProvider))
            ->signIn('returning-code', 'returning-state', self::CODE_VERIFIER);

        $this->assertSame($firstAccount->id, $returningAccount->id);
    }

    public function testDifferentSubjectsCreateDifferentAccountsWithSameEmail(): void
    {
        $first = (new FrontierIdentityLinker(
            new SubstituteFrontierIdentityProvider(
                new FrontierIdentityClaims(
                    'frontier-linker-existing',
                    'shared-frontier@example.test',
                ),
            ),
        ))->signIn('first-code', 'first-state', self::CODE_VERIFIER);
        $other = (new FrontierIdentityLinker(
            new SubstituteFrontierIdentityProvider(
                new FrontierIdentityClaims(
                    'frontier-linker-other',
                    'shared-frontier@example.test',
                ),
            ),
        ))->signIn('other-code', 'other-state', self::CODE_VERIFIER);

        $this->assertNotSame($first->id, $other->id);
    }

    public function testFirstSignInRequiresVerifiedEmail(): void
    {
        $provider = new SubstituteFrontierIdentityProvider(
            new FrontierIdentityClaims('frontier-linker-unverified', null),
        );

        $this->expectException(FrontierIdentityLinkingException::class);
        $this->expectExceptionMessage(
            'A verified email address is required to link a new Frontier identity.',
        );

        (new FrontierIdentityLinker($provider))
            ->signIn('unverified-code', 'unverified-state', self::CODE_VERIFIER);
    }

    public function testAccountRulesEnforceFrontierSubjectUniqueness(): void
    {
        $accounts = $this->getTableLocator()->get('Accounts');
        $first = $accounts->newEntity(
            [
                'frontier_subject' => 'frontier-linker-duplicate',
                'attribution_enabled' => false,
            ],
            ['accessibleFields' => ['frontier_subject' => true]],
        );
        $accounts->saveOrFail($first);

        $duplicate = $accounts->newEntity(
            [
                'frontier_subject' => 'frontier-linker-duplicate',
                'attribution_enabled' => false,
            ],
            ['accessibleFields' => ['frontier_subject' => true]],
        );

        $this->assertFalse($accounts->save($duplicate));
        $this->assertArrayHasKey('frontier_subject', $duplicate->getErrors());
    }

    private function removeTestData(): void
    {
        ConnectionManager::get('test')->delete(
            'accounts',
            ['frontier_subject IN' => self::SUBJECTS],
        );
    }
}
