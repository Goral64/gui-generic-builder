<?php

/**
 * GUI-Generic Builder
 * MailSubject.php — temat maila z nazwą instalacji, np. „[GGB produkcja] Zmiana konfiguracji”
 * Pozwala odróżnić wiadomości z kilku instalacji (stara/nowa wersja, test/produkcja).
 * @author Goral64
 */

namespace App\Notification;

use App\Settings\SettingsProvider;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function trim;

class MailSubject
{
    /** Gdy nie ma ani ustawienia, ani nazwy projektu */
    private const DEFAULT_NAME = 'GGB';

    public function __construct(
        private readonly SettingsProvider $settings,
        #[Autowire('%env(default::DOCKER_PREFIX)%')]
        private readonly ?string $projectName = null,
    ) {}

    /**
     * Nazwa instalacji: ustawienie mail.instance_name, a gdy puste — nazwa projektu Docker Compose.
     */
    public function instanceName(): string
    {
        $name = trim($this->settings->get('mail.instance_name'));
        if ($name !== '') {
            return $name;
        }
        $project = trim((string) $this->projectName);

        return $project !== '' ? $project : self::DEFAULT_NAME;
    }

    public function with(string $subject): string
    {
        return '[' . $this->instanceName() . '] ' . $subject;
    }
}
