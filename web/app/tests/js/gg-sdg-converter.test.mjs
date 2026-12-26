// Testy konwertera konfiguracji GUI-Generic → SuplaDeviceGUI (node --test, bez zależności).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import {
    ConversionError, F, GG_VARIANTS, KV_TYPE, SDG, convert, detectVariant, ggLayout, layoutSize, parseDat, planChannels,
    requiredOptions,
    setLanguage, anonymizeDat, ANONYMOUS,
} from '../../public/scripts/gg-sdg-converter.js';
import { readdirSync } from 'node:fs';
import { TEXTS } from '../../public/scripts/gg-sdg-converter-texts.js';

const encoder = new TextEncoder();
const decoder = new TextDecoder();

/** Plik .dat złożony tak jak SuplaConfigManager::save(): pola o stałej długości, zera na końcu. */
function makeDat(arch, values = {}, gpio = {}) {
    const variant = GG_VARIANTS.find((item) => item.arch === arch && !item.increaseLimit && item.relay
        && item.directLinksSize === 128 && item.generation === 'gg-5');
    const layout = ggLayout(variant);
    const out = new Uint8Array(layoutSize(layout));
    const all = { GUID: guid(), AUTHKEY: guid(9), ENABLE_GUI: '1', ENABLE_SSL: '1', ...values };
    for (const [nr, elements] of Object.entries(gpio)) {
        all['GPIO' + nr] = gpioValue(elements);
    }
    let offset = 0;
    for (const [name, length] of layout) {
        if (all[name] !== undefined) {
            const bytes = all[name] instanceof Uint8Array ? all[name] : encoder.encode(String(all[name]));
            out.set(bytes.subarray(0, length), offset);
        }
        offset += length + 1;
    }
    return out;
}

function guid(start = 1) {
    return Uint8Array.from({ length: 16 }, (_, i) => start + i);
}

/** Elementy pola GPIO: NR (numer + 1), FUNCTION, LEVEL, PULL_UP, MEMORY, ACTION, EVENT, CFG, …, INVERSED, CFG_LED. */
function gpioValue({ nr = 0, fn, level = 0, pullUp = 1, memory = 2, action = 0, event = 0, cfg = 0, inversed = 0 }) {
    const elements = [nr + 1, fn, level, pullUp, memory, action, event, cfg, 0, 0, 0, 0, 0, 0, 0, 0, inversed, 0];
    return elements.join(',');
}

/** Odczyt archiwum jak BackupRestore::validateArchive / readTarEntry w SuplaDeviceGUI. */
function readTar(tar) {
    const files = new Map();
    let offset = 0;
    for (;;) {
        const header = tar.subarray(offset, offset + 512);
        assert.equal(header.length, 512);
        if (header[0] === 0) {
            break;
        }
        const name = decoder.decode(header.subarray(0, 100)).replace(/\0.*$/s, '');
        const size = parseInt(decoder.decode(header.subarray(124, 136)).replace(/\0.*$/s, ''), 8);
        const stored = parseInt(decoder.decode(header.subarray(148, 156)).replace(/[\0 ].*$/s, ''), 8);
        let sum = 0;
        header.forEach((byte, i) => { sum += i >= 148 && i < 156 ? 0x20 : byte; });
        assert.equal(stored, sum, `suma kontrolna ${name}`);
        assert.equal(header[156], '0'.charCodeAt(0));
        assert.ok(!name.startsWith('/') && !name.includes('..'));
        assert.ok(size <= 65535);
        files.set(name, tar.slice(offset + 512, offset + 512 + size));
        offset += 512 + size + ((512 - (size % 512)) % 512);
    }
    assert.ok(tar.length <= 65535);
    assert.ok(files.has('supla-dev.cfg'));
    return files;
}

/** Odczyt KeyValue jak KeyValue::initFromMemory w supla-device. */
function readKeyValue(bytes) {
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    const out = new Map();
    let offset = 0;
    while (offset + 15 + 1 + 2 < bytes.length) {
        const key = decoder.decode(bytes.subarray(offset, offset + 15)).replace(/\0.*$/s, '');
        const type = bytes[offset + 15];
        const size = view.getUint16(offset + 16, true);
        offset += 18;
        if (type === KV_TYPE.UINT8 || type === KV_TYPE.INT8) {
            out.set(key, bytes[offset]);
            offset += 1;
        } else if (type === KV_TYPE.INT32 || type === KV_TYPE.UINT32) {
            out.set(key, view.getInt32(offset, true));
            offset += 4;
        } else if (type === KV_TYPE.STRING) {
            assert.equal(bytes[offset + size - 1], 0, `${key} bez zera na końcu`);
            out.set(key, decoder.decode(bytes.subarray(offset, offset + size - 1)));
            offset += size;
        } else if (type === KV_TYPE.BLOB) {
            out.set(key, bytes.slice(offset, offset + size));
            offset += size;
        } else {
            assert.fail(`nieznany typ ${type}`);
        }
    }
    assert.equal(offset, bytes.length);
    return out;
}

/** Wpisy kanałów z bloba ConfigData: 5 B (flagi w typie) albo 6 B (osobny bajt flag, od NX26.11.19.2). */
function channelEntries(cfgBlob, max, size = 5) {
    const count = cfgBlob[0];
    return Array.from({ length: count }, (_, i) => {
        const at = 1 + i * size;
        const item = {
            gpio: cfgBlob[at] > 127 ? cfgBlob[at] - 256 : cfgBlob[at],
            type: cfgBlob[at + 1], group: cfgBlob[at + 2], buttonType: cfgBlob[at + 3], number: cfgBlob[at + 4],
        };
        return size === 6 ? { ...item, flags: cfgBlob[at + 5] } : item;
    }).concat(count > max ? assert.fail('za dużo pozycji') : []);
}

test('kilka DS18B20 z adresami — czujniki zapisane w konfiguracji z numerami kanałów GG', () => {
    const dat = makeDat('esp8266', {
        MAX_RELAY: '1', MULTI_MAX_DS18B20: '2', ADDR_DS18B20: '28FF641E0F16034C,28AA1B2C3D4E5F60',
    }, {
        12: { nr: 0, fn: F.RELAY },
        2: { nr: 0, fn: F.DS18B20 },
    });
    const { tar, plan } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.kind]), [[0, 'relay'], [1, 'ds'], [2, 'ds']]);
    assert.ok(!plan.warnings.some((w) => w.includes('DS18B20')));
    const kv = readKeyValue(readTar(tar).get('supla-dev.cfg'));
    assert.deepEqual(kv.get('1_ds_sensor'), Uint8Array.from([1, 0x28, 0xFF, 0x64, 0x1E, 0x0F, 0x16, 0x03, 0x4C]));
    assert.deepEqual(kv.get('2_ds_sensor'), Uint8Array.from([2, 0x28, 0xAA, 0x1B, 0x2C, 0x3D, 0x4E, 0x5F, 0x60]));
});

test('jeden DS18B20 bez adresu — uwaga o braku adresu', () => {
    const dat = makeDat('esp8266', { MULTI_MAX_DS18B20: '1' }, { 2: { nr: 0, fn: F.DS18B20 } });
    const { tar, plan } = convert(dat);
    assert.equal(plan.dsSensors.length, 0);
    assert.ok(plan.warnings.some((w) => w.includes('nie ma adresu czujnika')));
    assert.ok(![...readKeyValue(readTar(tar).get('supla-dev.cfg')).keys()].some((key) => key.endsWith('_ds_sensor')));
});

test('jeden DS18B20 z adresem — kanał istnieje od razu, bez uwagi o adresie', () => {
    const dat = makeDat('esp8266', { MULTI_MAX_DS18B20: '1', ADDR_DS18B20: '28EE2DBC1A160269' },
        { 0: { nr: 0, fn: F.DS18B20 } });
    const { tar, plan } = convert(dat);
    assert.ok(!plan.warnings.some((w) => w.includes('DS18B20')));
    assert.deepEqual(readKeyValue(readTar(tar).get('supla-dev.cfg')).get('1_ds_sensor'),
        Uint8Array.from([0, 0x28, 0xEE, 0x2D, 0xBC, 0x1A, 0x16, 0x02, 0x69]));
});

test('numer w wierszu GPIO nigdy nie jest 0 — formularz nowego GUI-Generic ma pole z min=1', () => {
    const dat = makeDat('esp32', { MAX_LIMIT_SWITCH: '2', MAX_DHT22: '1', MULTI_MAX_DS18B20: '1' }, {
        27: { nr: 0, fn: F.LIMIT_SWITCH },
        26: { nr: 1, fn: F.LIMIT_SWITCH },
        21: { nr: 0, fn: F.DHT22 },
        4: { nr: 0, fn: F.DS18B20 },
        2: { nr: 0, fn: F.CFG_LED },
    });
    const { plan } = convert(dat);
    assert.deepEqual(plan.entries.map((item) => [item.gpio, item.group]), [[27, 1], [26, 2], [4, 1], [21, 1], [2, 1]]);
});

test('odczyt analogowy — wpis ADC z numerem wejścia i kanałem GG, uwaga o kalibracji i o pinie spoza ADC1', () => {
    const dat = makeDat('esp32', { MAX_ANALOG_READING: '2', MAX_RELAY: '1' }, {
        12: { nr: 0, fn: F.RELAY },
        35: { nr: 0, fn: F.ANALOG_READING },
        25: { nr: 1, fn: F.ANALOG_READING },
    });
    const { plan, tar } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.transferred]), [[0, true], [1, true], [2, true]]);
    const entries = channelEntries(readTar(tar).get('supla/cfg'), 32);
    assert.deepEqual(entries.filter((e) => e.type === SDG.ADC).map((e) => [e.gpio, e.group, e.number]),
        [[35, 1, 1], [25, 2, 2]]);
    assert.ok(plan.warnings.some((w) => w.includes('Pomiar analogowy') && w.includes('kalibracji')));
    assert.ok(plan.warnings.some((w) => w.includes('GPIO25') && w.includes('ADC1')));
    assert.ok(!plan.warnings.some((w) => w.includes('GPIO35') && w.includes('ADC1')));
});

test('odczyt analogowy na ESP8266 — A0 (GPIO17)', () => {
    const dat = makeDat('esp8266', { MAX_ANALOG_READING: '1' }, { 17: { nr: 0, fn: F.ANALOG_READING } });
    const { plan } = convert(dat);
    assert.deepEqual(plan.entries.map((e) => [e.gpio, e.type, e.group, e.number]), [[17, SDG.ADC, 1, 0]]);
    assert.ok(!plan.warnings.some((w) => w.includes('ADC1')));
});

test('licznik impulsów — wpis 6-bajtowy z flagami (zbocze, podciąganie), stare flagi przeniesione do bajtu flag', () => {
    const dat = makeDat('esp8266', { MAX_RELAY: '1', MAX_IMPULSE_COUNTER: '3', IMPULSE_COUNTER_DEBOUNCE_TIMEOUT: '50' }, {
        12: { nr: 0, fn: F.RELAY, level: 1 },
        4: { nr: 0, fn: F.IMPULSE_COUNTER, level: 1, memory: 1 },
        5: { nr: 1, fn: F.IMPULSE_COUNTER, level: 0, memory: 0 },
        17: { nr: 2, fn: F.IMPULSE_COUNTER },
        13: { nr: 1, fn: F.LED },
    });
    const { plan, tar } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.transferred]), [[0, true], [1, true], [2, true], [3, false]]);
    const blob = readTar(tar).get('supla/cfg');
    assert.equal(blob.length, 1 + 16 * 6 + 1 + 8 * 4);
    const entries = channelEntries(blob, 16, 6);
    assert.deepEqual(entries.map((e) => [e.gpio, e.type, e.number, e.flags]), [
        [12, SDG.RELAY, 0, 1],
        [4, SDG.IMPULSE_COUNTER, 1, 1],
        [5, SDG.IMPULSE_COUNTER, 2, 2],
    ]);
    assert.ok(plan.warnings.some((w) => w.includes('Licznik impulsów') && w.includes('NX26.11.25.2')));
    assert.ok(plan.warnings.some((w) => w.includes('GPIO17') && w.includes('GPIO0–16')));
    assert.ok(plan.warnings.some((w) => w.includes('50 ms')));
    assert.ok(plan.warnings.some((w) => w.includes('GPIO13') && w.includes('dioda')));
    assert.ok(!plan.warnings.some((w) => w.includes('nie obsługuje')));
});

test('bez licznika impulsów — wpis 5-bajtowy jak dotąd (zgodny ze starszym firmware)', () => {
    const dat = makeDat('esp8266', { MAX_RELAY: '1' }, { 12: { nr: 0, fn: F.RELAY, level: 1 } });
    const blob = readTar(convert(dat).tar).get('supla/cfg');
    assert.equal(blob.length, 1 + 16 * 5 + 1 + 8 * 4);
    assert.equal(channelEntries(blob, 16)[0].type, SDG.RELAY | SDG.FLAG_INVERTED);
});

test('termopara MAX6675 — wpisy SPI SCK / MISO i CS z kanałem GG; MAX31855 na tych samych pinach zostaje luką', () => {
    const gpio = { 12: { nr: 0, fn: F.CLK }, 13: { nr: 0, fn: F.CS }, 15: { nr: 0, fn: F.MISO } };
    const { plan } = convert(makeDat('esp8266', { ACTIVE_SENSOR: ',,,1' }, gpio));
    assert.deepEqual(plan.entries.map((e) => [e.gpio, e.type, e.group, e.number]), [
        [12, SDG.SPI_SCK, 1, 255], [15, SDG.SPI_MISO, 1, 255], [13, SDG.MAX6675_CS, 1, 0],
    ]);
    assert.ok(plan.warnings.some((w) => w.includes('Termopary MAX6675')));
    const both = convert(makeDat('esp8266', { ACTIVE_SENSOR: ',,,1,,,,,,,1' }, gpio)).plan;
    assert.deepEqual(both.channels.map((c) => [c.number, c.transferred]), [[0, true], [1, false]]);
    assert.ok(both.warnings.some((w) => w.includes('MAX31855') && w.includes('nie obsługuje')));
});

test('ADE7953 — wpis IRQ z modelem 3, tor A na kanale GG, tor B na kolejnym numerze', () => {
    const gpio = {
        12: { nr: 0, fn: F.RELAY }, 4: { nr: 0, fn: F.SDA }, 5: { nr: 0, fn: F.SCL }, 27: { nr: 0, fn: F.ADE7953_IRQ },
    };
    const { tar, plan } = convert(makeDat('esp32', { MAX_RELAY: '1' }, gpio));
    assert.deepEqual(plan.channels.map((c) => [c.number, c.label, c.transferred, c.added ?? false]), [
        [0, 'Przekaźnik 1 (GPIO12)', true, false], [1, 'ADE7953 — A (GPIO27)', true, false], [2, 'ADE7953 — B', true, true],
    ]);
    assert.deepEqual(plan.entries.find((e) => e.gpio === 27), { gpio: 27, type: SDG.ADE7953_IRQ, group: 3, buttonType: 0, number: 1 });
    const entries = channelEntries(readTar(tar).get('supla/cfg'), 32);
    assert.deepEqual(entries.find((e) => e.gpio === 27), { gpio: 27, type: 59, group: 3, buttonType: 0, number: 1 });
    assert.ok(plan.warnings.some((w) => w.includes('Licznik ADE7953 (tory A/B)') && w.includes('kanale 1')
        && w.includes('kanale 2')));
    assert.ok(!plan.warnings.some((w) => w.includes('nie obsługuje') || w.includes('bez odczytów')));
    assert.ok(!plan.uncertain.some((w) => w.includes('ADE7953')));

    // kanał GG za licznikiem (INA219) — oba tory na pierwszych numerach za kanałami GG
    const moved = convert(makeDat('esp32', { MAX_RELAY: '1', ACTIVE_SENSOR_2: ',,,,64' }, gpio)).plan;
    assert.deepEqual(moved.channels.map((c) => [c.number, c.label, c.movedTo, c.added ?? false]), [
        [0, 'Przekaźnik 1 (GPIO12)', undefined, false], [1, 'ADE7953 — A (GPIO27)', 3, false], [2, 'INA219', undefined, false],
        [4, 'ADE7953 — B', undefined, true],
    ]);
    assert.equal(moved.entries.find((e) => e.gpio === 27).number, 3);
    assert.ok(moved.warnings.some((w) => w.includes('kanale 3') && w.includes('kanale 4')));
    assert.ok(moved.warnings.some((w) => w.includes('stary kanał 1')));

    // bez I2C GG nie uruchamiał licznika — bez kanału i wpisu
    const noI2c = convert(makeDat('esp32', { MAX_RELAY: '1' }, { 12: { nr: 0, fn: F.RELAY }, 27: { nr: 0, fn: F.ADE7953_IRQ } })).plan;
    assert.deepEqual(noI2c.channels.map((c) => c.number), [0]);
    assert.ok(!noI2c.entries.some((e) => e.gpio === 27));
});

test('ekspander w konfiguracji — numeracja oznaczona jako niepewna', () => {
    const dat = makeDat('esp8266', { MAX_RELAY: '1', ACTIVE_EXPENDER: '0,1' }, { 12: { nr: 0, fn: F.RELAY } });
    const { plan } = convert(dat);
    assert.ok(plan.uncertain.some((w) => w.includes('Ekspandery')));
    const clean = convert(makeDat('esp8266', { MAX_RELAY: '1' }, { 12: { nr: 0, fn: F.RELAY } }));
    assert.ok(!clean.plan.uncertain.some((w) => w.includes('Ekspandery')));
});

test('OLED: typ, czasy i nazwy ekranów', () => {
    const dat = makeDat('esp32', {
        ACTIVE_SENSOR: ',,,,2', OLED_BACK_LIGHT_TIME: '30', OLED_ANIMATION: '7', NAME_SENSOR: 'Salon,,Kuchnia',
    }, { 21: { nr: 0, fn: F.SDA }, 22: { nr: 0, fn: F.SCL } });
    const { tar, plan } = convert(dat);
    assert.deepEqual(plan.oled, { type: 2, brightness: 255, backlightTime: 30, screenTime: 7,
        texts: ['Salon', '', 'Kuchnia', '', '', '', '', ''] });
    const oled = readTar(tar).get('supla/oledConfig');
    assert.deepEqual(Array.from(oled.subarray(0, 6)), [2, 255, 30, 0, 7, 0]);
    assert.equal(decoder.decode(oled.subarray(6, 11)), 'Salon');
    assert.equal(oled[6 + 32], 0);
    assert.equal(decoder.decode(oled.subarray(6 + 64, 6 + 71)), 'Kuchnia');
});

test('OLED bez czasu podświetlenia — stała jasność z poziomu przygaszenia GG', () => {
    const i2c = { 21: { nr: 0, fn: F.SDA }, 22: { nr: 0, fn: F.SCL } };
    const dimmed = convert(makeDat('esp32', { ACTIVE_SENSOR: ',,,,1', OLED_BACK_LIGHT_TIME: '0', OLED_BACK_LIGHT: '49' }, i2c));
    assert.equal(dimmed.plan.oled.brightness, 124);
    assert.equal(dimmed.plan.oled.backlightTime, 0);
    const empty = convert(makeDat('esp32', { ACTIVE_SENSOR: ',,,,1', OLED_BACK_LIGHT_TIME: '0' }, i2c));
    assert.equal(empty.plan.oled.brightness, 51);
});

test('prawdziwy plik GG 2.0.6 (BME280 + OLED z nazwami ekranów, dane podmienione)', () => {
    const dat = readFileSync(new URL('./fixtures/gg-2.0.6-bme280-oled.dat', import.meta.url));
    const { tar, plan } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.label, Boolean(c.added)]), [
        [0, 'BME280 — temperatura i wilgotność', false], [1, 'BME280 — ciśnienie', false], [2, 'Przycisk OLED (GPIO0)', true]]);
    // przycisk konfiguracji GPIO0 steruje OLED: funkcja panelu PLUS (7 << 2), tryb konfiguracji włączony
    assert.deepEqual(plan.entries.find((e) => e.gpio === 0), { gpio: 0, type: SDG.BUTTON, group: 1, buttonType: 7 << 2, number: 2 });
    assert.ok(plan.warnings.some((w) => w.includes('132 m') && w.includes('16 hPa') && w.includes('26.10.11')));
    assert.equal(readKeyValue(readTar(tar).get('supla-dev.cfg')).get('bme_alt'), 132);
    assert.ok(!plan.warnings.some((w) => w.includes('Przycisk trybu konfiguracji')));
    // pozostałości elementów MCP bez pary numer/funkcja to nie ekspander
    assert.equal(plan.uncertain.length, 0);
    assert.deepEqual(plan.oled.texts.slice(0, 4), ['Ekran 1', 'Ekran 2', 'Ekran 3', '']);
    const oled = readTar(tar).get('supla/oledConfig');
    assert.equal(decoder.decode(oled.subarray(6 + 32, 6 + 39)), 'Ekran 2');
});

test('ekspander w polu GPIO — para numer i funkcja MCP', () => {
    const withPair = convert(makeDat('esp8266', {}, { 4: { nr: 0, fn: F.OFF } }));
    assert.equal(withPair.plan.uncertain.length, 0);
    const dat = makeDat('esp8266');
    const cfg = parseDat(dat);
    const offset = ggLayout(cfg.variant).slice(0, cfg.index('GPIO4')).reduce((sum, [, length]) => sum + length + 1, 0);
    dat.set(encoder.encode(',,,,,,,,,,,,,,1,1'), offset);
    assert.ok(convert(dat).plan.uncertain.some((w) => w.includes('Ekspandery')));
    dat.fill(0, offset, offset + 37);
    dat.set(encoder.encode(',,,,,,,,,,,,,,,1'), offset);
    assert.equal(convert(dat).plan.uncertain.length, 0);
});

test('rozpoznanie wariantu po rozmiarze i zawartości', () => {
    assert.equal(detectVariant(makeDat('esp8266')).arch, 'esp8266');
    assert.equal(detectVariant(makeDat('esp8266')).fieldCount, ggLayout({ maxGpio: 17 }).length);
    assert.equal(detectVariant(makeDat('esp8266')).generation, 'gg-5');
    assert.equal(detectVariant(makeDat('esp32')).arch, 'esp32');
    assert.equal(detectVariant(new Uint8Array(1234)), null);
});

test('prawdziwy plik GG v5.9.7 (Gosund SP111, dane dostępowe podmienione)', () => {
    const dat = readFileSync(new URL('./fixtures/gg-5.9.7-gosund-sp111.dat', import.meta.url));
    const cfg = parseDat(dat);
    assert.equal(cfg.variant.arch, 'esp8266');
    assert.equal(cfg.variant.directLinksSize, 32);
    assert.equal(cfg.value('AT_HOLD_TIME'), '0.45');
    const { tar, plan, summary } = convert(dat);
    assert.equal(summary.ssid, 'TestWiFi');
    assert.equal(summary.ssl, false);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.kind, c.transferred]),
        [[0, 'relay', true], [1, 'at', true], [2, 'em', true]]);
    const entries = channelEntries(readTar(tar).get('supla/cfg'), 16);
    const byGpio = Object.fromEntries(entries.map((e) => [e.gpio, e]));
    assert.deepEqual(byGpio[15], { gpio: 15, type: SDG.RELAY | SDG.FLAG_INVERTED, group: 1, buttonType: 0, number: 0 });
    assert.deepEqual(byGpio[0], { gpio: 0, type: SDG.LED | SDG.FLAG_INVERTED, group: 1, buttonType: 0, number: 255 });
    assert.deepEqual(byGpio[13], { gpio: 13, type: SDG.BUTTON, group: 1, buttonType: 0, number: 1 });
    assert.equal(byGpio[5].type, SDG.POWER_CF);
    assert.equal(byGpio[4].type, SDG.POWER_CF1);
    assert.equal(byGpio[12].type, SDG.POWER_SEL);
    assert.equal(byGpio[2].type, SDG.STATUS_LED | SDG.FLAG_INVERTED);
    assert.ok(plan.warnings.some((w) => w.includes('SSL')));
});

test('prawdziwy plik GG 26.09.23 (ESP-01, dane podmienione) — linki 32 B, GUID z zerem', () => {
    const dat = readFileSync(new URL('./fixtures/gg-26.09.23-esp01.dat', import.meta.url));
    const cfg = parseDat(dat);
    assert.equal(cfg.variant.generation, 'gg-5');
    assert.equal(cfg.variant.directLinksSize, 32);
    assert.equal(cfg.variant.fieldCount, ggLayout(cfg.variant).length);
    const { tar, plan, summary } = convert(dat);
    assert.equal(summary.guid, '91929394959697000000000000000000');
    assert.deepEqual(plan.channels.map((c) => [c.number, c.kind]),
        [[0, 'relay'], [1, 'at'], [2, 'relay'], [3, 'at'], [4, 'ds']]);
    const entries = channelEntries(readTar(tar).get('supla/cfg'), 16);
    assert.deepEqual(entries, [
        { gpio: 13, type: SDG.RELAY, group: 1, buttonType: 0, number: 0 },
        { gpio: 12, type: SDG.BUTTON, group: 1, buttonType: 0, number: 1 },
        { gpio: 15, type: SDG.RELAY, group: 2, buttonType: 0, number: 2 },
        { gpio: 14, type: SDG.BUTTON, group: 2, buttonType: 0, number: 3 },
        { gpio: 5, type: SDG.DS18X20, group: 1, buttonType: 0, number: 4 },
        { gpio: 2, type: SDG.STATUS_LED | SDG.FLAG_INVERTED, group: 1, buttonType: 0, number: 255 },
    ]);
    const kv = readKeyValue(readTar(tar).get('supla-dev.cfg'));
    assert.deepEqual(kv.get('guid'), Uint8Array.from([0x91, 0x92, 0x93, 0x94, 0x95, 0x96, 0x97, 0, 0, 0, 0, 0, 0, 0, 0, 0]));
});

test('prawdziwy plik GG 2.0.3 (BME280, dane dostępowe podmienione)', () => {
    const dat = readFileSync(new URL('./fixtures/gg-2.0.3-bme280.dat', import.meta.url));
    const cfg = parseDat(dat);
    assert.equal(cfg.variant.generation, 'gg-2');
    assert.equal(cfg.variant.gpioLength, 32);
    const { tar, plan, summary } = convert(dat);
    assert.equal(summary.actionTrigger, false);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.label]),
        [[0, 'BME280 — temperatura i wilgotność'], [1, 'BME280 — ciśnienie'], [2, 'Przycisk OLED (GPIO0)']]);
    // BME280 na 0x76 i włączony OLED (ACTIVE_SENSOR „1,,,,1”)
    assert.deepEqual(plan.i2cSensors, [
        { type: 3, enabled: 1, number: 0, pressureNumber: 1 },
        { type: 5, enabled: 1, number: 255, pressureNumber: 255 },
    ]);
    const blob = readTar(tar).get('supla/cfg');
    const i2c = 1 + 16 * 5;
    assert.deepEqual(Array.from(blob.subarray(i2c, i2c + 9)), [2, 3, 1, 0, 1, 5, 1, 255, 255]);
    // OLED z GG 2.0.3: typ 1 (SSD1306 0.96), podświetlenie 5 s, czas ekranu 0 (bez przewijania), bez nazw
    const oled = readTar(tar).get('supla/oledConfig');
    assert.equal(oled.length, 6 + 8 * 32);
    assert.deepEqual(Array.from(oled.subarray(0, 6)), [1, 255, 5, 0, 0, 0]);
    assert.ok(oled.subarray(6).every((byte) => byte === 0));
    const entries = channelEntries(readTar(tar).get('supla/cfg'), 16);
    // SCL / SDA w grupie 1 (pierwsza magistrala I2C), wpisy bez kanału z numerem 255
    assert.deepEqual(entries.map((e) => [e.gpio, e.type, e.group, e.number]),
        [[5, SDG.I2C_SCL, 1, 255], [4, SDG.I2C_SDA, 1, 255], [0, SDG.BUTTON, 1, 2],
            [2, SDG.STATUS_LED | SDG.FLAG_INVERTED, 1, 255]]);
});

test('prawdziwy plik GG 4.0.8 (Sonoff S26, dane podmienione, przypadkowe bajty pól)', () => {
    const dat = readFileSync(new URL('./fixtures/gg-4.0.8-sonoff-s26.dat', import.meta.url));
    const cfg = parseDat(dat);
    assert.equal(cfg.variant.generation, 'gg-4');
    assert.equal(cfg.value('MAX_DHT22'), '');
    const { tar, plan, summary } = convert(dat);
    assert.equal(summary.actionTrigger, false);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.kind, Boolean(c.added)]), [[0, 'relay', false], [1, 'at', true]]);
    const entries = channelEntries(readTar(tar).get('supla/cfg'), 16);
    assert.deepEqual(entries, [
        { gpio: 12, type: SDG.RELAY | SDG.FLAG_INVERTED, group: 1, buttonType: 0, number: 0 },
        { gpio: 0, type: SDG.BUTTON, group: 1, buttonType: 0, number: 1 },
        { gpio: 13, type: SDG.STATUS_LED, group: 1, buttonType: 0, number: 255 },
    ]);
    const withAt = convert(dat, { actionTrigger: true });
    assert.deepEqual(withAt.plan.channels.map((c) => [c.number, c.kind]), [[0, 'relay'], [1, 'at']]);
});

test('nierozpoznany dalszy układ — tylko dane dostępowe', () => {
    const base = readFileSync(new URL('./fixtures/gg-2.0.3-bme280.dat', import.meta.url));
    const dat = new Uint8Array(base.length + 1);
    dat.set(base);
    const { tar, plan, summary } = convert(dat);
    assert.equal(summary.credentialsOnly, true);
    assert.equal(plan.channels.length, 0);
    assert.ok(plan.warnings.some((w) => w.includes('tylko dane dostępowe')));
    const files = readTar(tar);
    assert.deepEqual([...files.keys()], ['supla-dev.cfg']);
    const kv = readKeyValue(files.get('supla-dev.cfg'));
    assert.equal(kv.get('wifissid'), 'TestWiFi');
    assert.equal(kv.get('suplaserver'), 'svr2.supla.org');
    assert.deepEqual(kv.get('guid'), Uint8Array.from({ length: 16 }, (_, i) => 0x50 + i));
});

test('nieznany rozmiar pliku kończy się błędem', () => {
    assert.throws(() => parseDat(new Uint8Array(100)), ConversionError);
});

test('dane dostępowe trafiają do supla-dev.cfg', () => {
    const id = Uint8Array.from([0xAB, 0x01, 0x00, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]);
    const dat = makeDat('esp8266', {
        GUID: id, WIFI_SSID: 'Dom', WIFI_PASS: 'tajne-hasło', LOGIN: 'admin', LOGIN_PASS: 'pass', HOST_NAME: 'Salon',
        SUPLA_SERVER: 'svr12.supla.org:2016', SUPLA_EMAIL: 'jan@example.com', ENABLE_SSL: '1',
    });
    const { tar, summary } = convert(dat);
    const kv = readKeyValue(readTar(tar).get('supla-dev.cfg'));
    assert.equal(kv.get('wifissid'), 'Dom');
    assert.equal(kv.get('wifipasswd'), 'tajne-hasło');
    assert.equal(kv.get('suplaserver'), 'svr12.supla.org');
    assert.equal(kv.get('suplaport'), 2016);
    assert.equal(kv.get('email'), 'jan@example.com');
    assert.equal(kv.get('devicename'), 'Salon');
    assert.equal(kv.get('auth_user'), 'admin');
    assert.equal(kv.get('auth_pass'), 'pass');
    assert.deepEqual(kv.get('guid'), id);
    assert.deepEqual(kv.get('authkey'), guid(9));
    assert.equal(summary.guid, 'AB010000000000000000000000000000');
    assert.equal(summary.arch, 'esp8266');
});

test('brak GUID kończy się błędem', () => {
    assert.throws(() => convert(makeDat('esp8266', { GUID: new Uint8Array(16) })), ConversionError);
});

test('przekaźnik z przyciskiem i DS18B20 — numeracja z Action Trigger', () => {
    const dat = makeDat('esp8266', { MAX_RELAY: '1', MAX_BUTTON: '1', MULTI_MAX_DS18B20: '1' }, {
        12: { nr: 0, fn: F.RELAY, level: 1 },
        13: { nr: 0, fn: F.LED, level: 0 },
        0: { nr: 0, fn: F.BUTTON, pullUp: 1, inversed: 1, event: 2, cfg: 1 },
        2: { nr: 0, fn: F.DS18B20 },
    });
    const { tar, plan } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.kind]), [[0, 'relay'], [1, 'at'], [2, 'ds']]);
    const entries = channelEntries(readTar(tar).get('supla/cfg'), 16);
    const byGpio = Object.fromEntries(entries.map((e) => [e.gpio, e]));
    assert.equal(byGpio[12].type, SDG.RELAY | SDG.FLAG_INVERTED);
    assert.equal(byGpio[12].group, 1);
    assert.equal(byGpio[12].number, 0);
    assert.equal(byGpio[13].type, SDG.LED | SDG.FLAG_INVERTED);
    assert.equal(byGpio[0].type, SDG.BUTTON);
    assert.equal(byGpio[0].buttonType, 1);
    assert.equal(byGpio[0].group, 1);
    assert.equal(byGpio[0].number, 1);
    assert.equal(byGpio[2].type, SDG.DS18X20);
    assert.equal(byGpio[2].number, 2);
    assert.equal(readTar(tar).get('supla/cfg').length, 114);
});

test('stan przekaźnika po restarcie — wyłączony, włączony, przywróć (buttonType wpisu przekaźnika)', () => {
    const dat = makeDat('esp8266', { MAX_RELAY: '4' }, {
        12: { nr: 0, fn: F.RELAY, memory: 0 },
        13: { nr: 1, fn: F.RELAY, memory: 1 },
        14: { nr: 2, fn: F.RELAY, memory: 2 },
        15: { nr: 3, fn: F.RELAY, memory: '' },
    });
    const { tar, plan } = convert(dat);
    const byGpio = Object.fromEntries(channelEntries(readTar(tar).get('supla/cfg'), 16).map((e) => [e.gpio, e]));
    assert.deepEqual([12, 13, 14, 15].map((gpio) => byGpio[gpio].buttonType), [0x40, 0xC0, 0, 0x40]);
    assert.ok(!plan.warnings.some((text) => /restart/i.test(text)));
});

test('przekaźniki wirtualne — blob vRelay1 z indeksem kanału i stanem po restarcie, przycisk tylko z uwagą', () => {
    const dat = makeDat('esp8266', {
        MAX_RELAY: '3', MAX_BUTTON: '2', NUMBER_BUTTON: '0,1', VIRTUAL_RELAY: '0,1,1', VIRTUAL_RELAY_MEMORY: '0,1,2',
    }, {
        12: { nr: 0, fn: F.RELAY },
        0: { nr: 0, fn: F.BUTTON },
        4: { nr: 1, fn: F.BUTTON },
    });
    const { tar, plan } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.kind, c.transferred]),
        [[0, 'relay', true], [1, 'at', true], [2, 'relay', true], [3, 'at', true], [4, 'relay', true]]);
    // kanał 2 — włączony (2 << 5), kanał 4 — przywróć
    assert.deepEqual(Array.from(readKeyValue(readTar(tar).get('supla-dev.cfg')).get('vRelay1')), [2 | (2 << 5), 4]);
    const byGpio = Object.fromEntries(channelEntries(readTar(tar).get('supla/cfg'), 16).map((e) => [e.gpio, e]));
    assert.equal(byGpio[4].group, 0);
    assert.equal(byGpio[4].number, 3);
    assert.equal(plan.warnings.filter((text) => text.includes('Przycisk 2 sterował przekaźnikiem wirtualnym 2')).length, 1);
    assert.ok(plan.warnings.some((text) => text.includes('„Wirtualne przekaźniki”')));
});

test('przekaźnik wirtualny poza pulami kanałów 0–15 i 97–111 — luka i uwaga', () => {
    const gpio = {};
    for (let nr = 0; nr < 8; nr++) {
        gpio[12 + nr] = { nr, fn: F.RELAY };
        gpio[21 + nr] = { nr, fn: F.BUTTON };
    }
    const dat = makeDat('esp32', { MAX_RELAY: '9', MAX_BUTTON: '8', VIRTUAL_RELAY: '0,0,0,0,0,0,0,0,1' }, gpio);
    const { tar, plan } = convert(dat);
    assert.deepEqual(plan.channels.at(-1), { number: 16, label: 'Przekaźnik wirtualny 9', transferred: false, kind: 'relay' });
    assert.ok(!readKeyValue(readTar(tar).get('supla-dev.cfg')).has('vRelay1'));
    assert.ok(plan.warnings.some((text) => text.includes('a tu to kanał 16')));
});

test('bez Action Trigger przycisk dostaje nowy kanał za ostatnim kanałem GG', () => {
    const dat = makeDat('esp32', { MAX_RELAY: '1', MAX_BUTTON: '1', MULTI_MAX_DS18B20: '2' }, {
        12: { nr: 0, fn: F.RELAY },
        0: { nr: 0, fn: F.BUTTON },
        4: { nr: 0, fn: F.DS18B20 },
    });
    const { tar, plan } = convert(dat, { actionTrigger: false });
    assert.deepEqual(plan.channels.map((c) => [c.number, c.kind]), [[0, 'relay'], [1, 'ds'], [2, 'ds'], [3, 'at']]);
    assert.ok(plan.channels[3].added);
    const entries = channelEntries(readTar(tar).get('supla/cfg'), 32);
    assert.equal(entries.find((e) => e.gpio === 0).number, 3);
    assert.equal(readTar(tar).get('supla/cfg').length, 226);
});

test('roleta z dwoma przyciskami zajmuje dwa przekaźniki', () => {
    const dat = makeDat('esp8266', { MAX_RELAY: '3', MAX_ROLLERSHUTTER: '1', MAX_BUTTON: '2' }, {
        4: { nr: 0, fn: F.RELAY, level: 1 },
        5: { nr: 1, fn: F.RELAY },
        12: { nr: 2, fn: F.RELAY },
        0: { nr: 0, fn: F.BUTTON, action: 1 },
        2: { nr: 1, fn: F.BUTTON, action: 1 },
    });
    const { plan } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.kind]), [[0, 'rs'], [1, 'at'], [2, 'at'], [3, 'relay']]);
    const up = plan.entries.find((e) => e.gpio === 4);
    const down = plan.entries.find((e) => e.gpio === 5);
    // przekaźnik załączany stanem wysokim (LEVEL 1) — flaga odwrócenia, osobno dla góry i dołu
    assert.equal(up.type, SDG.ROLLER_SHUTTER_MOTOR_UP | SDG.FLAG_INVERTED);
    assert.equal(down.type, SDG.ROLLER_SHUTTER_MOTOR_DOWN);
    assert.equal(up.group, down.group);
    assert.equal(plan.entries.find((e) => e.gpio === 0).buttonType >> 2, 4);
    assert.equal(plan.entries.find((e) => e.gpio === 2).buttonType >> 2, 5);
    assert.equal(plan.entries.find((e) => e.gpio === 12).number, 3);
});

test('funkcja bez odpowiednika zostawia lukę i ostrzeżenie', () => {
    const dat = makeDat('esp8266', { MAX_RELAY: '1', MAX_DHT11: '1', MAX_DHT22: '1' }, {
        12: { nr: 0, fn: F.RELAY },
        2: { nr: 0, fn: F.DHT11 },
        14: { nr: 0, fn: F.DHT22 },
    });
    const { plan } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.transferred]), [[0, true], [1, false], [2, true]]);
    assert.equal(plan.entries.find((e) => e.gpio === 14).number, 2);
    assert.ok(plan.warnings.some((w) => w.includes('DHT11')));
});

test('czujnik BME280 na I2C', () => {
    const dat = makeDat('esp8266', { ACTIVE_SENSOR: '1' }, {
        4: { nr: 0, fn: F.SDA },
        5: { nr: 0, fn: F.SCL },
    });
    const { tar, plan } = convert(dat);
    assert.deepEqual(plan.i2cSensors, [{ type: 3, enabled: 1, number: 0, pressureNumber: 1 }]);
    const blob = readTar(tar).get('supla/cfg');
    const i2c = 1 + 16 * 5;
    assert.deepEqual(Array.from(blob.subarray(i2c, i2c + 5)), [1, 3, 1, 0, 1]);
});

test('wysokość n.p.m.: BME280 — bme_alt w supla-dev.cfg, BMP280 i wartość spoza zakresu — tylko uwaga', () => {
    const i2c = { 4: { nr: 0, fn: F.SDA }, 5: { nr: 0, fn: F.SCL } };
    const altitude = (sensors, value) => {
        const { tar, plan } = convert(makeDat('esp8266', { ACTIVE_SENSOR: sensors, ALTITUDE_BMX280: String(value) }, i2c));
        return { kv: readKeyValue(readTar(tar).get('supla-dev.cfg')), plan };
    };
    const bme = altitude('1', -120);
    assert.equal(bme.kv.get('bme_alt'), -120);
    assert.ok(bme.plan.warnings.some((w) => w.includes('-120 m') && w.includes('26.10.11')));
    const bmp = altitude(',,,,,,1', 250);
    assert.equal(bmp.kv.has('bme_alt'), false);
    assert.ok(bmp.plan.warnings.some((w) => w.includes('250 m') && w.includes('nie ma')));
    const high = altitude('1', 9500);
    assert.equal(high.kv.has('bme_alt'), false);
    assert.ok(high.plan.warnings.some((w) => w.includes('9500 m')));
    assert.equal(altitude('1', 0).kv.has('bme_alt'), false);
});

test('INA219 na I2C — kanał licznika energii pod adresem 0x40', () => {
    const i2c = { 4: { nr: 0, fn: F.SDA }, 5: { nr: 0, fn: F.SCL } };
    const { tar, plan } = convert(makeDat('esp8266', { ACTIVE_SENSOR_2: ',,,,64' }, i2c));
    assert.deepEqual(plan.channels.map((c) => [c.number, c.label, c.transferred]), [[0, 'INA219', true]]);
    assert.deepEqual(plan.i2cSensors, [{ type: 6, enabled: 1, number: 0, pressureNumber: 255 }]);
    const blob = readTar(tar).get('supla/cfg');
    const at = 1 + 16 * 5;
    assert.deepEqual(Array.from(blob.subarray(at, at + 5)), [1, 6, 1, 0, 255]);
    assert.ok(!plan.uncertain.length);

    // adres 0x44 — nowy GUI-Generic go nie obsługuje, kanał zostaje luką
    const other = convert(makeDat('esp8266', { ACTIVE_SENSOR_2: ',,,,68' }, i2c)).plan;
    assert.deepEqual(other.channels.map((c) => c.transferred), [false]);
    assert.deepEqual(other.i2cSensors, []);
    assert.ok(other.warnings.some((w) => w.includes('0x44')));

    // za MS5611 (2 kanały), AHTx0 i SPS30 (5 kanałów) numer kanału INA219 jest znany
    const after = convert(makeDat('esp8266', { ACTIVE_SENSOR_2: '1,,1,1,64' }, i2c)).plan;
    assert.deepEqual(after.i2cSensors, [
        { type: 7, enabled: 1, number: 2, pressureNumber: 255 },
        { type: 6, enabled: 1, number: 8, pressureNumber: 255 },
    ]);
    assert.ok(!after.uncertain.length);
});

test('AHTx0 na I2C — AHT10 pod adresem 0x38, drugi czujnik (0x39) zostaje luką', () => {
    const i2c = { 4: { nr: 0, fn: F.SDA }, 5: { nr: 0, fn: F.SCL } };
    const { tar, plan } = convert(makeDat('esp8266', { ACTIVE_SENSOR_2: ',,1' }, i2c));
    assert.deepEqual(plan.channels.map((c) => [c.number, c.label, c.transferred]), [[0, 'AHTx0', true]]);
    const blob = readTar(tar).get('supla/cfg');
    const at = 1 + 16 * 5;
    assert.deepEqual(Array.from(blob.subarray(at, at + 5)), [1, 7, 1, 0, 255]);
    assert.ok(plan.warnings.some((w) => w.includes('„AHT10 — temperatura i wilgotność”')));

    const both = convert(makeDat('esp8266', { ACTIVE_SENSOR_2: ',,3' }, i2c)).plan;
    assert.deepEqual(both.channels.map((c) => [c.number, c.transferred]), [[0, true], [1, false]]);
    assert.ok(both.warnings.some((w) => w.includes('0x39')));

    const alternate = convert(makeDat('esp8266', { ACTIVE_SENSOR_2: ',,2' }, i2c)).plan;
    assert.deepEqual(alternate.channels.map((c) => c.transferred), [false]);
    assert.deepEqual(alternate.i2cSensors, []);
});

test('SHT3x na I2C — adres 0x44 albo 0x45 przenoszony, przy dwóch czujnikach drugi zostaje luką', () => {
    const i2c = { 4: { nr: 0, fn: F.SDA }, 5: { nr: 0, fn: F.SCL } };
    const { tar, plan } = convert(makeDat('esp8266', { ACTIVE_SENSOR: ',1' }, i2c));
    assert.deepEqual(plan.channels.map((c) => [c.number, c.label, c.transferred]), [[0, 'SHT3x', true]]);
    const blob = readTar(tar).get('supla/cfg');
    const at = 1 + 16 * 5;
    assert.deepEqual(Array.from(blob.subarray(at, at + 5)), [1, 9, 1, 0, 255]);
    assert.ok(plan.warnings.some((w) => w.includes('„SHT3x — temperatura i wilgotność”') && w.includes('NX26.10.26.2')));
    assert.ok(!plan.uncertain.length);

    const alternate = convert(makeDat('esp8266', { ACTIVE_SENSOR: ',2' }, i2c)).plan;
    assert.deepEqual(alternate.i2cSensors, [{ type: 9, enabled: 1, number: 0, pressureNumber: 255 }]);

    const both = convert(makeDat('esp8266', { ACTIVE_SENSOR: ',3' }, i2c)).plan;
    assert.deepEqual(both.channels.map((c) => [c.number, c.label, c.transferred]), [[0, 'SHT3x 1', true], [1, 'SHT3x 2', false]]);
    assert.equal(both.i2cSensors.length, 1);
    assert.ok(both.warnings.some((w) => w.includes('drugi kanał nie')));
});

test('czujniki direct links — stałe kanały od 122, adres z serwera urządzenia z portem, typy SDG', () => {
    const dat = makeDat('esp32', {
        SUPLA_SERVER: 'svr12.supla.org:2016', MAX_RELAY: '1', MAX_DIRECT_LINKS_SENSOR: '3',
        DIRECT_LINKS_SENSOR: '123/abc/read,/456/def/read?format=json,7/zly klucz/read', DIRECT_LINKS_TYPE: '1,7,2',
        DIRECT_LINKS_ON: '1/xyz/turn-on',
    }, { 12: { nr: 0, fn: F.RELAY } });
    const { tar, plan } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.kind, c.movedTo]),
        [[0, 'relay', undefined], [1, 'dl', 122], [2, 'dl', 123], [3, 'other', undefined]]);
    assert.deepEqual(plan.directLinks.map((l) => [l.slot, l.url, l.type]), [
        [0, 'https://svr12.supla.org:2016/direct/123/abc/read', 1],
        [1, 'https://svr12.supla.org:2016/direct/456/def/read?format=json', 5],
    ]);
    const files = readTar(tar);
    const blob = files.get('supla/dl1_v1');
    assert.equal(blob.length, 260);
    assert.equal(decoder.decode(blob.subarray(0, 60)).replace(/\0.*$/s, ''), plan.directLinks[1].url);
    assert.deepEqual(Array.from(blob.subarray(256)), [60, 0, 5, 1]);
    assert.ok(!files.has('supla/dl2_v1'));
    assert.ok(plan.warnings.some((w) => w.includes('Przekaźnik 1')));
    assert.ok(plan.warnings.some((w) => w.includes('Direct links 3')));
    assert.ok(plan.warnings.some((w) => w.includes('122')));
    assert.equal(plan.uncertain.length, 0);
});

test('direct links na ESP8266 — jeden czujnik, bez typu jako termometr (numeracja niepewna)', () => {
    const dat = makeDat('esp8266', {
        SUPLA_SERVER: 'svr1.supla.org', MAX_DIRECT_LINKS_SENSOR: '2', DIRECT_LINKS_SENSOR: '1/a/read,2/b/read',
    });
    const { tar, plan } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.movedTo]), [[0, 122], [1, undefined]]);
    assert.deepEqual(plan.directLinks.map((l) => [l.url, l.type]), [['https://svr1.supla.org/direct/1/a/read', 1]]);
    assert.ok(readTar(tar).has('supla/dl0_v1'));
    assert.ok(plan.warnings.some((w) => w.includes('ESP8266')));
    assert.equal(plan.uncertain.length, 1);
});

test('HC-SR04 — wpisy TRIG / ECHO, kanał od 81, blob us_v4 w trybie odległości z zakresem do głębokości GG', () => {
    const dat = makeDat('esp8266', { MAX_RELAY: '1', HC_SR04_MAX_SENSOR_READ: '150' }, {
        12: { nr: 0, fn: F.RELAY },
        4: { nr: 0, fn: F.TRIG },
        5: { nr: 0, fn: F.ECHO },
    });
    const { tar, plan } = convert(dat);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.label, c.movedTo]), [[0, 'Przekaźnik 1 (GPIO12)', undefined],
        [1, 'HC-SR04', 81]]);
    const byGpio = Object.fromEntries(channelEntries(readTar(tar).get('supla/cfg'), 16).map((e) => [e.gpio, e]));
    assert.deepEqual([byGpio[4].type, byGpio[4].number], [SDG.ULTRASONIC_TRIG, 81]);
    assert.equal(byGpio[5].type, SDG.ULTRASONIC_ECHO);
    // enabled 1, HC-SR04, odległość, min 2 cm, max 150 cm, co 1000 ms
    assert.deepEqual(Array.from(readKeyValue(readTar(tar).get('supla-dev.cfg')).get('us_v4')),
        [1, 0, 0, 200, 0, 15000 & 0xff, 15000 >> 8, 1000 & 0xff, 1000 >> 8]);
    assert.ok(plan.warnings.some((w) => w.includes('na kanale 81')));
    assert.ok(plan.warnings.some((w) => w.includes('150 cm minus odległość')));

    // bez głębokości — zakres 400 cm, bez uwagi o głębokości
    const plain = convert(makeDat('esp8266', {}, { 4: { nr: 0, fn: F.TRIG }, 5: { nr: 0, fn: F.ECHO } }));
    const us = readKeyValue(readTar(plain.tar).get('supla-dev.cfg')).get('us_v4');
    assert.equal(new DataView(us.buffer).getUint16(5, true), 40000);
    assert.ok(!plain.plan.warnings.some((w) => w.includes('minus')));
});

test('przekroczenie limitu SDG kończy się błędem', () => {
    const gpio = {};
    for (let nr = 0; nr < 17; nr++) {
        gpio[nr] = { nr, fn: F.RELAY };
    }
    const dat = makeDat('esp8266', { MAX_RELAY: '17' }, gpio);
    assert.throws(() => planChannels(parseDat(dat)), ConversionError);
});

test('komunikaty we wszystkich językach — te same klucze, opisy kanałów i uwagi tłumaczone', () => {
    const keys = Object.keys(TEXTS.pl).sort();
    for (const lang of ['en', 'de', 'fr', 'es']) {
        assert.deepEqual(Object.keys(TEXTS[lang]).sort(), keys, `klucze ${lang}`);
    }
    const dat = readFileSync(new URL('./fixtures/gg-2.0.6-bme280-oled.dat', import.meta.url));
    try {
        setLanguage('en');
        const { plan } = convert(dat);
        assert.deepEqual(plan.channels.map((c) => c.label),
            ['BME280 — temperature and humidity', 'BME280 — pressure', 'OLED button (GPIO0)']);
        assert.ok(plan.warnings.some((w) => w.includes('about 16 hPa lower')));
        setLanguage('de');
        assert.throws(() => convert(new Uint8Array(100)), /nicht erkannt/);
        setLanguage('xx');
        assert.equal(convert(dat).plan.channels[1].label, 'BME280 — pressure');
    } finally {
        setLanguage('pl');
    }
});

test('plik do zgłoszenia: bez danych dostępowych, ten sam układ i wynik konwersji (wszystkie fikstury)', () => {
    const dir = new URL('./fixtures/', import.meta.url);
    const secrets = ['TestWiFi', 'haslo-testowe', 'test@example.com', 'supla.org', 'pass'];
    for (const name of readdirSync(dir)) {
        const original = readFileSync(new URL(name, dir));
        const anonymous = anonymizeDat(original);
        assert.equal(anonymous.length, original.length, name);
        const head = decoder.decode(anonymous.subarray(0, 586));
        for (const secret of secrets) {
            assert.ok(!head.includes(secret) || (secret === 'supla.org' && head.includes(ANONYMOUS.server)), `${name}: ${secret}`);
        }
        assert.deepEqual(anonymous.subarray(0, 16), ANONYMOUS.guid, name);
        assert.ok(anonymous.subarray(586).every((byte, i) => byte === original[586 + i])
            || name.includes('26.09.23') || name.includes('5.9.7') || name.includes('4.0.8'), name);
        const before = convert(original);
        const after = convert(anonymous);
        assert.deepEqual(after.plan.channels, before.plan.channels, name);
        assert.deepEqual(after.plan.entries, before.plan.entries, name);
        assert.equal(after.summary.ssid, '', name);
        assert.equal(after.summary.server, ANONYMOUS.server, name);
    }
});

test('plik do zgłoszenia: pushover i direct links wyczyszczone przy znanym układzie', () => {
    const dat = makeDat('esp8266', {
        MAX_RELAY: '1', PUSHOVER_TOKEN: 'tajnytoken', DIRECT_LINKS_ON: 'https://svr.supla.org/direct/1/klucz/turn-on',
        WAKE_ON_LAN_MAC: 'AA:BB:CC:DD:EE:FF',
    }, { 12: { nr: 0, fn: F.RELAY } });
    const text = decoder.decode(anonymizeDat(dat));
    for (const secret of ['tajnytoken', 'klucz', 'AA:BB']) {
        assert.ok(!text.includes(secret), secret);
    }
});

test('plik do zgłoszenia: przy nieznanym układzie zostają tylko krótkie liczby i adresy DS18B20', () => {
    const secrets = {
        PUSHOVER_TOKEN: 'tajnytoken', PUSHOVER_USER: 'uQiRzpo4DXghDmr9QzzgQu27', DIRECT_LINKS_ON: '1234/klucz',
        WAKE_ON_LAN_MAC: 'AA:BB:CC:DD:EE:FF', WMBUS_SENSOR_ID: '12345678', WMBUS_SENSOR_KEY: '0123456789ABCDEF0123456789ABCDEF',
        NAME_SENSOR: 'Salon,Łazienka',
    };
    const dat = makeDat('esp8266', { MAX_RELAY: '1', ADDR_DS18B20: '28FF30DB321703A8', ...secrets }, { 12: { nr: 0, fn: F.RELAY } });
    // Dodatkowe zero na końcu — rozmiar nie pasuje do żadnego układu
    const unknown = new Uint8Array(dat.length + 1);
    unknown.set(dat);
    assert.equal(detectVariant(unknown), null);
    const anonymous = anonymizeDat(unknown);
    assert.equal(anonymous.length, unknown.length);
    const text = decoder.decode(anonymous);
    for (const secret of ['TestWiFi', 'Salon', ...Object.values(secrets)]) {
        assert.ok(!text.includes(secret), secret);
    }
    assert.ok(text.includes('28FF30DB321703A8'));
    // Bez zmian zostają separatory i długości, a przekaźnik nadal da się odczytać po odcięciu dodatkowego bajtu
    assert.ok(anonymous.subarray(586).every((byte, i) => byte === unknown[586 + i] || (byte === 0x78 && ![0, 0x2C].includes(unknown[586 + i]))));
    assert.deepEqual(convert(anonymous.subarray(0, dat.length)).plan.entries, convert(dat).plan.entries);
});

test('opcje do zaznaczenia przy budowie — z wpisów kanałów (przekaźnik, przycisk, krańcówki, CSE7766)', () => {
    const dat = makeDat('esp8266', { MAX_RELAY: '1', MAX_BUTTON: '1', MAX_LIMIT_SWITCH: '2' }, {
        12: { nr: 0, fn: F.RELAY, level: 1 },
        0: { nr: 0, fn: F.BUTTON },
        5: { nr: 0, fn: F.LIMIT_SWITCH },
        4: { nr: 1, fn: F.LIMIT_SWITCH },
        3: { nr: 0, fn: F.CSE7766_RX },
        13: { nr: 0, fn: F.CFG_LED },
    });
    const { plan } = convert(dat);
    assert.deepEqual(requiredOptions(plan),
        ['SUPLA_BACKUP', 'SUPLA_RELAY', 'SUPLA_BUTTON', 'SUPLA_LIMIT_SWITCH', 'SUPLA_CSE7766']);
});

test('opcje do zaznaczenia — licznik impulsów (typ z osobnymi flagami), czujniki I2C, a bez kanałów tylko kopia zapasowa', () => {
    const plan = {
        entries: [{ type: 67, flags: 1 }, { type: SDG.BINARY_SENSOR | SDG.FLAG_INVERTED }, { type: SDG.STATUS_LED }],
        i2cSensors: [{ type: 3 }, { type: 5 }],
        virtualRelays: [{}],
        directLinks: [],
    };
    assert.deepEqual(requiredOptions(plan), ['SUPLA_BACKUP', 'SUPLA_IMPULSE_COUNTER', 'SUPLA_LIMIT_SWITCH',
        'SUPLA_BME280', 'SUPLA_OLED', 'SUPLA_VIRTUAL_RELAY']);
    assert.deepEqual(requiredOptions({ entries: [], i2cSensors: [], virtualRelays: [], directLinks: [] }),
        ['SUPLA_BACKUP']);
});

test('plik z polem PRECONFIGURED_STATE na końcu (GG z develop, potem aktualizacja) — rozpoznany, kanały przeniesione', () => {
    const base = makeDat('esp32', { MAX_RELAY: '2', MAX_BUTTON: '2' }, {
        16: { nr: 0, fn: F.RELAY, level: 1 },
        25: { nr: 1, fn: F.RELAY },
        5: { nr: 0, fn: F.BUTTON },
        18: { nr: 1, fn: F.BUTTON },
    });
    const dat = new Uint8Array(base.length + 2);
    dat.set(base);
    dat[base.length] = 0xb5;
    const cfg = parseDat(dat);
    assert.equal(cfg.variant.generation, 'gg-5');
    assert.equal(cfg.variant.preconfiguredState, true);
    const { plan, summary } = convert(dat);
    assert.equal(summary.credentialsOnly, false);
    assert.deepEqual(plan.channels.map((c) => [c.number, c.kind]), [[0, 'relay'], [1, 'at'], [2, 'relay'], [3, 'at']]);
    assert.deepEqual(convert(base).plan.entries, plan.entries);
});
