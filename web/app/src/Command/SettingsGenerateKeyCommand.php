<?php

/**
 * GUI-Generic Builder
 * SettingsGenerateKeyCommand.php — nowy klucz szyfrowania sekretów (SETTINGS_ENCRYPTION_KEY)
 * @author Goral64
 */

namespace App\Command;

use App\Settings\SecretCipher;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:settings:generate-key',
    description: 'Generuje klucz SETTINGS_ENCRYPTION_KEY do pliku .env (nie zapisuje go)',
)]
class SettingsGenerateKeyCommand extends Command
{
    public function __construct(
        private readonly SecretCipher $cipher,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->cipher->isAvailable()) {
            (new SymfonyStyle($input, $output))->getErrorStyle()->writeln('UWAGA: klucz jest już ustawiony — nowy klucz uniemożliwi odczyt zapisanych sekretów.');
        }
        $output->writeln('SETTINGS_ENCRYPTION_KEY=' . SecretCipher::generateKey());

        return Command::SUCCESS;
    }
}
