<?php

/**
 * GUI-Generic Builder
 * PlatformioCli.php — polecenia w kontenerze platformio (docker exec)
 * Wymaga dostępu do Dockera — działa w kontenerze scheduler, nie w web.
 * @author Goral64
 */

namespace App\Platformio;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

use function trim;

// Bez „final” — testy podmieniają wywołania PlatformIO atrapą
class PlatformioCli
{
    private const TIMEOUT = 600;

    public function __construct(
        #[Autowire('%env(default::DOCKER_PREFIX)%')]
        private readonly ?string $dockerPrefix,
    ) {}

    public function container(): string
    {
        if ($this->dockerPrefix === null || $this->dockerPrefix === '') {
            throw new \RuntimeException('Brak zmiennej DOCKER_PREFIX — nie wiadomo, w którym kontenerze uruchomić PlatformIO');
        }

        return $this->dockerPrefix . '_platformio';
    }

    /**
     * Polecenie powłoki w kontenerze platformio (ze zmiennymi środowiskowymi tego kontenera).
     */
    public function shell(string $command, int $timeout = self::TIMEOUT): string
    {
        $process = new Process(['docker', 'exec', $this->container(), 'sh', '-c', $command], null, null, null, $timeout);
        $process->run();
        if (!$process->isSuccessful()) {
            throw new \RuntimeException(trim('docker exec ' . $this->container() . ': ' . $process->getErrorOutput() . ' ' . $process->getOutput()));
        }

        return $process->getOutput();
    }

    /**
     * Polecenie powłoki w kontenerze platformio w tle (docker exec -d) — bez czekania na wynik.
     */
    public function detached(string $command): void
    {
        $process = new Process(['docker', 'exec', '-d', $this->container(), 'sh', '-c', $command], null, null, null, 60);
        $process->run();
        if (!$process->isSuccessful()) {
            throw new \RuntimeException(trim('docker exec -d ' . $this->container() . ': ' . $process->getErrorOutput()));
        }
    }
}
