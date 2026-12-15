<?php

/**
 * GUI-Generic Builder
 * ArduinoBuildScript.php — skrypt kolejki kompilujący zamówienie przez arduino-cli (kontener arduino-cli)
 *
 * Skrypt kopiuje źródła zamówienia do katalogu roboczego, kompiluje szkic i zostawia w katalogu wersji
 * GUI-Generic.ino.bin (dla ESP32 także bootloader.bin, partitions.bin, boot_app0.bin i GUI-Generic.merged.bin) oraz status.log
 * albo error.log. Wiersze między znacznikami „xxxxxxxxxxxxxxxxxx” czyta app:build:set-status, a wiersz „-b <fqbn>”
 * — manifest ESP Web Tools i nazwa pobieranego pliku. Każda zmiana tekstu może zmienić firmware albo jego obsługę:
 * pilnuje tego BuildScriptRevisionTest.
 *
 * @author Goral64
 */

declare(strict_types=1);

namespace App\Firmware;

use function dirname;
use function escapeshellarg;

use const ARDUINO_DATA_DIR;
use const DATA_DIR;
use const ESP32_BOOTAPP0;
use const ESP32_BOOTAPP0_FILE;
use const GUI_GENERIC;

final readonly class ArduinoBuildScript
{
    /**
     * @param string $script ścieżka skryptu w kolejce (<katalog danych>/<hash>.sh)
     * @param string $output katalog wersji zamówienia
     * @param string $hash ścieżka wersji z „_” zamiast „/” — przyrostek katalogu roboczego i nazwy szkicu
     * @param string $snapshot źródła zamówienia rozpakowane przez kolejkę
     * @param string $sourceDir bieżące źródła trybu (zapasowo)
     * @param string $libraries biblioteki firmware dla --library, po przecinku (może być puste)
     * @param string $partitionsCopy wiersz kopiujący tabelę partycji firmware do szkicu albo ''
     * @param string $fqbn płytka z opcjami (rozmiar pamięci, taktowanie, Zigbee, FlashSize)
     * @param string $properties właściwości budowania (--build-property …) z flagami zamówienia
     * @param string $flags flagi zamówienia wypisywane w dzienniku
     * @param string $esptoolDir katalog esptool zainstalowanego rdzenia ESP32 ('' = najnowszy na dysku)
     * @param string $chip układ dla esptool merge_bin
     * @param string $jobs wiersze skryptu ustawiające JOBS (CompileLimit::jobsShell())
     * @param string $sdkLibraries katalog układu w bibliotekach ESP-IDF wariantu środowiska z custom_sdkconfig
     *                             (SdkVariants) albo '' — biblioteki rdzenia
     * @param string $coreLibraries versions.txt bibliotek ESP-IDF rdzenia arduino-cli; wariant tylko przy tej samej
     *                              wersji ESP-IDF
     */
    public function __construct(
        public string $script,
        public string $output,
        public string $hash,
        public string $snapshot,
        public string $sourceDir,
        public string $commit,
        public bool $testMode,
        public string $libraries,
        public string $partitionsCopy,
        public string $fqbn,
        public string $properties,
        public string $flags,
        public string $board,
        public string $boardName,
        public string $jsonBoard,
        public string $jsonDefinition,
        public string $guid,
        public string $esptoolDir,
        public string $chip,
        public string $flashSize,
        public string $bootloaderOffset,
        public string $jobs,
        public string $sdkLibraries = '',
        public string $coreLibraries = '',
    ) {}

    public function render(): string
    {
        // Zadanie przejmuje automation (zmiana nazwy na .run przed uruchomieniem); tu tylko dla zgodności ze starszym
        // skryptem kolejki
        $cmd = "#!/bin/bash
[ -f {$this->script} ] && mv {$this->script} {$this->script}.run
# Źródła zamówienia: commit rozpakowany przez kolejkę; bez niego (zadanie sprzed zmiany, błąd rozpakowania) —
# bieżące źródła trybu
ZRODLA_COMMIT={$this->commit}
ZRODLA={$this->snapshot}
[ -d \"\${ZRODLA}/src\" ] || ZRODLA={$this->sourceDir}";
        if ($this->testMode) {
            $cmd .= "
rm -rf {$this->output}";
        }
        $cmd .= "
cp -r \${ZRODLA}/src " . GUI_GENERIC . "_{$this->hash}
cp -r \${ZRODLA}/lib " . GUI_GENERIC . "_{$this->hash}/libraries{$this->partitionsCopy}
cd " . GUI_GENERIC . "_{$this->hash}
if [ -f \"" . GUI_GENERIC . "_{$this->hash}/GUI-Generic.ino\" ]; then
	mv " . GUI_GENERIC . "_{$this->hash}/GUI-Generic.ino " . GUI_GENERIC . "_{$this->hash}/GUI-Generic_{$this->hash}.ino
elif [ -f \"" . GUI_GENERIC . "_{$this->hash}/main.cpp\" ]; then
	mv " . GUI_GENERIC . "_{$this->hash}/main.cpp " . GUI_GENERIC . "_{$this->hash}/GUI-Generic_{$this->hash}.ino
fi
{$this->jobs}" . $this->sdkCheck() . "
arduino-cli compile --no-color --quiet --clean -e --jobs \${JOBS} " . ($this->libraries ? "--library \"$this->libraries\" " : '') . "--libraries \"" . GUI_GENERIC . "_{$this->hash}/libraries\" -b {$this->fqbn}{$this->properties}" . ($this->sdkLibraries !== '' ? ' ${SDK_PROPERTY}' : '') . " --output-dir {$this->output} . > status.log 2>error.log
EXIT_CODE=$?
" . PartitionTable::imageSizeCheck("{$this->output}/GUI-Generic_{$this->hash}.ino.bin", "{$this->output}/GUI-Generic_{$this->hash}.ino.partitions.bin") . "
echo xxxxxxxxxxxxxxxxxx
echo OUTPUT {$this->output}
echo BOARD {$this->board}
echo BOARD_NAME " . ShellWord::quote($this->boardName) . "
echo TEMPLATE_JSON " . ShellWord::quote($this->jsonBoard) . "
echo JSON_DEFINITION " . ShellWord::quote($this->jsonDefinition) . "
echo OPTIONS {$this->flags}
if [ \${EXIT_CODE} -ne 0 ]
then
	mkdir -p {$this->output}
	# Obraz za duży na partycję aplikacji — pliki kompilacji nie mogą zostać w katalogu wersji
	rm -f {$this->output}/GUI-Generic_{$this->hash}.ino.*
	# Komunikaty kompilatora trafiają na stdout (status.log) — bez nich error.log zawierał tylko „exit status 1”
	if [ -f \"status.log\" ] || [ -f \"error.log\" ]; then
		cat status.log error.log > error.full.log 2>/dev/null
		mv error.full.log error.log
	fi
	if [ -f \"error.log\" ]; then
		sed 's#/root/##g' -i error.log
		sed 's#" . DATA_DIR . "/code/##g' -i error.log
		cat error.log
		echo xxxxxxxxxxxxxxxxxx >> error.log
		echo BOARD {$this->board} >> error.log
		echo BOARD_NAME " . ShellWord::quote($this->boardName) . " >> error.log
		echo TEMPLATE_JSON " . ShellWord::quote($this->jsonBoard) . " >> error.log
		echo JSON_DEFINITION " . ShellWord::quote($this->jsonDefinition) . " >> error.log
		echo OPTIONS {$this->flags} | fold -s -w160 >> error.log
		mv error.log {$this->output}/
	fi
else
	if [ -f \"{$this->output}/GUI-Generic_{$this->hash}.ino.bin\" ]; then
		rm -f {$this->output}/GUI-Generic_{$this->hash}.ino.elf {$this->output}/GUI-Generic_{$this->hash}.ino.map
		if [ -f \"{$this->output}/GUI-Generic_{$this->hash}.ino.partitions.bin\" ]; then
			mv {$this->output}/GUI-Generic_{$this->hash}.ino.partitions.bin {$this->output}/partitions.bin
			cp " . ESP32_BOOTAPP0_FILE . " {$this->output}/" . ESP32_BOOTAPP0 . ".bin
			if [ -f \"{$this->output}/GUI-Generic_{$this->hash}.ino.bootloader.bin\" ]; then
				mv {$this->output}/GUI-Generic_{$this->hash}.ino.bootloader.bin {$this->output}/bootloader.bin
			fi
			if [ -f \"{$this->output}/GUI-Generic_{$this->hash}.ino.merged.bin\" ]; then
				mv {$this->output}/GUI-Generic_{$this->hash}.ino.merged.bin {$this->output}/GUI-Generic.compact.bin
			fi
		fi
		mv {$this->output}/GUI-Generic_{$this->hash}.ino.bin {$this->output}/GUI-Generic.ino.bin
		if [ -f \"{$this->output}/partitions.bin\" ]; then
			# esptool z zainstalowanego rdzenia ESP32 (wersja z katalogu płytek; zapasowo najnowsza na dysku)
			ESPTOOL_DIR=\"{$this->esptoolDir}\"
			[ -d \"\${ESPTOOL_DIR}\" ] || ESPTOOL_DIR=\$(ls -d " . ARDUINO_DATA_DIR . "/packages/esp32/tools/esptool_py/*/ | sort -V | tail -1)
			ESPTOOL=\"\${ESPTOOL_DIR%/}/esptool\"
			[ -x \"\${ESPTOOL}\" ] || ESPTOOL=\"\${ESPTOOL_DIR%/}/esptool.py\"
			\"\${ESPTOOL}\" --chip {$this->chip} merge_bin -o {$this->output}/GUI-Generic.merged.bin --flash_mode dio --flash_freq 80m --flash_size {$this->flashSize} {$this->bootloaderOffset} {$this->output}/bootloader.bin 0x8000 {$this->output}/partitions.bin 0xe000 {$this->output}/boot_app0.bin 0x10000 {$this->output}/GUI-Generic.ino.bin
		fi
	fi
    if [ -f \"status.log\" ]; then
	    cat status.log
	    echo \"GUID: {$this->guid}\" > status.log
";
        if ($this->jsonDefinition) {
            $cmd .= "	echo '' >> status.log
	    echo 'JSON definition:' >> status.log
	    echo " . escapeshellarg($this->jsonDefinition) . " >> status.log
";
        }
        $cmd .= "	mv status.log {$this->output}/
    fi
fi
if [ -f \"{$this->script}.run\" ]; then
	mv {$this->script}.run {$this->output}/cmd.sh
fi
rm -rf " . GUI_GENERIC . "_{$this->hash} {$this->snapshot}
chmod -R 777 " . dirname($this->output, 2) . "
echo xxxxxxxxxxxxxxxxxx
";

        return $cmd;
    }

    /**
     * Wiersze wybierające biblioteki ESP-IDF wariantu (SDK_PROPERTY), gdy wersja ESP-IDF wariantu i rdzenia
     * arduino-cli jest ta sama; inaczej biblioteki rdzenia. Bez wariantu — nic (skrypt jak dotąd).
     */
    private function sdkCheck(): string
    {
        if ($this->sdkLibraries === '') {
            return '';
        }
        $variant = escapeshellarg($this->sdkLibraries . '/versions.txt');
        $core = escapeshellarg($this->coreLibraries);

        return "
# Biblioteki ESP-IDF z custom_sdkconfig środowiska firmware (wariant), o ile ta sama wersja ESP-IDF co w rdzeniu
SDK_PROPERTY=''
SDK_IDF=$(grep '^esp-idf:' {$variant} 2>/dev/null)
if [ -n \"\${SDK_IDF}\" ] && grep -qxF \"\${SDK_IDF}\" {$core} 2>/dev/null; then
	SDK_PROPERTY=" . escapeshellarg('--build-property compiler.sdk.path=' . $this->sdkLibraries) . "
	echo \"Biblioteki ESP-IDF: wariant {$this->sdkLibraries}\"
else
	echo \"Biblioteki ESP-IDF: rdzeń (wariant z inną wersją ESP-IDF)\"
fi";
    }
}
