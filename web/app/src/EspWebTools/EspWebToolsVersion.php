<?php

/**
 * GUI-Generic Builder
 * EspWebToolsVersion.php — wersja pakietu ESP Web Tools używanego na stronie
 *
 * Źródło: public/esp-web-tools/version.json zapisywany przez tools/esp-web-tools/build.sh;
 * bez niego numer wersji z samego pakietu (komunikat „ESP Web Tools X by …” w dialogu instalacji).
 *
 * @author Goral64
 */

namespace App\EspWebTools;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function file_get_contents;
use function glob;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function preg_match;

final class EspWebToolsVersion
{
    public const BUNDLE_DIR = '/public/esp-web-tools';

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {}

    /**
     * Numer wersji (np. 10.1.0) albo null, gdy nie da się go ustalić.
     */
    public function version(): ?string
    {
        return $this->details()['version'];
    }

    /**
     * @return array{version: ?string, describe: ?string, commit: ?string, commit_date: ?string}
     */
    public function details(): array
    {
        $details = ['version' => null, 'describe' => null, 'commit' => null, 'commit_date' => null];

        $file = $this->bundleDir() . '/version.json';
        if (is_file($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data)) {
                foreach ($details as $key => $_) {
                    $details[$key] = is_string($data[$key] ?? null) && $data[$key] !== '' ? $data[$key] : null;
                }
            }
        }

        if ($details['version'] === null) {
            foreach (glob($this->bundleDir() . '/install-dialog-*.js') ?: [] as $dialog) {
                if (preg_match('/ESP Web Tools (\S+) by /', (string) file_get_contents($dialog), $match) === 1) {
                    $details['version'] = $match[1];
                }
            }
        }

        return $details;
    }

    private function bundleDir(): string
    {
        return $this->projectDir . self::BUNDLE_DIR;
    }
}
