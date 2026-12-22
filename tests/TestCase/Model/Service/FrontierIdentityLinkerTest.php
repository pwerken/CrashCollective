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
        'frontier-linker-original',
        'frontier-linker-replacement',
        'frontier-linker-rule-subject',
        'frontier-linker-rule-account',
    ];

    private const ACCOUNT_EMAILS = [
        'existing-frontier@example.test',
        'returning-frontier@example.test',
        'linked-frontier@example.test',
        'rule-first@example.test',
        'rule-second@example.test',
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

    public function testDoesNotLinkOrChangeExistingAccountWithSameEmail(): void
    {
        $accounts = $this->getTableLocator()->get('Accounts');
        $existing = $accounts->saveOrFail($accounts->newEntity([
            'email' => 'existing-frontier@example.test',
            'password_hash' => 'password-hash',
            'attribution_enabled' => true,
            'commander_display_name' => 'Existing Commander',
        ]));
        $provider = new SubstituteFrontierIdentityProvider(
            new FrontierIdentityClaims(
                'frontier-linker-existing',
                'existing-frontier@example.test',
            ),
        );

        $linked = (new FrontierIdentityLinker($provider))
            ->signIn(
                'authorization-code',
                'expected-state',
                self::CODE_VERIFIER,
            );

        $this->assertNotSame($existing->id, $linked->id);
        $this->assertFalse($linked->attribution_enabled);
        $this->assertNull($linked->email);
        $this->assertSame(
            [[
                'authorization-code',
                'expected-state',
                self::CODE_VERIFIER,
            ]],
            $provider->exchanges,
        );

        $identity = $this->getTableLocator()
            ->get('FrontierIdentities')
            ->find()
            ->where(['subject' => 'frontier-linker-existing'])
            ->firstOrFail();
        $this->assertSame($linked->id, $identity->account_id);

        $unchanged = $this->getTableLocator()
            ->get('Accounts')
            ->get($existing->id);
        $this->assertSame('existing-frontier@example.test', $unchanged->email);
        $this->assertSame('password-hash', $unchanged->password_hash);
        $this->assertTrue($unchanged->attribution_enabled);
        $this->assertSame('Existing Commander', $unchanged->commander_display_name);
    }

    public function testCreatesAccountWithoutPersistingFrontierEmail(): void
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
        $this->assertNull($account->email);
        $this->assertNull($account->password_hash);
        $this->assertFalse($account->attribution_enabled);
        $this->assertFalse(
            $this->getTableLocator()
                ->get('Accounts')
                ->exists(['email' => 'new-frontier@example.test']),
        );
        $this->assertTrue(
            $this->getTableLocator()
                ->get('FrontierIdentities')
                ->exists([
                    'account_id' => $account->id,
                    'subject' => 'frontier-linker-new',
                ]),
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
            new FrontierIdentityClaims(
                'frontier-linker-returning',
                null,
            ),
        );

        $returningAccount = (new FrontierIdentityLinker($returningProvider))
            ->signIn(
                'returning-code',
                'returning-state',
                self::CODE_VERIFIER,
            );

        $this->assertSame($firstAccount->id, $returningAccount->id);
    }

    public function testFirstSignInRequiresVerifiedEmail(): void
    {
        $provider = new SubstituteFrontierIdentityProvider(
            new FrontierIdentityClaims(
                'frontier-linker-unverified',
                null,
            ),
        );

        $this->expectException(FrontierIdentityLinkingException::class);
        $this->expectExceptionMessage(
            'A verified email address is required to link a new Frontier identity.',
        );

        try {
            (new FrontierIdentityLinker($provider))
                ->signIn(
                    'unverified-code',
                    'unverified-state',
                    self::CODE_VERIFIER,
                );
        } finally {
            $this->assertFalse(
                $this->getTableLocator()
                    ->get('FrontierIdentities')
                    ->exists(['subject' => 'frontier-linker-unverified']),
            );
        }
    }

    public function testOrmRulesEnforceSubjectAndAccountUniqueness(): void
    {
        $accounts = $this->getTableLocator()->get('Accounts');
        $firstAccount = $accounts->saveOrFail($accounts->newEntity([
            'email' => 'rule-first@example.test',
        ]));
        $secondAccount = $accounts->saveOrFail($accounts->newEntity([
            'email' => 'rule-second@example.test',
        ]));
        $identities = $this->getTableLocator()->get('FrontierIdentities');
        $firstIdentity = $identities->newEntity(
            [
                'account_id' => $firstAccount->id,
                'subject' => 'frontier-linker-rule-subject',
            ],
            ['accessibleFields' => ['account_id' => true]],
        );
        $identities->saveOrFail($firstIdentity);

        $duplicateSubject = $identities->newEntity(
            [
                'account_id' => $secondAccount->id,
                'subject' => 'frontier-linker-rule-subject',
            ],
            ['accessibleFields' => ['account_id' => true]],
        );
        $this->assertFalse($identities->save($duplicateSubject));
        $this->assertArrayHasKey('subject', $duplicateSubject->getErrors());

        $duplicateAccount = $identities->newEntity(
            [
                'account_id' => $firstAccount->id,
                'subject' => 'frontier-linker-rule-account',
            ],
            ['accessibleFields' => ['account_id' => true]],
        );
        $this->assertFalse($identities->save($duplicateAccount));
        $this->assertArrayHasKey('account_id', $duplicateAccount->getErrors());
    }

    private function removeTestData(): void
    {
        $connection = ConnectionManager::get('test');
        $accountRows = $connection
            ->selectQuery()
            ->select(['account_id'])
            ->from('frontier_identities')
            ->where(['subject IN' => self::SUBJECTS])
            ->execute()
            ->fetchAll('assoc');
        $accountIds = array_column($accountRows, 'account_id');

        $connection->delete('frontier_identities', [
            'subject IN' => self::SUBJECTS,
        ]);
        if ($accountIds !== []) {
            $connection->delete('accounts', ['id IN' => $accountIds]);
        }

        $connection->delete('accounts', [
            'email IN' => self::ACCOUNT_EMAILS,
        ]);
    }
}
