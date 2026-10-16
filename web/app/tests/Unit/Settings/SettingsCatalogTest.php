<?php

declare(strict_types=1);

namespace Tests\Unit\Settings;

use App\Settings\Section\BuilderSettings;
use App\Settings\Section\CompileSettings;
use App\Settings\Section\GithubSettings;
use App\Settings\Section\MailSettings;
use App\Settings\Section\RecaptchaSettings;
use App\Settings\Section\ScheduleSettings;
use App\Settings\SettingDefinition;
use App\Settings\SettingsCatalog;
use App\Settings\SettingsSectionInterface;
use App\Settings\SettingValidator;
use App\Settings\UnknownSettingException;
use PHPUnit\Framework\TestCase;

final class SettingsCatalogTest extends TestCase
{
    public function testGroupsAreOrderedByPosition(): void
    {
        $catalog = new SettingsCatalog([
            new ScheduleSettings(),
            new MailSettings(),
            new GithubSettings(),
            new RecaptchaSettings(),
            new CompileSettings(),
            new BuilderSettings(),
        ]);

        self::assertSame(['github', 'builder', 'compile', 'mail', 'recaptcha', 'schedule'], array_keys($catalog->groups()));
    }

    public function testDefaultsPassValidation(): void
    {
        $catalog = new SettingsCatalog([
            new GithubSettings(),
            new BuilderSettings(),
            new CompileSettings(),
            new MailSettings(),
            new RecaptchaSettings(),
            new ScheduleSettings(),
        ]);
        $validator = new SettingValidator();

        foreach ($catalog->all() as $definition) {
            if ($definition->required && $definition->default === '') {
                continue;
            }
            self::assertSame($definition->default, $validator->normalize($definition, $definition->default), $definition->key);
        }
    }

    public function testKeyFromEnvName(): void
    {
        $catalog = new SettingsCatalog([new CompileSettings(), new MailSettings()]);

        self::assertSame('mail.dsn', $catalog->keyFromEnvName('MAIL_DSN'));
        self::assertSame('compile.timeout_test', $catalog->keyFromEnvName('COMPILE_TIMEOUT_TEST'));
        $this->expectException(UnknownSettingException::class);
        $catalog->keyFromEnvName('MAIL_NIEZNANE');
    }

    public function testRejectsDuplicateKeys(): void
    {
        $this->expectException(\LogicException::class);
        new SettingsCatalog([new MailSettings(), self::section('mail', [new SettingDefinition('mail.dsn', 'duplikat')])]);
    }

    public function testRejectsKeyOutsideGroup(): void
    {
        $this->expectException(\LogicException::class);
        new SettingsCatalog([self::section('mail', [new SettingDefinition('github.inne', 'obcy klucz')])]);
    }

    /**
     * @param list<SettingDefinition> $definitions
     */
    private static function section(string $group, array $definitions): SettingsSectionInterface
    {
        return new class ($group, $definitions) implements SettingsSectionInterface {
            /**
             * @param list<SettingDefinition> $definitions
             */
            public function __construct(private string $group, private array $definitions) {}

            public function getGroup(): string
            {
                return $this->group;
            }

            public function getPosition(): int
            {
                return 100;
            }

            public function getLabel(): string
            {
                return $this->group;
            }

            public function getDefinitions(): array
            {
                return $this->definitions;
            }
        };
    }
}
