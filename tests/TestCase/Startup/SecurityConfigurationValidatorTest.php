<?php
declare(strict_types=1);

namespace App\Test\TestCase\Startup;

use App\Startup\SecurityConfigurationValidator;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class SecurityConfigurationValidatorTest extends TestCase
{
    #[DataProvider('invalidProductionSalts')]
    public function testProductionRejectsInvalidSalt(string $salt): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Production requires a stable SECURITY_SALT value.');

        (new SecurityConfigurationValidator())->validate(false, $salt);
    }

    public static function invalidProductionSalts(): array
    {
        return [
            'missing' => [''],
            'placeholder' => ['__SALT__'],
        ];
    }

    public function testProductionAcceptsConfiguredSalt(): void
    {
        (new SecurityConfigurationValidator())->validate(
            false,
            'configured-value',
            'https://example.com',
        );

        $this->expectNotToPerformAssertions();
    }

    public function testProductionAcceptsTrustedProxyWithoutCanonicalUrl(): void
    {
        (new SecurityConfigurationValidator())->validate(
            false,
            'configured-value',
            '',
            true,
        );

        $this->expectNotToPerformAssertions();
    }

    public function testProductionRejectsMissingRequestUrlConfiguration(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Production requires APP_FULL_BASE_URL or APP_TRUSTED_PROXY=true.',
        );

        (new SecurityConfigurationValidator())->validate(
            false,
            'configured-value',
        );
    }

    public function testDebugModeAcceptsDevelopmentPlaceholder(): void
    {
        (new SecurityConfigurationValidator())->validate(true, '__SALT__');

        $this->expectNotToPerformAssertions();
    }
}
