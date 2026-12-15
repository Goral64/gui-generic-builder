"""
Testy ggb_sdk.py — uruchamianie w kontenerze platformio:
docker exec ggb_new_platformio python3 -B -m unittest discover -s /ggb/tests
"""

import os
import sys
import tempfile
import unittest

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

import ggb_sdk  # noqa: E402

INI = """[platformio]
build_cache_dir = cache

[common_esp32]
platform = espressif32

[env:GUI-Generic-NX-ESP32S2]
extends = common_esp32
board = esp32-s2-saola-1
custom_sdkconfig =
    CONFIG_MBEDTLS_ASYMMETRIC_CONTENT_LEN=y
    CONFIG_MBEDTLS_SSL_IN_CONTENT_LEN=8192

build_flags =
    -DX
"""

LD_FLAGS = '-Wl,--cref -Wl,--wrap=log_printf -Wl,--wrap=esp_panic_handler -mdisable-hardware-atomics -ustart_app_other_cores'


class KeyTest(unittest.TestCase):
    def test_ten_sam_opis_ten_sam_klucz(self):
        a = ggb_sdk.variant_key('A=1\n', 'b', 'esp32s2', '|False||', '55.03.312', '5.5.5')
        self.assertEqual(a, ggb_sdk.variant_key('\nA=1', 'b', 'esp32s2', '|False||', '55.03.312', '5.5.5'))
        self.assertRegex(a, r'^[0-9a-f]{16}$')

    def test_zmiana_ustawien_albo_platformy_nowy_klucz(self):
        base = ggb_sdk.variant_key('A=1', 'b', 'esp32s2', '|False||', '55.03.312', '5.5.5')
        self.assertNotEqual(base, ggb_sdk.variant_key('A=2', 'b', 'esp32s2', '|False||', '55.03.312', '5.5.5'))
        self.assertNotEqual(base, ggb_sdk.variant_key('A=1', 'b', 'esp32s3', '|False||', '55.03.312', '5.5.5'))
        self.assertNotEqual(base, ggb_sdk.variant_key('A=1', 'b', 'esp32s2', '|False||', '55.03.313', '5.5.5'))


class FlagsTest(unittest.TestCase):
    def test_bez_wrappera_log_printf_zawsze(self):
        changed = ggb_sdk.adjust_flags({'ld_flags': LD_FLAGS}, 'esp32s2', psram=True, unicore=False)
        self.assertNotIn('--wrap=log_printf', changed['ld_flags'])
        self.assertIn('-Wl,--wrap=esp_panic_handler', changed['ld_flags'])
        self.assertIn('-mdisable-hardware-atomics', changed['ld_flags'], 'z PSRAM atomics zostają')

    def test_bez_psram_bez_atomics(self):
        files = {'ld_flags': LD_FLAGS, 'c_flags': '-Os -mdisable-hardware-atomics -g', 'cpp_flags': '-Os'}
        changed = ggb_sdk.adjust_flags(files, 'esp32s3', psram=False, unicore=False)
        self.assertNotIn('-mdisable-hardware-atomics', changed['ld_flags'])
        self.assertEqual('-Os -g', changed['c_flags'])
        self.assertNotIn('cpp_flags', changed, 'plik bez zmian nie jest zapisywany')
        self.assertIn('-ustart_app_other_cores', changed['ld_flags'])

    def test_jeden_rdzen(self):
        changed = ggb_sdk.adjust_flags({'ld_flags': LD_FLAGS}, 'esp32', psram=True, unicore=True)
        self.assertNotIn('-ustart_app_other_cores', changed['ld_flags'])

    def test_esp32_bez_psram_skrypt_libc(self):
        changed = ggb_sdk.adjust_flags({'ld_scripts': '-T a.ld -T b.ld\n'}, 'esp32', psram=False, unicore=False)
        self.assertEqual('-T a.ld -T b.ld -T esp32.rom.libc-funcs.ld', changed['ld_scripts'])
        self.assertEqual({}, ggb_sdk.adjust_flags({'ld_scripts': '-T a.ld'}, 'esp32s2', psram=False, unicore=False))

    def test_arduino_cli_bez_lto_i_picolibc(self):
        self.assertTrue(ggb_sdk.arduino_cli_supported('CONFIG_MBEDTLS_SSL_IN_CONTENT_LEN=8192'))
        self.assertFalse(ggb_sdk.arduino_cli_supported('CONFIG_LIBC_PICOLIBC=y'))
        self.assertFalse(ggb_sdk.arduino_cli_supported('CONFIG_COMPILER_LTO=y'))

    def test_psram_i_jeden_rdzen_z_ustawien(self):
        self.assertTrue(ggb_sdk.has_psram(' BOARD_HAS_PSRAM', '', ''))
        self.assertTrue(ggb_sdk.has_psram('', 'CONFIG_SPIRAM=y', ''))
        self.assertFalse(ggb_sdk.has_psram(' ARDUINO_ESP32S2_DEV', 'CONFIG_X=y', ''))
        self.assertTrue(ggb_sdk.has_unicore('', 'CONFIG_FREERTOS_UNICORE=y', ''))


class IniTest(unittest.TestCase):
    def test_bez_custom_sdkconfig(self):
        text = ggb_sdk.strip_custom_sdkconfig(INI)
        self.assertNotIn('custom_sdkconfig', text)
        self.assertNotIn('MBEDTLS', text)
        self.assertIn('board = esp32-s2-saola-1\n', text)
        self.assertIn('build_flags =\n    -DX\n', text)

    def test_packages_dir_w_sekcji_platformio(self):
        text = ggb_sdk.set_packages_dir(INI, '/app_data/sdk/k/packages')
        self.assertTrue(text.startswith('[platformio]\npackages_dir = /app_data/sdk/k/packages\nbuild_cache_dir'))
        self.assertEqual(1, text.count('[platformio]'))

    def test_packages_dir_bez_sekcji_platformio(self):
        text = ggb_sdk.set_packages_dir('[env:a]\nboard = x\n', '/p')
        self.assertTrue(text.startswith('[platformio]\npackages_dir = /p\n\n[env:a]'))


class FilesTest(unittest.TestCase):
    def test_gotowy_wariant_tylko_z_opisem(self):
        with tempfile.TemporaryDirectory() as root:
            os.makedirs(os.path.join(root, '0123456789abcdef', 'packages'))
            self.assertIsNone(ggb_sdk.ready(root, '0123456789abcdef'), 'przerwana przebudowa nie jest wariantem')
            open(os.path.join(root, '0123456789abcdef', 'ggb-variant.json'), 'w').close()
            self.assertEqual(os.path.join(root, '0123456789abcdef'), ggb_sdk.ready(root, '0123456789abcdef'))

    def test_dowiazania_bez_bibliotek(self):
        with tempfile.TemporaryDirectory() as shared, tempfile.TemporaryDirectory() as packages:
            for name in ('toolchain-xtensa-esp-elf', ggb_sdk.LIBS_PACKAGE, 'tool-scons'):
                os.makedirs(os.path.join(shared, name))
            open(os.path.join(shared, ggb_sdk.LIBS_PACKAGE + '.pio-link'), 'w').close()
            os.makedirs(os.path.join(packages, 'tool-scons'))
            os.makedirs(os.path.join(shared, 'tool-ninja'))
            with open(os.path.join(shared, 'tool-ninja', 'ninja'), 'w') as handle:
                handle.write('x')
            ggb_sdk.link_packages(packages, shared)
            self.assertEqual(['tool-ninja', 'tool-scons', 'toolchain-xtensa-esp-elf'], sorted(os.listdir(packages)))
            self.assertTrue(os.path.islink(os.path.join(packages, 'toolchain-xtensa-esp-elf')), 'duży pakiet — dowiązanie')
            self.assertFalse(os.path.islink(os.path.join(packages, 'tool-ninja')), 'małe narzędzie — kopia')
            self.assertTrue(os.path.isfile(os.path.join(packages, 'tool-ninja', 'ninja')))
            self.assertFalse(os.path.islink(os.path.join(packages, 'tool-scons')), 'istniejący pakiet zostaje')

    def test_ponowna_proba_po_dobie(self):
        self.assertTrue(ggb_sdk.retry_due('2020-01-01 00:00:00'))
        self.assertTrue(ggb_sdk.retry_due(''))
        self.assertFalse(ggb_sdk.retry_due(ggb_sdk.now()))


if __name__ == '__main__':
    unittest.main()
