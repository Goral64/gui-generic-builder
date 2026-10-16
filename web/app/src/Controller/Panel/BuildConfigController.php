<?php

/**
 * GUI-Generic Builder
 * BuildConfigController.php — podgląd konfiguracji budowy kontenerów (.env, tylko do odczytu)
 * @author Goral64
 */

namespace App\Controller\Panel;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function file_get_contents;
use function is_readable;
use function ksort;
use function preg_match;
use function str_repeat;
use function min;
use function strlen;

class BuildConfigController extends AbstractController
{
    // Plik .env projektu montowany do kontenera tylko do odczytu (docker-compose.yml)
    private const BUILD_ENV_FILE = '/run/ggb/build.env';

    // Wartości ukrywane w podglądzie
    private const SECRET_PATTERN = '/(PASSWORD|SECRET|TOKEN|KEY|MAILER_DSN)/i';

    #[Route('/env', name: 'panel_build_config', methods: ['GET'])]
    public function index(): Response
    {
        $available = is_readable(self::BUILD_ENV_FILE);
        $values = [];
        if ($available) {
            /** @var array<string, string> $values */
            $values = (new Dotenv())->parse((string) file_get_contents(self::BUILD_ENV_FILE), self::BUILD_ENV_FILE);
            foreach ($values as $name => $value) {
                if (preg_match(self::SECRET_PATTERN, $name) === 1 && $value !== '') {
                    $values[$name] = str_repeat('•', min(strlen($value), 12)) . ' (ukryte)';
                }
            }
            ksort($values);
        }

        return $this->render('panel/build_config.html.twig', [
            'available' => $available,
            'values' => $values,
            'file' => self::BUILD_ENV_FILE,
        ]);
    }
}
