<?php
/**
 * GUI-Generic Builder
 * NotifyBuildErrorsCommand.php — wysyła powiadomienia email o nowych błędach kompilacji
 * Deduplikacja: jeden email na unikalną parę (gui_ver, sygnatura błędu).
 * @author Goral64
 */

namespace App\Command;

use App\Entity\BuildErrorNotification;
use App\Notification\MailSubject;
use App\Repository\BuildErrorNotificationRepository;
use App\Repository\FirmwareBuildVersionRepository;
use App\Service\BuildDataReader;
use App\Service\ErrorSignatureService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;

use function array_slice;
use function count;
use function implode;

#[AsCommand(
    name: 'app:build:notify-errors',
    description: 'Wysyła powiadomienia email o nowych błędach kompilacji (deduplikacja per gui_ver + sygnatura)',
)]
class NotifyBuildErrorsCommand extends Command
{
    public function __construct(
        private readonly FirmwareBuildVersionRepository $versionRepository,
        private readonly BuildErrorNotificationRepository $notificationRepository,
        private readonly ErrorSignatureService $signatureService,
        private readonly BuildDataReader $buildData,
        private readonly MailSubject $subjects,
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
        #[Autowire('%env(setting:MAIL_FROM)%')] private readonly string $mailerFrom,
        #[Autowire('%env(setting:MAIL_TO)%')] private readonly string $mailerTo,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tryb testowy — bez wysyłania emaili i zapisu do bazy');
        $this->addOption('mark-as-notified', null, InputOption::VALUE_NONE, 'Oblicz sygnatury i zapisz jako powiadomione BEZ wysyłki (jednorazowa inicjalizacja)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io             = new SymfonyStyle($input, $output);
        $dryRun         = (bool) $input->getOption('dry-run');
        $markAsNotified = (bool) $input->getOption('mark-as-notified');

        if ($dryRun) {
            $io->note('Tryb testowy (dry-run) — brak wysyłki i zapisu');
        }
        if ($markAsNotified) {
            $io->note('Tryb --mark-as-notified — zapis sygnatur bez wysyłki emaili');
        }

        // Pobierz wszystkie wersje z błędem, pogrupowane po (gui_ver, error_signature)
        $errorVersions = $this->versionRepository->findAllWithStatus('error');

        if (empty($errorVersions)) {
            $io->text('Brak błędów kompilacji do powiadomienia.');
            return Command::SUCCESS;
        }

        // Grupuj po (guiVer, errorSignature)
        $groups = [];
        foreach ($errorVersions as $version) {
            // Kompilacja porzucona po kolejnych przerwaniach — to nie błąd kodu; administrator dostał osobne powiadomienie
            if ($version->getErrorSignature() === BuildInterruptedCommand::ERROR_SIGNATURE) {
                continue;
            }
            // Pełny log zapisuje app:build:set-status tuż po kompilacji. Plik na dysku jest tylko zapasem:
            // app:maintenance:clear-errors usuwa go razem z katalogiem, więc nie można na nim polegać.
            $logContent = $version->getErrorLog() ?? $this->buildData->forPath($version->getPath());
            if ($logContent === null) {
                // Błędy sprzed zapisu logów w bazie — bez treści nie da się ich pogrupować ani opisać
                continue;
            }

            $signature = $version->getErrorSignature() ?? $this->signatureService->computeSignature($logContent);

            // Utrwal w bazie to, co udało się jeszcze odczytać z pliku
            if (!$dryRun && ($version->getErrorSignature() === null || $version->getErrorLog() === null)) {
                $version->setErrorSignature($signature)->setErrorLog($logContent);
                $this->versionRepository->save($version);
            }

            $key = $version->getGuiVer() . '|' . $signature;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'guiVer'      => $version->getGuiVer(),
                    'builderVer'  => $version->getBuilderVer(),
                    'signature'   => $signature,
                    'excerpt'     => $this->signatureService->excerpt($logContent),
                    'hashes'      => [],
                ];
            }
            $groups[$key]['hashes'][] = $version->getHash();
        }

        $sent   = 0;
        $skipped = 0;

        foreach ($groups as $group) {
            $notification = new BuildErrorNotification(
                $group['guiVer'],
                $group['signature'],
                $group['excerpt'],
            );

            if ($dryRun) {
                $alreadySent = $this->notificationRepository->existsByGuiVerAndSignature(
                    $group['guiVer'],
                    $group['signature'],
                );
                if ($alreadySent) {
                    $skipped++;
                    continue;
                }
                $io->text(sprintf(
                    '[dry-run] Wysłałbym email: gui_ver=%s | sig=%s | hashe=%d',
                    $group['guiVer'],
                    $group['signature'],
                    count($group['hashes']),
                ));
                $sent++;
                continue;
            }

            // Sprawdź czy już powiadomiono (bez rzucania wyjątku przez UNIQUE constraint)
            if ($this->notificationRepository->existsByGuiVerAndSignature($group['guiVer'], $group['signature'])) {
                $skipped++;
                continue;
            }

            if (!$markAsNotified) {
                // Wyślij najpierw — jeśli wysyłka się nie powiedzie, nie zapisujemy do DB
                // żeby następny run mógł spróbować ponownie
                $this->sendEmail($group);
            }

            $this->notificationRepository->saveIfNew($notification);
            $sent++;

            if ($markAsNotified) {
                $io->text(sprintf(
                    'Oznaczono jako powiadomione (bez wysyłki): gui_ver=%s | sig=%s | hashe: %d',
                    $group['guiVer'],
                    $group['signature'],
                    count($group['hashes']),
                ));
                continue;
            }

            $io->text(sprintf(
                'Wysłano email: gui_ver=%s | sig=%s | hashe: %s',
                $group['guiVer'],
                $group['signature'],
                implode(', ', array_slice($group['hashes'], 0, 3)) . (count($group['hashes']) > 3 ? '...' : ''),
            ));
        }

        $label = $markAsNotified ? 'Oznaczono bez wysyłki' : 'Wysłano powiadomień';
        if ($sent > 0) {
            $io->success("$label: $sent | pominięto (duplikaty): $skipped");
        } else {
            $io->text("Brak nowych błędów | pominięto duplikatów: $skipped");
        }

        return Command::SUCCESS;
    }

    private function sendEmail(array $group): void
    {
        $html = $this->twig->render('email/build_error.html.twig', [
            'guiVer'       => $group['guiVer'],
            'builderVer'   => $group['builderVer'],
            'errorCount'   => count($group['hashes']),
            'exampleHashes' => array_slice($group['hashes'], 0, 5),
            'errorExcerpt'  => $group['excerpt'],
        ]);

        $recipients = [];
        foreach (explode(',', $this->mailerTo) as $addr) {
            $addr = trim($addr);
            if ($addr !== '') {
                $recipients[] = new Address($addr);
            }
        }

        $email = new Email()
            ->from(new Address($this->mailerFrom, 'GUI-Generic Builder'))
            ->to(...$recipients)
            ->subject($this->subjects->with(sprintf('Błąd kompilacji GUI-Generic %s', $group['guiVer'])))
            ->html($html);

        $this->mailer->send($email);
    }
}
