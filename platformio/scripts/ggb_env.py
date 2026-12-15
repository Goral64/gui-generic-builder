#!/usr/bin/env python3
"""
GUI-Generic Builder
ggb_env.py — środowisko PlatformIO [env:ggb] dla zamówienia, dopisywane do platformio.ini kopii źródeł

Bazą jest środowisko firmware (extends): platforma, płytka, flagi rdzenia i ustawienia pamięci z platformio.ini.
Z zamówienia pochodzą opcje (SUPLA_*), język, wersja, hash i rozmiar pamięci. Opcje płytki z FQBN arduino-cli
(eesz, PartitionScheme, FlashSize, ZigbeeMode) tłumaczone są na ustawienia PlatformIO; nazwę pliku partycji
schematu podaje boards.txt rdzenia Arduino ESP32 z pakietów PlatformIO (ten sam plik czyta arduino-cli).

Biblioteki z lib/ źródeł, które spełniają zależności innych bibliotek z rejestru (library.json: „owner/name”),
dostają w kopii źródeł metadane pakietu (.piopm). Bez nich PlatformIO pobierał przy każdej kompilacji kopię
z rejestru (i potrzebował do tego sieci), choć kompilacja i tak używa biblioteki z lib/.

Środowisko z custom_sdkconfig (--sdk): zamówienie kompiluje się na gotowym wariancie bibliotek ESP-IDF z ggb_sdk.py
(packages_dir wariantu); bez gotowego wariantu custom_sdkconfig jest usuwane z kopii źródeł — przebudowa bibliotek
w trakcie zamówienia zmieniałaby wspólny pakiet frameworka dla wszystkich kompilacji.

Użycie: ggb_env.py --project <katalog> --env <środowisko firmware> --fqbn <fqbn> --flags <flagi zamówienia>
                   --version <BUILD_VERSION> --hash <OPTIONS_HASH> [--host <OTA_BUILDER_HOST>] [--partitions <plik>]
                   [--sdk <katalog wariantów bibliotek ESP-IDF>]
"""

import argparse
import glob
import json
import os
import re
import shlex
import shutil
import subprocess
import sys

# Flagi środowiska firmware, które ustala zamówienie
ORDER_DEFINES = re.compile(r'^-D\s*(SUPLA_\w+|BUILD_VERSION|UI_LANGUAGE|OPTIONS_HASH|ZIGBEE_MODE_\w+)\b')

# Flagi zamówienia pomijane: PIO_FRAMEWORK_* wybierają w PlatformIO wariant lwIP/SDK (decyduje firmware),
# FP_IN_IRON to literówka z builder.json (firmware ma FP_IN_IROM), CONFIG_IDF_TARGET_* ustawia rdzeń
SKIPPED_ORDER = re.compile(r'^(PIO_FRAMEWORK_\w+|FP_IN_IRON|CONFIG_IDF_TARGET_\w+)$')

FRAMEWORK_GLOB = os.path.expanduser('~/.platformio/packages/framework-arduinoespressif32*/boards.txt')


def define_name(flag):
    """Nazwa makra z flagi -DNAZWA=… albo -D NAZWA=…; None dla innych flag."""
    match = re.match(r'^-D\s*(\w+)', flag)
    return match.group(1) if match else None


def fqbn_options(fqbn):
    """Płytka i opcje z FQBN: esp32:esp32:d32:PartitionScheme=min_spiffs,FlashSize=8M → ('d32', {...})."""
    parts = fqbn.split(':')
    board = parts[2] if len(parts) > 2 else ''
    options = {}
    if len(parts) > 3 and parts[3]:
        for option in parts[3].split(','):
            key, _, value = option.partition('=')
            options[key] = value
    return board, options


def scheme_partitions(boards_txt, board, scheme):
    """Plik partycji schematu z boards.txt (<płytka>.menu.PartitionScheme.<schemat>.build.partitions)."""
    key = f'{board}.menu.PartitionScheme.{scheme}.build.partitions='
    for line in boards_txt.splitlines():
        if line.startswith(key):
            return line[len(key):].strip()
    return None


def build_flags(env_flags, order_flags, version, options_hash, host='', zigbee=False):
    """Flagi [env:ggb]: flagi środowiska firmware bez opcji zamówienia + flagi zamówienia + wersja i hash."""
    flags = [flag for flag in env_flags if not ORDER_DEFINES.match(flag)]
    names = {define_name(flag) for flag in flags} - {None}
    language = 'en'
    for token in shlex.split(order_flags):
        name = define_name(token)
        if name == 'UI_LANGUAGE':
            # Firmware oczekuje kodu bez cudzysłowów (-D UI_LANGUAGE=pl)
            language = token.split('=', 1)[1].strip('"\'') if '=' in token else language
            continue
        if name is None or SKIPPED_ORDER.match(name) or name in names:
            continue
        names.add(name)
        flags.append(token)
    flags.append(f'-D UI_LANGUAGE={language}')
    flags.append(f"-D BUILD_VERSION='\"{version}\"'")
    flags.append(f"-D OPTIONS_HASH='\"{options_hash}\"'")
    if host:
        flags.append(f"-D OTA_BUILDER_HOST='\"{host}\"'")
    if zigbee:
        flags.append('-D ZIGBEE_MODE_ZCZR')
    return flags


def environment(env_name, env_flags, fqbn, order_flags, version, options_hash, host='', partitions=None,
                boards_txt=''):
    """Wiersze sekcji [env:ggb]."""
    board, options = fqbn_options(fqbn)
    lines = ['[env:ggb]', f'extends = env:{env_name}',
             # Biblioteki są w lib/ źródeł — bez pobierania z rejestru w trakcie kompilacji
             'lib_deps =']
    if 'eesz' in options:
        lines.append(f"board_build.ldscript = eagle.flash.{options['eesz'].lower()}.ld")
    if partitions:
        lines.append(f'board_build.partitions = {partitions}')
    elif 'PartitionScheme' in options:
        csv = scheme_partitions(boards_txt, board, options['PartitionScheme'])
        if csv is None:
            raise ValueError(f"brak schematu partycji {options['PartitionScheme']} płytki {board} w boards.txt")
        lines.append(f'board_build.partitions = {csv}.csv')
    if 'FlashSize' in options:
        size = options['FlashSize'].upper().rstrip('B') + 'B'
        lines.append(f'board_build.flash_size = {size}')
        lines.append(f'board_upload.flash_size = {size}')
    zigbee = options.get('ZigbeeMode', '').startswith('zczr')
    if not zigbee and 'ZIGBEE' in env_name.upper():
        # Środowisko Zigbee firmware (jedyne dla ESP32-C6) dołącza bibliotekę Zigbee; zamówienie bez Zigbee nie ma
        # jej zależności i nie przechodzi linkowania — biblioteka pomijana jak w pozostałych środowiskach
        lines.append('lib_ignore = Zigbee')
    lines.append('build_flags =')
    lines += ['    ' + flag for flag in build_flags(env_flags, order_flags, version, options_hash, host, zigbee)]
    return lines


def vendored_metadata(libraries, dependencies, matches):
    """
    Metadane .piopm dla bibliotek z lib/ spełniających zależności z rejestru.

    libraries: lista (katalog, nazwa, wersja) bibliotek z lib/ bez metadanych pakietu;
    dependencies: lista (właściciel, nazwa, wymagania) zależności z właścicielem;
    matches(wymagania, wersja): czy wersja spełnia wymagania (None — dowolna).
    Zwraca {katalog: metadane}.
    """
    result = {}
    for owner, name, requirements in dependencies:
        for directory, library, version in libraries:
            if library.lower() == name.lower() and (requirements is None or matches(requirements, version)):
                result[directory] = {'type': 'library', 'name': library, 'version': version,
                                     'spec': {'owner': owner, 'id': None, 'name': name, 'requirements': None, 'uri': None}}
    return result


def mark_vendored(project):
    """Zapisuje .piopm bibliotek z lib/ spełniających zależności z rejestru (API PlatformIO jak przy instalacji)."""
    import semantic_version
    from platformio.package.manager.library import LibraryPackageManager

    manager = LibraryPackageManager(os.path.join(project, 'lib'))
    installed = manager.get_installed()
    libraries = [(pkg.path, pkg.metadata.name, str(pkg.metadata.version)) for pkg in installed
                 if pkg.metadata and not (pkg.metadata.spec and pkg.metadata.spec.owner)]
    dependencies = []
    for pkg in installed:
        for dependency in manager.get_pkg_dependencies(pkg) or []:
            spec = manager.dependency_to_spec(dependency)
            if spec.owner:
                dependencies.append((spec.owner, spec.name, str(spec.requirements) if spec.requirements else None))

    def matches(requirements, version):
        try:
            return semantic_version.SimpleSpec(requirements).match(semantic_version.Version.coerce(version))
        except ValueError:
            return False

    for directory, metadata in vendored_metadata(libraries, dependencies, matches).items():
        with open(os.path.join(directory, '.piopm'), 'w', encoding='utf-8') as handle:
            json.dump(metadata, handle)


def framework_boards_txt():
    """boards.txt rdzenia Arduino ESP32 z pakietów PlatformIO (pusty, gdy brak pakietu — np. ESP8266)."""
    for path in sorted(glob.glob(FRAMEWORK_GLOB)):
        with open(path, encoding='utf-8', errors='replace') as handle:
            return handle.read()
    return ''


def apply_sdk(project, env, root, lines):
    """
    Wariant bibliotek ESP-IDF dla środowiska z custom_sdkconfig (zmienia platformio.ini kopii źródeł);
    zwraca komunikat do dziennika kompilacji albo None, gdy środowisko nie ma custom_sdkconfig.
    """
    import ggb_sdk

    info = ggb_sdk.describe(project, env)
    if info is None:
        return None
    ini = os.path.join(project, 'platformio.ini')
    with open(ini, encoding='utf-8') as handle:
        text = handle.read()
    variant = ggb_sdk.ready(root, info['key'])
    if variant is None:
        message = f"Biblioteki ESP-IDF: wariant {info['key']} niegotowy — kompilacja bez custom_sdkconfig"
        text = ggb_sdk.strip_custom_sdkconfig(text)
    else:
        message = f"Biblioteki ESP-IDF: wariant {info['key']}"
        text = ggb_sdk.set_packages_dir(text, os.path.join(variant, 'packages'))
        shutil.copyfile(os.path.join(variant, 'ggb-sdkconfig.defaults'), os.path.join(project, 'sdkconfig.defaults'))
        # Z custom_sdkconfig plik partycji podany samą nazwą musi leżeć w projekcie
        for line in lines:
            name = line.partition('board_build.partitions = ')[2]
            if name and '/' not in name and not os.path.isfile(os.path.join(project, name)):
                for boards_txt in sorted(glob.glob(FRAMEWORK_GLOB)):
                    source = os.path.join(os.path.dirname(boards_txt), 'tools', 'partitions', name)
                    if os.path.isfile(source):
                        shutil.copyfile(source, os.path.join(project, name))
                        break
    with open(ini, 'w', encoding='utf-8') as handle:
        handle.write(text)
    return message


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--project', required=True)
    parser.add_argument('--env', required=True)
    parser.add_argument('--fqbn', required=True)
    parser.add_argument('--flags', default='')
    parser.add_argument('--version', required=True)
    parser.add_argument('--hash', required=True)
    parser.add_argument('--host', default='')
    parser.add_argument('--partitions', default='')
    parser.add_argument('--sdk', default='')
    args = parser.parse_args()

    config = dict(json.loads(subprocess.check_output(['pio', 'project', 'config', '--json-output'], cwd=args.project)))
    section = config.get('env:' + args.env)
    if section is None:
        sys.exit(f'Brak środowiska env:{args.env} w platformio.ini źródeł')
    env_flags = dict(section).get('build_flags', [])
    try:
        lines = environment(args.env, env_flags, args.fqbn, args.flags, args.version, args.hash, args.host,
                            args.partitions or None, framework_boards_txt() if 'PartitionScheme=' in args.fqbn else '')
    except ValueError as error:
        sys.exit(str(error))
    message = apply_sdk(args.project, args.env, args.sdk, lines) if args.sdk else None
    with open(os.path.join(args.project, 'platformio.ini'), 'a', encoding='utf-8') as handle:
        handle.write('\n' + '\n'.join(lines) + '\n')
    mark_vendored(args.project)
    print('\n'.join(lines))
    if message:
        print(message)


if __name__ == '__main__':
    main()
