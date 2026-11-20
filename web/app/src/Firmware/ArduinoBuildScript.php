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
use function str_starts_with;

use const ARDUINO_DATA_DIR;
use const DATA_DIR;
use const ESP32_BOOTAPP0;
use const ESP32_BOOTAPP0_FILE;
use const GUI_GENERIC;
use const GUI_VERSION;

final readonly class ArduinoBuildScript
{
    /**
     * @param string $script ścieżka skryptu w kolejce (<katalog danych>/<hash>.sh)
     * @param string $output katalog wersji zamówienia
     * @param string $hash ścieżka wersji z „_” zamiast „/” — przyrostek katalogu roboczego i nazwy szkicu
     * @param string $sourceDir bieżące źródła trybu (zapasowo)
     * @param string $libraries biblioteki firmware dla --library, po przecinku (może być puste)
     * @param string $flags flagi zamówienia wypisywane w dzienniku
     * @param string $esptoolDir katalog esptool zainstalowanego rdzenia ESP32 ('' = najnowszy na dysku)
     * @param string $chip układ dla esptool merge_bin
     * @param string $mode rodzina układu (ESP8266, ESP32…) — flaga -D w build.extra_flags
     * @param string $configOption flaga układu RISC-V albo
     * @param string $optionsHash GUID zamówienia wpisywany w firmware (OPTIONS_HASH)
     * @param string $jobs wiersze skryptu ustawiające JOBS (CompileLimit::jobsShell())
     */
    public function __construct(
        public string $script,
        public string $output,
        public string $hash,
        public string $sourceDir,
        public bool $testMode,
        public string $libraries,
        public string $flags,
        public string $board,
        public string $boardName,
        public string $jsonBoard,
        public string $jsonDefinition,
        public string $guid,
        public string $esptoolDir,
        public string $chip,
        public string $bootloaderOffset,
        public string $mode,
        public string $configOption,
        public string $optionsHash,
        public string $jobs,
    ) {}

    public function render(): string
    {
        // Zadanie przejmuje automation (zmiana nazwy na .run przed uruchomieniem); tu tylko dla zgodności ze starszym
        // skryptem kolejki
        $cmd = "#!/bin/bash
[ -f {$this->script} ] && mv {$this->script} {$this->script}.run";
        if ($this->testMode) {
            $cmd .= "
rm -rf {$this->output}";
        }
        $cmd .= '
cp -r ' . $this->sourceDir . '/src ' . GUI_GENERIC . "_{$this->hash}
cp -r " . $this->sourceDir . '/lib ' . GUI_GENERIC . "_{$this->hash}/libraries
cd " . GUI_GENERIC . "_{$this->hash}
if [ -f \"" . GUI_GENERIC . "_{$this->hash}/GUI-Generic.ino\" ]; then
	mv " . GUI_GENERIC . "_{$this->hash}/GUI-Generic.ino " . GUI_GENERIC . "_{$this->hash}/GUI-Generic_{$this->hash}.ino
elif [ -f \"" . GUI_GENERIC . "_{$this->hash}/main.cpp\" ]; then
	mv " . GUI_GENERIC . "_{$this->hash}/main.cpp " . GUI_GENERIC . "_{$this->hash}/GUI-Generic_{$this->hash}.ino
fi
{$this->jobs}
arduino-cli compile --no-color --quiet --clean -e --jobs \${JOBS} " . ($this->libraries ? "--library \"$this->libraries\" " : '') . "--libraries \"" . GUI_GENERIC . "_{$this->hash}/libraries\" -b {$this->board}" . (str_starts_with(
            $this->board,
            'esp8266',
        ) ? ',ssl=basic' : '') . " --build-property \"build.extra_flags=-D{$this->mode} {$this->configOption} '-DBUILD_VERSION=\\\"" . GUI_VERSION . "\\\"' '-DOPTIONS_HASH=\\\"{$this->optionsHash}\\\"' '-DPSTR_ALIGN=1'{$this->flags}\" --output-dir {$this->output} . > status.log 2>error.log
EXIT_CODE=$?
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
			\"\${ESPTOOL}\" --chip {$this->chip} merge_bin -o {$this->output}/GUI-Generic.merged.bin --flash_mode dio --flash_freq 80m --flash_size 4MB {$this->bootloaderOffset} {$this->output}/bootloader.bin 0x8000 {$this->output}/partitions.bin 0xe000 {$this->output}/boot_app0.bin 0x10000 {$this->output}/GUI-Generic.ino.bin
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
rm -rf " . GUI_GENERIC . "_{$this->hash}
chmod -R 777 " . dirname($this->output, 2) . "
echo xxxxxxxxxxxxxxxxxx
";

        return $cmd;
    }
}
