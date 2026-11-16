<?php

declare(strict_types=1);

namespace Tests\Unit\EspWebTools;

use PHPUnit\Framework\TestCase;

/**
 * Chroni ESP Web Tools (instalacja firmware z przeglądarki) przed przypadkowym usunięciem lub uszkodzeniem.
 * Pakiet budowany jest ze źródeł w submodule esp-web-tools/ skryptem tools/esp-web-tools/build.sh.
 */
final class EspWebToolsIntegrityTest extends TestCase
{
    private const APP = __DIR__ . '/../../..';
    private const BUNDLE = self::APP . '/public/esp-web-tools';
    private const ENTRY = 'install-button.js';

    public function testBundleAndAllImportedModulesExist(): void
    {
        self::assertFileExists(self::BUNDLE . '/' . self::ENTRY);

        $checked = [];
        $queue = [self::ENTRY];
        while ($queue !== []) {
            $file = array_shift($queue);
            if (isset($checked[$file])) {
                continue;
            }
            $checked[$file] = true;
            self::assertFileExists(self::BUNDLE . '/' . $file, "Brak modułu ESP Web Tools: {$file}");
            preg_match_all('#["\']\./([A-Za-z0-9_.-]+\.js)["\']#', (string) file_get_contents(self::BUNDLE . '/' . $file), $matches);
            foreach ($matches[1] as $imported) {
                $queue[] = $imported;
            }
        }

        // Informacja o wersji zapisywana przez tools/esp-web-tools/build.sh
        self::assertFileExists(self::BUNDLE . '/version.json');

        // Dialog instalacji i moduły układów ESP ładowane z install-button.js
        self::assertGreaterThan(10, count($checked), 'Pakiet ESP Web Tools wygląda na niepełny');
    }

    public function testPagesLoadInstallButton(): void
    {
        foreach (['templates/page/index.html.twig', 'templates/page/firmware.html.twig'] as $template) {
            self::assertStringContainsString(
                '/esp-web-tools/install-button.js',
                (string) file_get_contents(self::APP . '/' . $template),
                "{$template} nie ładuje ESP Web Tools",
            );
        }
        self::assertStringContainsString('<esp-web-install-button', (string) file_get_contents(self::APP . '/templates/base.html.twig'));
    }

    public function testScriptsSetManifest(): void
    {
        foreach (['public/scripts/script.js', 'public/scripts/esp-web-tools.js'] as $script) {
            self::assertMatchesRegularExpression('/\.manifest\s*=/', (string) file_get_contents(self::APP . '/' . $script), "{$script} nie ustawia manifestu");
        }
    }

    public function testManifestEndpointExists(): void
    {
        self::assertStringContainsString("request.query.has('manifest')", (string) file_get_contents(self::APP . '/config/routes.yaml'));
        self::assertStringContainsString('function manifest(', (string) file_get_contents(self::APP . '/src/Controller/FirmwareController.php'));

        self::assertStringContainsString('function getManifest(', (string) file_get_contents(self::APP . '/src/arduino_cli/Build.php'));
        $generator = (string) file_get_contents(self::APP . '/src/Firmware/FirmwareDelivery.php');
        self::assertStringContainsString('function manifest(', $generator);
        foreach (["'chipFamily'", "'parts'", "'improv'", "'new_install_prompt_erase'"] as $key) {
            self::assertStringContainsString($key, $generator, "Manifest ESP Web Tools bez klucza {$key}");
        }
    }
}
