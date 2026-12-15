<?php

/**
 * GUI-Generic Builder
 * PioBuildScript.php — skrypt kolejki kompilujący zamówienie przez PlatformIO (kontener platformio)
 *
 * Odpowiednik skryptu arduino-cli z Build::buildBin(): te same znaczniki i informacje w wyjściu, te same pliki
 * w katalogu wersji (GUI-Generic.ino.bin; dla ESP32 także bootloader.bin, partitions.bin, boot_app0.bin
 * i GUI-Generic.merged.bin) oraz error.log / status.log — app:build:set-status i manifest ESP Web Tools działają
 * bez zmian. Wiersz „-b <fqbn>” w komentarzu czyta manifest (rodzina układu, adres bootloadera), a wiersz
 * „merge_bin --flash_size …” — README paczki ESP32 (Build::esp32Readme()).
 * Obraz scalony to firmware.factory.bin z PlatformIO — z ustawieniami pamięci z platformio.ini firmware.
 *
 * @author Goral64
 */

namespace App\Platformio;

use App\Firmware\PartitionTable;
use App\Firmware\ShellWord;

use function dirname;
use function escapeshellarg;

final readonly class PioBuildScript
{
    /** Pierwszy wiersz po shebangu — po nim kolejka rozpoznaje kontener kompilacji */
    public const ENGINE_LINE = '# Silnik: platformio';

    /** Pomocnik w kontenerze platformio (platformio/scripts montowany jako /ggb) */
    public const HELPER = '/ggb/ggb_env.py';

    /** Pomocnik wariantów bibliotek ESP-IDF dla środowisk z custom_sdkconfig (SdkVariants) */
    public const SDK_HELPER = '/ggb/ggb_sdk.py';

    /**
     * @param string $script ścieżka skryptu w kolejce (<katalog danych>/<hash>.sh)
     * @param string $output katalog wersji zamówienia
     * @param string $project katalog roboczy kopii źródeł
     * @param string $snapshot źródła zamówienia rozpakowane przez kolejkę
     * @param string $sourceDir bieżące źródła trybu (zapasowo)
     * @param string $fqbn płytka arduino-cli z opcjami (rozmiar pamięci, Zigbee, FlashSize)
     * @param string $partitions tabela partycji firmware względem źródeł (partitions/<plik>.csv) albo ''
     * @param string $flags flagi zamówienia (opcje, język)
     */
    public function __construct(
        public string $script,
        public string $output,
        public string $project,
        public string $snapshot,
        public string $sourceDir,
        public string $commit,
        public bool $testMode,
        public string $environment,
        public string $fqbn,
        public string $partitions,
        public string $flags,
        public string $version,
        public string $optionsHash,
        public string $builderHost,
        public string $board,
        public string $boardName,
        public string $jsonBoard,
        public string $jsonDefinition,
        public string $guid,
        public string $flashSize = '',
        public string $bootloaderOffset = '',
        // Wiersze skryptu ustawiające JOBS (CompileLimit::jobsShell()); puste = domyślna PlatformIO (liczba rdzeni)
        public string $jobs = '',
        // Katalog wariantów bibliotek ESP-IDF (SdkVariants) dla środowisk z custom_sdkconfig; puste = bez wariantów
        public string $sdkRoot = '',
    ) {}

    public function render(): string
    {
        $sh = $this->script;
        $output = $this->output;
        $project = $this->project;
        $helper = 'python3 ' . self::HELPER . ' --project ' . escapeshellarg($project)
            . ' --env ' . escapeshellarg($this->environment)
            . ' --fqbn ' . escapeshellarg($this->fqbn)
            // Z „=” — wartość zaczynająca się od „-D” bez spacji argparse wziąłby za opcję
            . ' --flags=' . escapeshellarg($this->flags)
            . ' --version ' . escapeshellarg($this->version)
            . ' --hash ' . escapeshellarg($this->optionsHash)
            . ($this->builderHost !== '' ? ' --host ' . escapeshellarg($this->builderHost) : '')
            . ($this->partitions !== '' ? ' --partitions ' . escapeshellarg($this->partitions) : '')
            // Warianty bibliotek ESP-IDF: środowisko z custom_sdkconfig kompiluje się na gotowym wariancie albo bez
            // custom_sdkconfig (bez przebudowy wspólnego pakietu frameworka w trakcie zamówienia)
            . ($this->sdkRoot !== '' ? ' --sdk ' . escapeshellarg($this->sdkRoot) : '');
        // Rozmiar pamięci i adres bootloadera obrazu ESP32 w formacie wiersza merge_bin skryptu arduino-cli
        $merge = $this->flashSize !== '' ? "# Obraz scalony (firmware.factory.bin) jak merge_bin --flash_size {$this->flashSize} {$this->bootloaderOffset} \n" : '';
        $cmd = "#!/bin/bash
" . self::ENGINE_LINE . "
[ -f {$sh} ] && mv {$sh} {$sh}.run
# Płytka zamówienia: -b {$this->fqbn}
{$merge}# Źródła zamówienia: commit rozpakowany przez kolejkę; bez niego — bieżące źródła trybu
ZRODLA_COMMIT={$this->commit}
ZRODLA={$this->snapshot}
[ -d \"\${ZRODLA}/src\" ] || ZRODLA={$this->sourceDir}";
        if ($this->testMode) {
            $cmd .= "
rm -rf {$output}";
        }
        $cmd .= "
rm -rf {$project}
mkdir -p {$project}
tar -C \"\${ZRODLA}\" --exclude=.git --exclude=.pio -cf - . | tar -C {$project} -xf -
cd {$project}" . ($this->jobs !== '' ? "\n{$this->jobs}" : '') . "
{ {$helper} && pio run -e ggb" . ($this->jobs !== '' ? ' -j ${JOBS}' : '') . "; } > status.log 2>error.log
EXIT_CODE=$?
" . PartitionTable::imageSizeCheck('.pio/build/ggb/firmware.bin', '.pio/build/ggb/partitions.bin') . "
echo xxxxxxxxxxxxxxxxxx
echo OUTPUT {$output}
echo BOARD {$this->board}
echo BOARD_NAME " . ShellWord::quote($this->boardName) . "
echo TEMPLATE_JSON " . ShellWord::quote($this->jsonBoard) . "
echo JSON_DEFINITION " . ShellWord::quote($this->jsonDefinition) . "
echo OPTIONS {$this->flags}
if [ \${EXIT_CODE} -ne 0 ]
then
	mkdir -p {$output}
	# Komunikaty kompilatora PlatformIO wypisuje na stdout (status.log)
	cat status.log error.log > error.full.log 2>/dev/null
	mv error.full.log error.log
	sed 's#/root/##g' -i error.log
	sed 's#" . dirname($project) . "/##g' -i error.log
	cat error.log
	echo xxxxxxxxxxxxxxxxxx >> error.log
	echo BOARD {$this->board} >> error.log
	echo BOARD_NAME " . ShellWord::quote($this->boardName) . " >> error.log
	echo TEMPLATE_JSON " . ShellWord::quote($this->jsonBoard) . " >> error.log
	echo JSON_DEFINITION " . ShellWord::quote($this->jsonDefinition) . " >> error.log
	echo OPTIONS {$this->flags} | fold -s -w160 >> error.log
	mv error.log {$output}/
else
	BUILD=.pio/build/ggb
	mkdir -p {$output}
	cp \${BUILD}/firmware.bin {$output}/GUI-Generic.ino.bin
	if [ -f \"\${BUILD}/partitions.bin\" ]; then
		cp \${BUILD}/partitions.bin {$output}/partitions.bin
		cp \${BUILD}/bootloader.bin {$output}/bootloader.bin
		# boot_app0.bin z rdzenia Arduino ESP32 w pakietach PlatformIO
		BOOTAPP0=\$(ls ~/.platformio/packages/framework-arduinoespressif32*/tools/partitions/boot_app0.bin 2>/dev/null | head -1)
		[ -n \"\${BOOTAPP0}\" ] && cp \"\${BOOTAPP0}\" {$output}/boot_app0.bin
		[ -f \"\${BUILD}/firmware.factory.bin\" ] && cp \${BUILD}/firmware.factory.bin {$output}/GUI-Generic.merged.bin
	fi
	cat status.log
	echo \"GUID: {$this->guid}\" > status.log
";
        if ($this->jsonDefinition !== '') {
            $cmd .= "	echo '' >> status.log
	echo 'JSON definition:' >> status.log
	echo " . escapeshellarg($this->jsonDefinition) . " >> status.log
";
        }
        $cmd .= "	mv status.log {$output}/
fi
if [ -f \"{$sh}.run\" ]; then
	mv {$sh}.run {$output}/cmd.sh
fi
cd /
rm -rf {$project} {$this->snapshot}
chmod -R 777 " . dirname($output, 2) . "
echo xxxxxxxxxxxxxxxxxx
";

        return $cmd;
    }
}
