<?php

/**
 * GUI-Generic Builder
 * ArduinoCli.php — polecenia w kontenerze arduino_cli (docker exec)
 * Wymaga dostępu do Dockera — działa w kontenerze scheduler, nie w web.
 * @author Goral64
 */

namespace App\Arduino;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

use function is_array;
use function json_decode;
use function trim;

// Bez „final” — testy podmieniają wywołania arduino-cli atrapą
class ArduinoCli
{
    private const TIMEOUT = 600;

    public function __construct(
        #[Autowire('%env(default::DOCKER_PREFIX)%')]
        private readonly ?string $dockerPrefix,
    ) {}

    public function container(): string
    {
        if ($this->dockerPrefix === null || $this->dockerPrefix === '') {
            throw new \RuntimeException('Brak zmiennej DOCKER_PREFIX — nie wiadomo, w którym kontenerze uruchomić arduino-cli');
        }

        return $this->dockerPrefix . '_arduino_cli';
    }

    /**
     * Wynik polecenia arduino-cli w formacie JSON.
     *
     * @param list<string> $arguments
     * @return array<mixed>
     */
    public function json(array $arguments): array
    {
        $data = json_decode($this->exec(['arduino-cli', ...$arguments, '--format', 'json']), true);
        if (!is_array($data)) {
            throw new \RuntimeException('arduino-cli ' . ($arguments[0] ?? '') . ': nieprawidłowy JSON');
        }

        return $data;
    }

    /**
     * Polecenie powłoki w kontenerze arduino_cli (ze zmiennymi środowiskowymi tego kontenera).
     */
    public function shell(string $command, int $timeout = self::TIMEOUT): string
    {
        return $this->exec(['sh', '-c', $command], $timeout);
    }

    /**
     * @param list<string> $command
     */
    private function exec(array $command, int $timeout = self::TIMEOUT): string
    {
        $process = new Process(['docker', 'exec', $this->container(), ...$command], null, null, null, $timeout);
        $process->run();
        if (!$process->isSuccessful()) {
            throw new \RuntimeException(trim('docker exec ' . $this->container() . ': ' . $process->getErrorOutput() . ' ' . $process->getOutput()));
        }

        return $process->getOutput();
    }
}
