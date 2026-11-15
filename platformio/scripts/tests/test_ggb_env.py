"""
Testy ggb_env.py — uruchamianie w kontenerze platformio:
docker exec ggb_new_platformio python3 -B -m unittest discover -s /ggb/tests
"""

import os
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

import ggb_env  # noqa: E402

ESP32_FLAGS = ['-Wall', "-D BUILD_VERSION='\"NX26.10.23.5\"'", '-D UI_LANGUAGE=pl', '-D SUPLA_HTTP_UPDATE',
               '-D SUPLA_VL53L0X', '-DCORE_DEBUG_LEVEL=0', '-DBOARD_HAS_PSRAM']

ESP8266_FLAGS = ['-D SUPLA_RELAY', '-DNDEBUG', '-DFP_IN_IROM', '-DPIO_FRAMEWORK_ARDUINO_LWIP2_LOW_MEMORY_LOW_FLASH',
                 '-DATOMIC_FS_UPDATE', "-D OPTIONS_HASH='\"79e74e04ca5315dc1c05dfc3974ef300\"'"]

ORDER = ("-DBUILDER_TEST '-DUI_LANGUAGE=\"en\"' -DATOMIC_FS_UPDATE -DNDEBUG -DFP_IN_IRON "
         "-DPIO_FRAMEWORK_ARDUINO_LWIP2_HIGHER_BANDWIDTH_LOW_FLASH -DSUPLA_BACKUP -DSUPLA_RELAY")

BOARDS_TXT = """d32.menu.PartitionScheme.min_spiffs=Minimal SPIFFS (Large APPS with OTA)
d32.menu.PartitionScheme.min_spiffs.build.partitions=min_spiffs
d32.menu.PartitionScheme.min_spiffs.upload.maximum_size=1966080
d32.menu.PartitionScheme.fatflash.build.partitions=ffat
"""


class BuildFlagsTest(unittest.TestCase):
    def test_opcje_firmware_zastapione_opcjami_zamowienia(self):
        flags = ggb_env.build_flags(ESP32_FLAGS, ORDER, 'NX26.10.24', 'abc')
        self.assertNotIn('-D SUPLA_HTTP_UPDATE', flags)
        self.assertNotIn('-D SUPLA_VL53L0X', flags)
        self.assertIn('-DSUPLA_BACKUP', flags)
        self.assertIn('-DSUPLA_RELAY', flags)
        self.assertIn('-DBOARD_HAS_PSRAM', flags, 'flagi rdzenia z firmware zostają')
        self.assertEqual(1, sum(1 for f in flags if 'BUILD_VERSION' in f))
        self.assertIn("-D BUILD_VERSION='\"NX26.10.24\"'", flags)
        self.assertIn("-D OPTIONS_HASH='\"abc\"'", flags)

    def test_jezyk_bez_cudzyslowow(self):
        flags = ggb_env.build_flags(ESP32_FLAGS, ORDER, 'v', 'h')
        self.assertIn('-D UI_LANGUAGE=en', flags)
        self.assertNotIn('-D UI_LANGUAGE=pl', flags)

    def test_jezyk_domyslny_gdy_brak_w_zamowieniu(self):
        self.assertIn('-D UI_LANGUAGE=en', ggb_env.build_flags([], '-DSUPLA_RELAY', 'v', 'h'))

    def test_wariant_lwip_i_literowka_z_firmware(self):
        flags = ggb_env.build_flags(ESP8266_FLAGS, ORDER, 'v', 'h')
        self.assertIn('-DPIO_FRAMEWORK_ARDUINO_LWIP2_LOW_MEMORY_LOW_FLASH', flags)
        self.assertNotIn('-DPIO_FRAMEWORK_ARDUINO_LWIP2_HIGHER_BANDWIDTH_LOW_FLASH', flags)
        self.assertNotIn('-DFP_IN_IRON', flags)
        self.assertEqual(1, flags.count('-DATOMIC_FS_UPDATE'), 'bez powtórzeń flag firmware')
        self.assertFalse(any('79e74e04' in f for f in flags), 'hash z platformio.ini zastąpiony hashem zamówienia')

    def test_host_i_zigbee(self):
        flags = ggb_env.build_flags([], '', 'v', 'h', host='builder.example', zigbee=True)
        self.assertIn("-D OTA_BUILDER_HOST='\"builder.example\"'", flags)
        self.assertIn('-D ZIGBEE_MODE_ZCZR', flags)

    def test_cel_idf_pomijany(self):
        self.assertNotIn('-DCONFIG_IDF_TARGET_ESP32C6', ggb_env.build_flags([], '-DCONFIG_IDF_TARGET_ESP32C6', 'v', 'h'))


class EnvironmentTest(unittest.TestCase):
    def test_esp8266_ldscript(self):
        lines = ggb_env.environment('GUI-Generic-NX-ESP8266', ESP8266_FLAGS,
                                    'esp8266:esp8266:generic:eesz=4M1M,xtal=160,ssl=basic', ORDER, 'v', 'h')
        self.assertEqual(['[env:ggb]', 'extends = env:GUI-Generic-NX-ESP8266', 'lib_deps ='], lines[:3])
        self.assertIn('board_build.ldscript = eagle.flash.4m1m.ld', lines)

    def test_schemat_partycji_z_boards_txt(self):
        lines = ggb_env.environment('GUI-Generic-NX-ESP32', ESP32_FLAGS, 'esp32:esp32:d32:PartitionScheme=fatflash',
                                    ORDER, 'v', 'h', boards_txt=BOARDS_TXT)
        self.assertIn('board_build.partitions = ffat.csv', lines, 'nazwa pliku z boards.txt, nie nazwa schematu')

    def test_nieznany_schemat(self):
        with self.assertRaises(ValueError):
            ggb_env.environment('E', [], 'esp32:esp32:d32:PartitionScheme=brak', '', 'v', 'h', boards_txt=BOARDS_TXT)

    def test_tabela_firmware_i_rozmiar_pamieci(self):
        lines = ggb_env.environment('GUI-Generic-NX-ESP32C6-ZIGBEE-4MB', ESP32_FLAGS,
                                    'esp32:esp32:esp32c6:ZigbeeMode=zczr,FlashSize=8M', '-DSUPLA_ZIGBEE', 'v', 'h',
                                    partitions='partitions/zigbee_zczr_8mb_ota.csv')
        self.assertIn('board_build.partitions = partitions/zigbee_zczr_8mb_ota.csv', lines)
        self.assertIn('board_build.flash_size = 8MB', lines)
        self.assertIn('board_upload.flash_size = 8MB', lines)
        self.assertIn('    -D ZIGBEE_MODE_ZCZR', lines)

    def test_zamowienie_bez_zigbee_w_srodowisku_zigbee_pomija_biblioteke(self):
        lines = ggb_env.environment('GUI-Generic-NX-ESP32C6-ZIGBEE-4MB', ESP32_FLAGS,
                                    'esp32:esp32:esp32c6:PartitionScheme=min_spiffs', '-DSUPLA_RELAY', 'v', 'h',
                                    boards_txt='esp32c6.menu.PartitionScheme.min_spiffs.build.partitions=min_spiffs\n')
        self.assertIn('lib_ignore = Zigbee', lines)
        self.assertLess(lines.index('lib_ignore = Zigbee'), lines.index('build_flags ='))
        self.assertNotIn('    -D ZIGBEE_MODE_ZCZR', lines)

    def test_zamowienie_zigbee_zostawia_biblioteke(self):
        lines = ggb_env.environment('GUI-Generic-NX-ESP32C6-ZIGBEE-4MB', ESP32_FLAGS,
                                    'esp32:esp32:esp32c6:ZigbeeMode=zczr', '-DSUPLA_ZIGBEE', 'v', 'h',
                                    partitions='partitions/zigbee_zczr_4mb.csv')
        self.assertNotIn('lib_ignore = Zigbee', lines)
        self.assertIn('    -D ZIGBEE_MODE_ZCZR', lines)

    def test_srodowisko_bez_zigbee_bez_zmian(self):
        lines = ggb_env.environment('GUI-Generic-NX-ESP32', ESP32_FLAGS, 'esp32:esp32:d32', '-DSUPLA_RELAY', 'v', 'h')
        self.assertNotIn('lib_ignore = Zigbee', lines)

    def test_flagi_na_koncu_sekcji(self):
        lines = ggb_env.environment('E', [], 'esp32:esp32:esp32s3', '-DSUPLA_RELAY', 'v', 'h')
        index = lines.index('build_flags =')
        self.assertTrue(all(line.startswith('    ') for line in lines[index + 1:]))


class VendoredTest(unittest.TestCase):
    LIBRARIES = [('/p/lib/OneWire', 'OneWire', '2.3.8'), ('/p/lib/DHT', 'DHT sensor library', '1.4.7')]

    @staticmethod
    def matches(requirements, version):
        return requirements == '^2.3.5' and version.startswith('2.3.')

    def test_biblioteka_z_lib_spelnia_zaleznosc(self):
        result = ggb_env.vendored_metadata(self.LIBRARIES, [('paulstoffregen', 'OneWire', '^2.3.5')], self.matches)
        self.assertEqual(['/p/lib/OneWire'], list(result))
        self.assertEqual('paulstoffregen', result['/p/lib/OneWire']['spec']['owner'])
        self.assertEqual('2.3.8', result['/p/lib/OneWire']['version'])

    def test_niezgodna_wersja_zostaje_do_pobrania(self):
        self.assertEqual({}, ggb_env.vendored_metadata(self.LIBRARIES, [('paulstoffregen', 'OneWire', '^3.0.0')], self.matches))

    def test_brak_biblioteki_w_lib(self):
        self.assertEqual({}, ggb_env.vendored_metadata(self.LIBRARIES, [('milesburton', 'DallasTemperature', None)], self.matches))


if __name__ == '__main__':
    unittest.main()
