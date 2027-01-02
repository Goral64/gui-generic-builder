<?php

/**
 * GUI-Generic Builder
 * CheckDeviceAccessCommand.php — sprawdza, czy urządzenia dostają odpowiedź na pytanie o aktualizację
 * Problem nie jest błędem polecenia: o powiadomieniach decyduje DeviceAccessCheck (harmonogram wysyłałby je co przebieg).
 * @author Goral64
 */

namespace App\Command;

use App\Monitoring\DeviceAccessCheck;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:monitoring:device-access',
    description: 'Sprawdza, czy publiczny adres buildera odpowiada urządzeniom po http (ESP8266) i https (ESP32)',
)]
class CheckDeviceAccessCommand extends Command
{
    public function __construct(
        private readonly DeviceAccessCheck $check,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = $this->check->run();
        if ($result === null) {
            $output->writeln('Pominięto: brak adresu w monitoring.device_host albo trwa przerwa techniczna.');
        } else {
            $output->writeln($result['ok'] ? $result['message'] : "PROBLEM\n" . $result['message']);
        }

        return Command::SUCCESS;
    }
}
