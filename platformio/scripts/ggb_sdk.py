#!/usr/bin/env python3
"""
GUI-Generic Builder
ggb_sdk.py — warianty bibliotek ESP-IDF dla środowisk firmware z custom_sdkconfig

Środowisko z custom_sdkconfig (np. mniejsze bufory TLS) wymaga bibliotek ESP-IDF skompilowanych z tymi ustawieniami.
pioarduino przebudowuje je w trakcie kompilacji we wspólnym pakiecie frameworka, a środowisko bez custom_sdkconfig
instaluje ten pakiet od nowa — przy wielu zamówieniach naraz to się nie sprawdza. Dlatego biblioteki dla takiego
środowiska budujemy raz, do osobnego wariantu, a zamówienia tylko z niego korzystają:

  <katalog>/<klucz>/packages/              katalog pakietów PlatformIO wariantu: dowiązania do dużych wspólnych
                                           pakietów, kopie małych narzędzi i własna kopia
                                           framework-arduinoespressif32-libs (tylko katalog układu)
  <katalog>/<klucz>/ggb-sdkconfig.defaults sdkconfig.defaults z przebudowy (pioarduino porównuje jego pierwszy wiersz)
  <katalog>/<klucz>/ggb-variant.json       opis wariantu
  <katalog>/status.json                    stan dla panelu i buildera (źródło → środowiska → wariant)

Zamówienie przez PlatformIO dostaje packages_dir wariantu, a przez arduino-cli compiler.sdk.path = katalog układu
w bibliotekach wariantu. Pliki flags/ bibliotek nie są przez przebudowę zmieniane, więc poprawiamy je tak, jak
pioarduino poprawia flagi w trakcie kompilacji (build_unflags w trybie custom_sdkconfig).

Użycie: ggb_sdk.py sync --root <katalog wariantów> --source <nazwa>=<katalog źródeł> [--source …]
"""

import argparse
import datetime
import fcntl
import glob
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys

LIBS_PACKAGE = 'framework-arduinoespressif32-libs'

# Pliki pakietu bibliotek potrzebne poza katalogiem układu
LIBS_FILES = ('.piopm', 'package.json', 'tools.json', 'versions.txt')

# Jak UNICORE_FLAGS w builder/frameworks/arduino.py platformy
UNICORE_FLAGS = ('CORE32SOLO1', 'CONFIG_FREERTOS_UNICORE=y')

# Nieudana przebudowa wariantu — kolejna próba dopiero po tym czasie (albo po zmianie klucza lub tego pliku)
RETRY_SECONDS = 24 * 3600

# Narzędzia mniejsze niż tyle MB wariant dostaje jako kopie: przebudowa potrafi doinstalować narzędzie z innego
# źródła (np. tool-scons z wydań pioarduino zamiast z rejestru) i nadpisuje wtedy katalog, a dowiązania nie umie
TOOL_COPY_MB = 50

KEY = re.compile(r'^[0-9a-f]{16}$')


def now():
    return datetime.datetime.now().strftime('%Y-%m-%d %H:%M:%S')


def variant_key(sdkconfig, board, chip, memory, platform_version, libs_version):
    """Klucz wariantu: zmiana ustawień, płytki, układu, pamięci albo wersji platformy daje nowy wariant."""
    data = json.dumps([sdkconfig.strip(), board, chip, memory, platform_version, libs_version])
    return hashlib.sha1(data.encode('utf-8')).hexdigest()[:16]


def memory_fingerprint(extra_flags, memory_type, psram_type):
    """Jak board_memory_fingerprint() w component_manager.py platformy (PSRAM i typ pamięci płytki)."""
    return f"|{'PSRAM' in extra_flags}|{memory_type}|{psram_type}"


def has_unicore(extra_flags, sdkconfig, board_sdkconfig):
    return any(flag in extra_flags or flag in sdkconfig or flag in board_sdkconfig for flag in UNICORE_FLAGS)


def has_psram(extra_flags, sdkconfig, board_sdkconfig):
    return any(text in source for text in ('PSRAM', 'CONFIG_SPIRAM=y')
               for source in (extra_flags, sdkconfig, board_sdkconfig))


def arduino_cli_supported(sdkconfig):
    """
    Czy pliki flags/ wariantu da się poprawić dla arduino-cli tak jak pioarduino poprawia flagi. LTO i picolibc
    pioarduino przerabia w skrypcie budowania — tego nie odtwarzamy, takie zamówienie arduino-cli zostaje przy
    bibliotekach rdzenia.
    """
    return 'CONFIG_LIBC_PICOLIBC=y' not in sdkconfig and 'LTO' not in sdkconfig.upper()


def remove_flag(text, flag):
    """Usuwa flagę (całe słowo) z pliku flags/ (flagi rozdzielone spacjami)."""
    return ' '.join(word for word in text.split(' ') if word != flag)


def adjust_flags(files, chip, psram, unicore):
    """
    Pliki flags/ wariantu po przebudowie: jak build_unflags pioarduino w trybie custom_sdkconfig
    (diagnostyka bez wrappera log_printf, atomics zależne od PSRAM, start drugiego rdzenia tylko w trybie dwurdzeniowym).

    files: nazwa pliku => treść; zwraca nowe treści zmienionych plików.
    """
    changed = {}

    def edit(name, function):
        if name in files:
            text = changed.get(name, files[name])
            new = function(text)
            if new != files[name]:
                changed[name] = new

    edit('ld_flags', lambda text: remove_flag(text, '-Wl,--wrap=log_printf'))
    if unicore or not psram:
        for name in ('c_flags', 'cpp_flags', 'S_flags', 'ld_flags'):
            edit(name, lambda text: remove_flag(text, '-mdisable-hardware-atomics'))
    if unicore:
        edit('ld_flags', lambda text: remove_flag(text, '-ustart_app_other_cores'))
    if chip == 'esp32' and not psram:
        edit('ld_scripts', lambda text: text if 'esp32.rom.libc-funcs.ld' in text
             else text.rstrip('\n') + ' -T esp32.rom.libc-funcs.ld')
    return changed


def strip_custom_sdkconfig(ini):
    """
    platformio.ini bez opcji custom_sdkconfig (z wierszami kontynuacji) we wszystkich sekcjach — zamówienie przez
    PlatformIO bez gotowego wariantu kompiluje się na wspólnych bibliotekach, jak przez arduino-cli.
    """
    lines = []
    skipping = False
    for line in ini.splitlines(keepends=True):
        if skipping and line.strip() != '' and line[:1] in (' ', '\t'):
            continue
        skipping = re.match(r'^custom_sdkconfig\s*=', line) is not None
        if not skipping:
            lines.append(line)
    return ''.join(lines)


def set_packages_dir(ini, packages_dir):
    """platformio.ini z packages_dir w sekcji [platformio] (dopisaną, gdy jej nie ma)."""
    line = f'packages_dir = {packages_dir}\n'
    if re.search(r'^\[platformio\]\s*$', ini, re.M):
        return re.sub(r'^(\[platformio\]\s*\n)', lambda match: match.group(1) + line, ini, count=1, flags=re.M)
    return '[platformio]\n' + line + '\n' + ini


def describe(project, env):
    """
    Opis środowiska z custom_sdkconfig (PlatformIO API: konfiguracja, płytka, pakiety platformy);
    None — środowisko bez custom_sdkconfig albo nie dla ESP32.
    """
    from platformio.platform.factory import PlatformFactory
    from platformio.project.config import ProjectConfig

    config = ProjectConfig(os.path.join(project, 'platformio.ini'))
    section = 'env:' + env
    if not config.has_section(section) or not config.has_option(section, 'custom_sdkconfig'):
        return None
    platform_spec = config.get(section, 'platform')
    if 'espressif32' not in platform_spec:
        return None
    sdkconfig = config.get(section, 'custom_sdkconfig')
    platform = PlatformFactory.new(platform_spec)
    board_id = config.get(section, 'board')
    board = platform.board_config(board_id)
    extra_flags = board.get('build.extra_flags', '')
    extra_flags = ' '.join(extra_flags) if isinstance(extra_flags, list) else str(extra_flags)
    extra_flags = extra_flags.replace('-D', ' ')
    board_sdkconfig = str(board.get('espidf.custom_sdkconfig', ''))
    build = board.get('build', {})
    memory_type = (config.get(section, 'board_build.memory_type', '') or build.get('arduino', {}).get('memory_type', '')
                   or build.get('memory_type', ''))
    psram_type = config.get(section, 'board_build.psram_type', '') or build.get('psram_type', '')
    chip = (board.get('build.chip_variant', '') or board.get('build.mcu', '')).lower()
    libs_dir = platform.get_package_dir(LIBS_PACKAGE)
    libs_version = ''
    if libs_dir and os.path.isfile(os.path.join(libs_dir, 'package.json')):
        with open(os.path.join(libs_dir, 'package.json'), encoding='utf-8') as handle:
            libs_version = json.load(handle).get('version', '')
    memory = memory_fingerprint(extra_flags, memory_type, psram_type)
    return {
        'env': env,
        'board': board_id,
        'chip': chip,
        'sdkconfig': sdkconfig.strip(),
        'platform': str(platform.version),
        'libs_dir': libs_dir,
        'libs_version': libs_version,
        'psram': has_psram(extra_flags, sdkconfig, board_sdkconfig),
        'unicore': has_unicore(extra_flags, sdkconfig, board_sdkconfig),
        'key': variant_key(sdkconfig, board_id, chip, memory, str(platform.version), libs_version),
    }


def environments(project):
    """Środowiska firmware (env:*, bez env:ggb) z opcją custom_sdkconfig."""
    from platformio.project.config import ProjectConfig

    config = ProjectConfig(os.path.join(project, 'platformio.ini'))
    names = []
    for section in config.sections():
        if section.startswith('env:') and section != 'env:ggb' and config.has_option(section, 'custom_sdkconfig'):
            names.append(section[4:])
    return names


def ready(root, key):
    """Katalog gotowego wariantu albo None."""
    directory = os.path.join(root, key)
    return directory if os.path.isfile(os.path.join(directory, 'ggb-variant.json')) else None


def link_packages(packages_dir, shared_dir):
    """
    Wspólne pakiety (poza bibliotekami) w katalogu pakietów wariantu — także doinstalowane później: małe narzędzia
    jako kopie, reszta jako dowiązania.
    """
    for name in os.listdir(shared_dir):
        if name == LIBS_PACKAGE or name.startswith('.') or name.endswith('.pio-link'):
            continue
        source = os.path.join(shared_dir, name)
        target = os.path.join(packages_dir, name)
        if os.path.lexists(target):
            continue
        if name.startswith('tool-') and os.path.isdir(source) and size_mb(source) < TOOL_COPY_MB:
            shutil.copytree(source, target, symlinks=True)
        else:
            os.symlink(source, target)


def partitions_file(project, env):
    """Plik partycji środowiska firmware podany samą nazwą (z pakietu rdzenia) — przebudowa szuka go w projekcie."""
    from platformio.project.config import ProjectConfig

    config = ProjectConfig(os.path.join(project, 'platformio.ini'))
    name = config.get('env:' + env, 'board_build.partitions', '')
    return name if name and '/' not in name and not os.path.isfile(os.path.join(project, name)) else None


def copy_partitions(project, name, framework_dir):
    source = os.path.join(framework_dir, 'tools', 'partitions', name)
    if os.path.isfile(source):
        shutil.copyfile(source, os.path.join(project, name))


def tail(path, lines=40):
    try:
        with open(path, encoding='utf-8', errors='replace') as handle:
            return ''.join(handle.readlines()[-lines:]).strip()
    except OSError:
        return ''


def build(root, source_dir, info, log):
    """Przebudowa bibliotek wariantu: kompilacja środowiska firmware z packages_dir wariantu (raz na klucz)."""
    key = info['key']
    temporary = os.path.join(root, key + '.tmp')
    work = os.path.join(root, '.work-' + key)
    for directory in (temporary, work):
        shutil.rmtree(directory, ignore_errors=True)
    packages = os.path.join(temporary, 'packages')
    libs = os.path.join(packages, LIBS_PACKAGE)
    os.makedirs(libs)
    shared = os.path.dirname(info['libs_dir'])
    link_packages(packages, shared)
    for name in LIBS_FILES:
        if os.path.isfile(os.path.join(info['libs_dir'], name)):
            shutil.copy2(os.path.join(info['libs_dir'], name), libs)
    shutil.copytree(os.path.join(info['libs_dir'], info['chip']), os.path.join(libs, info['chip']), symlinks=True)

    shutil.copytree(source_dir, work, symlinks=True, ignore=shutil.ignore_patterns('.git', '.pio'))
    ini = os.path.join(work, 'platformio.ini')
    with open(ini, encoding='utf-8') as handle:
        text = handle.read()
    text = set_packages_dir(text, os.path.join(root, key, 'packages'))
    # Biblioteki są w lib/ źródeł — bez pobierania z rejestru w trakcie kompilacji
    text += f"\n[env:ggb]\nextends = env:{info['env']}\nlib_deps =\n"
    with open(ini, 'w', encoding='utf-8') as handle:
        handle.write(text)
    name = partitions_file(work, info['env'])
    if name:
        copy_partitions(work, name, os.path.join(shared, 'framework-arduinoespressif32'))
    sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
    import ggb_env
    ggb_env.mark_vendored(work)

    # packages_dir wskazuje docelowy katalog wariantu — w trakcie przebudowy jest nim katalog tymczasowy
    final = os.path.join(root, key)
    shutil.rmtree(final, ignore_errors=True)
    os.symlink(temporary, final)
    try:
        with open(log, 'w', encoding='utf-8') as handle:
            result = subprocess.run(['pio', 'run', '-e', 'ggb'], cwd=work, stdout=handle, stderr=subprocess.STDOUT)
    finally:
        os.remove(final)
    defaults = os.path.join(work, 'sdkconfig.defaults')
    if result.returncode != 0:
        raise RuntimeError('kompilacja nieudana:\n' + tail(log))
    if not os.path.isfile(os.path.join(libs, 'sdkconfig')) or not os.path.isfile(defaults):
        raise RuntimeError('kompilacja bez przebudowy bibliotek (brak sdkconfig) — custom_sdkconfig pominięte?\n' + tail(log))
    shutil.copyfile(defaults, os.path.join(temporary, 'ggb-sdkconfig.defaults'))

    flags_dir = os.path.join(libs, info['chip'], 'flags')
    files = {}
    for name in os.listdir(flags_dir):
        with open(os.path.join(flags_dir, name), encoding='utf-8') as handle:
            files[name] = handle.read()
    for name, text in adjust_flags(files, info['chip'], info['psram'], info['unicore']).items():
        with open(os.path.join(flags_dir, name), 'w', encoding='utf-8') as handle:
            handle.write(text)

    idf = ''
    with open(os.path.join(libs, info['chip'], 'versions.txt'), encoding='utf-8', errors='replace') as handle:
        for line in handle:
            if line.startswith('esp-idf:'):
                idf = line.strip()
    description = {key_: info[key_] for key_ in ('env', 'board', 'chip', 'sdkconfig', 'platform', 'libs_version', 'key')}
    description.update({'idf': idf, 'arduino_cli': arduino_cli_supported(info['sdkconfig']), 'created': now()})
    with open(os.path.join(temporary, 'ggb-variant.json'), 'w', encoding='utf-8') as handle:
        json.dump(description, handle, indent=1, ensure_ascii=False)
    os.rename(temporary, final)
    shutil.rmtree(work, ignore_errors=True)
    return description


def size_mb(directory):
    total = 0
    for base, _, names in os.walk(directory):
        for name in names:
            path = os.path.join(base, name)
            if not os.path.islink(path):
                total += os.path.getsize(path)
    return round(total / 1024 / 1024)


def save(root, status):
    path = os.path.join(root, 'status.json')
    with open(path + '.tmp', 'w', encoding='utf-8') as handle:
        json.dump(status, handle, indent=1, ensure_ascii=False)
    os.replace(path + '.tmp', path)


def load(root):
    try:
        with open(os.path.join(root, 'status.json'), encoding='utf-8') as handle:
            status = json.load(handle)
            return status if isinstance(status, dict) else {}
    except (OSError, ValueError):
        return {}


def sync(root, sources):
    """Warianty dla środowisk z custom_sdkconfig we wszystkich źródłach; stare warianty usuwane."""
    os.makedirs(root, exist_ok=True)
    lock = open(os.path.join(root, '.lock'), 'w')
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError:
        print('przebudowa wariantów już trwa')
        return 0
    previous = load(root).get('sources', {})
    with open(os.path.abspath(__file__), 'rb') as handle:
        helper = hashlib.sha1(handle.read()).hexdigest()
    status = {'running': True, 'at': now(), 'sources': {}}
    plan = []
    for name, directory in sources:
        ini = os.path.join(directory, 'platformio.ini')
        if not os.path.isfile(ini):
            continue
        with open(ini, 'rb') as handle:
            ini_sha1 = hashlib.sha1(handle.read()).hexdigest()
        entry = {'ini_sha1': ini_sha1, 'environments': {}}
        for env in environments(directory):
            try:
                info = describe(directory, env)
            except Exception as error:  # noqa: BLE001 — błąd jednego środowiska nie zatrzymuje pozostałych
                entry['environments'][env] = {'status': 'error', 'at': now(), 'message': str(error)}
                continue
            if info is None:
                continue
            old = previous.get(name, {}).get('environments', {}).get(env, {})
            result = {'key': info['key'], 'chip': info['chip'], 'status': 'waiting', 'at': now(), 'message': ''}
            if ready(root, info['key']):
                result['status'] = 'ok'
                result['at'] = old.get('at', now()) if old.get('key') == info['key'] else now()
            elif (old.get('key') == info['key'] and old.get('status') == 'error' and old.get('helper') == helper
                  and not retry_due(old.get('at', ''))):
                result.update({k: old[k] for k in ('status', 'at', 'message', 'helper') if k in old})
            else:
                plan.append((name, directory, info))
            entry['environments'][env] = result
        status['sources'][name] = entry
    save(root, status)

    built = {}
    for name, directory, info in plan:
        result = status['sources'][name]['environments'][info['env']]
        if info['key'] in built:
            result.update(built[info['key']])
            save(root, status)
            continue
        result.update({'status': 'building', 'at': now()})
        save(root, status)
        try:
            build(root, directory, info, os.path.join(root, info['key'] + '.log'))
            outcome = {'status': 'ok', 'at': now(), 'message': ''}
        except Exception as error:  # noqa: BLE001 — wynik trafia do panelu
            shutil.rmtree(os.path.join(root, info['key'] + '.tmp'), ignore_errors=True)
            shutil.rmtree(os.path.join(root, '.work-' + info['key']), ignore_errors=True)
            outcome = {'status': 'error', 'at': now(), 'message': str(error), 'helper': helper}
        built[info['key']] = outcome
        result.update(outcome)
        save(root, status)

    # Dowiązania do pakietów doinstalowanych po przebudowie; warianty bez środowiska — do usunięcia
    used = {result.get('key') for entry in status['sources'].values() for result in entry['environments'].values()}
    shared = os.path.expanduser('~/.platformio/packages')
    for name in os.listdir(root):
        path = os.path.join(root, name)
        if KEY.match(name) and os.path.isdir(path) and not os.path.islink(path):
            if name in used:
                if os.path.isdir(shared):
                    link_packages(os.path.join(path, 'packages'), shared)
            else:
                shutil.rmtree(path, ignore_errors=True)
                if os.path.isfile(path + '.log'):
                    os.remove(path + '.log')
    for entry in status['sources'].values():
        for result in entry['environments'].values():
            if result.get('status') == 'ok':
                result['size_mb'] = size_mb(os.path.join(root, result['key']))
    status['running'] = False
    status['at'] = now()
    save(root, status)
    return 0


def retry_due(at):
    try:
        then = datetime.datetime.strptime(at, '%Y-%m-%d %H:%M:%S')
    except ValueError:
        return True
    return (datetime.datetime.now() - then).total_seconds() >= RETRY_SECONDS


def main():
    parser = argparse.ArgumentParser()
    sub = parser.add_subparsers(dest='command', required=True)
    sync_parser = sub.add_parser('sync')
    sync_parser.add_argument('--root', required=True)
    sync_parser.add_argument('--source', action='append', default=[], help='<nazwa>=<katalog źródeł>')
    args = parser.parse_args()
    sources = []
    for value in args.source:
        name, _, directory = value.partition('=')
        sources.append((name, directory))
    return sync(args.root, sources)


if __name__ == '__main__':
    sys.exit(main())
