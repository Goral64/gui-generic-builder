/**
 * Konwerter konfiguracji GUI-Generic (plik .dat) na kopię zapasową SuplaDeviceGUI (plik .tar).
 *
 * Działa w całości w przeglądarce: plik z hasłami nie jest nigdzie wysyłany.
 * Układ pliku .dat odpowiada SuplaConfigManager z GUI-Generic, a wynik — funkcji Backup / Restore z SuplaDeviceGUI
 * (supla-dev.cfg w formacie KeyValue z supla-device oraz blob kanałów supla/cfg).
 */

// Teksty z tym samym parametrem co ten moduł (?ts=…) — zob. converter.js
const { TEXTS } = await import(`./gg-sdg-converter-texts.js${new URL(import.meta.url).search}`);

/**
 * Wersja konwertera (RR.MM.DD, kolejna zmiana tego samego dnia — kolejna pozycja) — podbijać przy każdej zmianie
 * wyniku konwersji. SDG_MIN_VERSION: najstarszy firmware nowego GUI-Generic (BUILD_VERSION), który wczytuje wynik
 * zgodnie z opisem (polaryzacja przekaźników rolet od NEW26.10.06.4, 6 czujników direct links na ESP32 od NEW26.10.07.3,
 * stan przekaźnika po restarcie od NEW26.10.10.1, przekaźniki wirtualne od NEW26.10.10.2,
 * AHT10 od NEW26.10.11.3, wysokość BME280 od NEW26.10.11, HC-SR04 od NEW26.10.12, I2C z grupą magistrali od NEW26.10.12.1).
 * Funkcje z opcji dodanych później mają minimalną wersję w uwadze (termopary NX26.10.27.1, ADE7953 NX26.10.30.1,
 * licznik impulsów NX26.11.25.2, SHT3x NX26.10.26.2). SDG_SOURCE: commit krycha88/GUI-Generic-NX, z którym sprawdzono formaty (typy
 * kanałów, ConfigData, OledConfigBlob, Backup / Restore).
 */
export const CONVERTER_VERSION = '26.12.26';
export const SDG_MIN_VERSION = 'NEW26.10.12.1';
export const SDG_SOURCE = '532aa2e';

let language = 'pl';

/** Język opisów kanałów, uwag i błędów (pl, en, de, fr, es); język strony bez tłumaczeń konwertera — angielski. */
export function setLanguage(lang) {
    language = TEXTS[lang] ? lang : 'en';
}

function T(key, params = {}) {
    return (TEXTS[language][key] ?? TEXTS.en[key] ?? TEXTS.pl[key])(params);
}

// ---------------------------------------------------------------------------------------------------------------------
// Układ pliku .dat (GUI-Generic)
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Pola w kolejności enum _key; każde pole zajmuje długość + 1 bajt (pole o długości 0 nie zajmuje miejsca).
 * Długości części pól zależą od architektury (MAX_GPIO), opcji SUPLA_RELAY i SUPLA_INCREASE_LIMIT oraz od wersji GG:
 * - gpioLength: pole GPIO 32 (GG 2.x) albo 36;
 * - oledAnimationLength: 1 (do 2021-12-23) albo 2;
 * - pushoverFlagsLength: dawny KEY_PUSHOVER (GG 2.x: MAX_GPIO*2), w 4.x KEY_FOR_USE o długości 0, później brak;
 * - directLinksSize: MAX_DIRECT_LINKS_SIZE 32 albo 128 (źródła GG od 2026-04-08 mają 128, ale plik z GG 26.09.23
 *   ma pola o długości 32 — obowiązuje definicja z biblioteki).
 * Starsze wersje kończą listę wcześniej (GG 2.0.3 na OLED_BACK_LIGHT, 4.0.8 na DEEP_SLEEP_TIME, 5.9.7 na MAX_CONDITIONS).
 */
export function ggLayout({
    maxGpio, increaseLimit = false, relay = true, directLinksSize = 128, gpioLength = 36, oledAnimationLength = 2,
    pushoverFlagsLength = 0, preconfiguredState = false,
}) {
    const ds = 20;
    const limit = increaseLimit ? 10 : 5;
    const virtualRelay = increaseLimit ? 20 : 10;
    const rf = increaseLimit ? 20 : 10;
    const links = limit * directLinksSize;
    const fields = [
        ['GUID', 16], ['AUTHKEY', 16], ['WIFI_SSID', 32], ['WIFI_PASS', 64], ['LOGIN', 32], ['LOGIN_PASS', 64],
        ['HOST_NAME', 32], ['SUPLA_SERVER', 65], ['SUPLA_EMAIL', 256],
        ['MAX_RELAY', 2], ['MAX_BUTTON', 2], ['MAX_LIMIT_SWITCH', 2], ['MAX_DHT22', 2], ['MAX_DHT11', 2],
        ['MULTI_MAX_DS18B20', 2], ['MAX_ROLLERSHUTTER', 2], ['ALTITUDE_BMX280', 4], ['IMPULSE_COUNTER_DEBOUNCE_TIMEOUT', 4],
        ['MAX_IMPULSE_COUNTER', 2], ['ACTIVE_SENSOR', 16], ['BOARD', 2], ['CFG_MODE', 2], ['ADDR_DS18B20', 16 * ds],
        ['NAME_SENSOR', 8 * ds],
    ];
    for (let gpio = 0; gpio <= maxGpio; gpio++) {
        fields.push(['GPIO' + gpio, gpioLength]);
    }
    fields.push(['HD44780_TYPE', 1], ['OLED_ANIMATION', oledAnimationLength], ['OLED_BACK_LIGHT_TIME', 2], ['MAX_RGBW', 2]);
    if (pushoverFlagsLength > 0) {
        fields.push(['PUSHOVER', pushoverFlagsLength]);
    }
    fields.push(
        ['PUSHOVER_TOKEN', 32],
        ['PUSHOVER_USER', 32], ['PUSHOVER_MASSAGE', 16 * limit], ['CONDITIONS_SENSOR_TYPE', maxGpio * 2],
        ['CONDITIONS_TYPE', maxGpio], ['CONDITIONS_MIN', maxGpio * 4], ['CONDITIONS_MAX', maxGpio * 4],
        ['HC_SR04_MAX_SENSOR_READ', 3], ['DIRECT_LINKS_ON', links], ['DIRECT_LINKS_OFF', links],
        ['CORRECTION_TEMP', 6 * ds], ['CORRECTION_HUMIDITY', 6 * ds], ['ENABLE_GUI', 1], ['ENABLE_SSL', 1],
        ['OLED_BACK_LIGHT', 2], ['DEEP_SLEEP_TIME', 3], ['MAX_DIRECT_LINKS_SENSOR', 2], ['DIRECT_LINKS_SENSOR', links],
        ['CONDITIONS_SENSOR_NUMBER', maxGpio * 3], ['VIRTUAL_RELAY', (relay ? virtualRelay : maxGpio) * 2],
        ['VIRTUAL_RELAY_MEMORY', (relay ? virtualRelay : maxGpio) * 2], ['RF_BRIDGE_CODE_ON', rf * 10],
        ['RF_BRIDGE_CODE_OFF', rf * 10], ['RF_BRIDGE_LENGTH', rf * 3], ['RF_BRIDGE_TYPE', rf * 2],
        ['RF_BRIDGE_PROTOCOL', rf * 3], ['RF_BRIDGE_PULSE_LENGTHINT', rf * 4], ['RF_BRIDGE_REPEAT', rf * 2],
        ['AT_MULTICLICK_TIME', 4], ['AT_HOLD_TIME', 4], ['NUMBER_BUTTON', maxGpio * 2], ['ANALOG_BUTTON', 2 * limit],
        ['ANALOG_INPUT_EXPECTED', 5 * limit], ['MAX_ANALOG_READING', 2], ['FORCE_RESTART_ESP', 1], ['ACTIVE_EXPENDER', 20],
        ['DIRECT_LINKS_TYPE', 3 * limit], ['PUSHOVER_SOUND', 3 * limit], ['WAKE_ON_LAN_MAX', 2],
        ['WAKE_ON_LAN_MAC', limit * 18], ['CONDITIONS_CLIENT_TYPE', maxGpio * 2], ['CONDITIONS_CLIENT_TYPE_NUMBER', maxGpio * 3],
        ['MAX_CONDITIONS', 2], ['EXPANDER_NUMBER_BUTTON', 96], ['NUMBER_BUTTON_ADDITIONAL', 36], ['ALTITUDE_MS5611', 4],
        ['ACTIVE_SENSOR_2', 96], ['THERMOSTAT_TYPE', 2 * limit], ['THERMOSTAT_MAIN_THERMOMETER_CHANNEL', 3 * limit],
        ['THERMOSTAT_AUX_THERMOMETER_CHANNEL', 3 * limit], ['THERMOSTAT_HISTERESIS', 4 * limit],
        ['THERMOSTAT_TEMPERATURE_MIN', 4 * limit], ['THERMOSTAT_TEMPERATURE_MAX', 4 * limit], ['WMBUS_SENSOR', 30],
        ['WMBUS_SENSOR_ID', 100], ['WMBUS_SENSOR_KEY', 200],
    );
    // GG z gałęzi develop (od 2026-01-07) ma na końcu KEY_PRECONFIGURED_STATE. Po aktualizacji do wersji bez tego pola
    // plik na urządzeniu zostaje dłuższy (GG czyta tylko znane pola), a „Zapisz konfigurację” wysyła go w całości.
    if (preconfiguredState) {
        fields.push(['PRECONFIGURED_STATE', 1]);
    }
    return fields;
}

export function layoutSize(layout) {
    return layout.reduce((sum, [, length]) => sum + length + 1, 0);
}

/** Najkrótszy obsługiwany plik kończy się na tym polu (GG 2.0.3). */
const SHORTEST_LAST_FIELD = 'OLED_BACK_LIGHT';

/**
 * Generacje układu pliku. Generacje bez Action Trigger (GG przed 2021-11-15) tworzyły rolety tylko przy
 * skonfigurowanym przekaźniku i krańcówki zawsze z pull-up.
 */
const GENERATIONS = [
    // do 2021-07-09 (np. 2.0.3)
    { generation: 'gg-2', gpioLength: 32, oledAnimationLength: 1, pushoverFlagsLength: -1, legacy: true },
    // 2021-07-09 – 2021-08-10: pole GPIO 36, jeszcze z KEY_PUSHOVER
    { generation: 'gg-3', gpioLength: 36, oledAnimationLength: 1, pushoverFlagsLength: -1, legacy: true },
    // 2021-08-10 – 2021-12-23 (np. 4.0.8); Action Trigger od 4.3.5 (2021-11-15) — przełącznik na stronie
    { generation: 'gg-4', gpioLength: 36, oledAnimationLength: 1, pushoverFlagsLength: 0, legacy: true },
    // od 2021-12-23 (4.5.7)
    { generation: 'gg-5', gpioLength: 36, oledAnimationLength: 2, pushoverFlagsLength: 0, legacy: false },
];

/** Kombinacje opcji kompilacji i wersji, które zmieniają układ pliku. */
export const GG_VARIANTS = [];
for (const [arch, maxGpio] of [['esp8266', 17], ['esp32', 39]]) {
    for (const generation of GENERATIONS) {
        for (const directLinksSize of [128, 32]) {
            for (const increaseLimit of [false, true]) {
                for (const relay of [true, false]) {
                    for (const preconfiguredState of generation.generation === 'gg-5' ? [false, true] : [false]) {
                        const options = {
                            arch, maxGpio, increaseLimit, relay, directLinksSize, ...generation,
                            pushoverFlagsLength: generation.pushoverFlagsLength < 0 ? maxGpio * 2 : 0,
                            preconfiguredState,
                        };
                        GG_VARIANTS.push({ ...options, size: layoutSize(ggLayout(options)) });
                    }
                }
            }
        }
    }
}

/**
 * Warianty pasujące rozmiarem: pełny układ albo układ obcięty po polu OLED_BACK_LIGHT lub dalszym (starsze wersje GG).
 * Zwraca listę { ...wariant, fieldCount }.
 */
export function variantCandidates(size) {
    const result = [];
    for (const variant of GG_VARIANTS) {
        const layout = ggLayout(variant);
        const minimum = layout.findIndex(([name]) => name === SHORTEST_LAST_FIELD) + 1;
        let total = 0;
        layout.forEach(([, length], index) => {
            total += length + 1;
            if (index + 1 >= minimum && total === size) {
                result.push({ ...variant, fieldCount: index + 1 });
            }
        });
    }
    return result;
}

/** Pola czytane przez konwerter — muszą mieć te same wartości we wszystkich pasujących wariantach. */
const READ_FIELDS = ['MAX_RELAY', 'MAX_BUTTON', 'MAX_LIMIT_SWITCH', 'MAX_DHT22', 'MAX_DHT11', 'MULTI_MAX_DS18B20',
    'MAX_ROLLERSHUTTER', 'MAX_IMPULSE_COUNTER', 'ACTIVE_SENSOR', 'MAX_RGBW', 'ENABLE_SSL', 'MAX_DIRECT_LINKS_SENSOR',
    'DIRECT_LINKS_SENSOR', 'VIRTUAL_RELAY', 'NUMBER_BUTTON', 'ANALOG_BUTTON', 'MAX_ANALOG_READING', 'WAKE_ON_LAN_MAX',
    'WAKE_ON_LAN_MAC', 'ACTIVE_SENSOR_2', 'THERMOSTAT_TYPE'];

export function detectVariant(bytes) {
    const valid = variantCandidates(bytes.length)
        .map((variant) => new GgConfig(bytes, variant))
        .filter((cfg) => looksValid(cfg));
    if (valid.length === 0) {
        return null;
    }
    const signature = (cfg) => JSON.stringify([cfg.variant.arch, cfg.variant.legacy,
        ...READ_FIELDS.map((name) => cfg.value(name)),
        ...Array.from({ length: cfg.variant.maxGpio + 1 }, (_, gpio) => cfg.value('GPIO' + gpio))]);
    if (new Set(valid.map(signature)).size > 1) {
        return null;
    }
    return valid[0].variant;
}

/**
 * Kontrola wiarygodności: pola GPIO oraz ENABLE_GUI / ENABLE_SSL (zapisywane we wszystkich wersjach) zawierają tylko
 * cyfry i przecinki i kończą się zerem. Pozostałe pola mogą zawierać przypadkowe bajty (opcje nieskompilowane w GG 4.x).
 */
function looksValid(cfg) {
    const numeric = /^[0-9,]*$/;
    const names = [];
    for (let gpio = 0; gpio <= cfg.variant.maxGpio; gpio++) {
        names.push('GPIO' + gpio);
    }
    if (cfg.variant.fieldCount > cfg.index('ENABLE_SSL')) {
        names.push('ENABLE_GUI', 'ENABLE_SSL');
        // GG zapisuje ENABLE_GUI w każdej wersji — puste pole oznacza, że układ (np. rozmiar linków) się nie zgadza
        if (!['0', '1'].includes(cfg.rawValue('ENABLE_GUI'))) {
            return false;
        }
    }
    return names.every((name) => cfg.hasTerminator(name) && numeric.test(cfg.rawValue(name)));
}

/** Pola liczbowe — wartość spoza cyfr, przecinków i kropek traktujemy jak pustą (pole nieczytane przez GG). */
const NUMERIC_FIELD = /^(MAX_|MULTI_MAX_|GPIO\d|ACTIVE_SENSOR|ACTIVE_EXPENDER|NUMBER_BUTTON|VIRTUAL_RELAY|ANALOG_BUTTON|THERMOSTAT_TYPE|ENABLE_|AT_|BOARD|CFG_MODE|WAKE_ON_LAN_MAX)/;

/** Funkcje GPIO (enum _function). */
export const F = {
    OFF: 0, RELAY: 1, BUTTON: 2, LIMIT_SWITCH: 3, CFG_LED: 4, CFG_BUTTON: 5, DS18B20: 6, DHT11: 7, DHT22: 8, SDA: 9,
    SCL: 10, TRIG: 11, ECHO: 12, SI7021_SONOFF: 13, CLK: 14, CS: 15, MISO: 16, IMPULSE_COUNTER: 17, CF: 18, CF1: 19,
    SEL: 20, LED: 21, RGBW_RED: 22, RGBW_GREEN: 23, RGBW_BLUE: 24, RGBW_BRIGHTNESS: 25, NTC_10K: 26, PZEM_RX: 27,
    PZEM_TX: 28, CSE7766_RX: 29, MPX_5XXX: 30, ANALOG_READING: 31, BUTTON_STOP: 32, RF_BRIDGE_TRANSMITTER: 33,
    RF_BRIDGE_RECEIVE: 34, VINDRIKTNING_IKEA: 35, PMSX003_RX: 36, PMSX003_TX: 37, ADE7953_IRQ: 38, SDM_RX: 39,
    SDM_TX: 40, SDA_2: 41, SCL_2: 42, MOSI: 43, GDO0: 44, GDO2: 45,
};

/** Elementy pola GPIO (enum _settings). */
const E = { NR: 0, FUNCTION: 1, LEVEL: 2, PULL_UP: 3, MEMORY: 4, ACTION: 5, EVENT: 6, CFG: 7, INVERSED: 16, CFG_LED: 17 };

/** Czujniki I2C/SPI (enum _sensor i _sensor2). */
const SENSOR = {
    BME280: 0, SHT3X: 1, SI7021: 2, MAX6675: 3, OLED: 4, BMP280: 6, VL53L0X: 7, HDC1080: 8, HD44780: 9, MAX31855: 10,
    BH1750: 11, MAX44009: 12,
};
const SENSOR2 = { MS5611: 0, CC1101: 1, AHTX0: 2, SPS30: 3, INA219: 4 };

const EVENT_ON_CHANGE = 2;
const EVENT_ON_HOLD = 3;
const EVENT_ON_MOTION_SENSOR = 4;
const ACTION_AUTOMATIC_STAIRCASE = 3;
const RS_STEP_BY_STEP = 0;
/** Reakcja przekaźnika po restarcie w GG (enum MEMORY): 0 wyłączony, 1 włączony, 2 przywróć stan. */
const MEMORY_ON = 1;
const MEMORY_RESTORE = 2;
const VIRTUAL_RELAY_GPIO = 77;
const ANALOG_BUTTON_GPIO = 'A0';
const OFF = -1;

const decoder = new TextDecoder('utf-8');

/** Model pliku .dat: surowe pola i odczyt wartości tak jak w ConfigOption (getValue, getElement, toInt). */
export class GgConfig {
    constructor(bytes, variant) {
        this.variant = variant;
        this.fields = new Map();
        let offset = 0;
        const layout = ggLayout(variant);
        const count = variant.fieldCount ?? layout.length;
        this.order = layout.map(([name]) => name);
        layout.forEach(([name, length], index) => {
            // Pola spoza starszego, krótszego pliku są puste — jak w GG po wczytaniu krótszego configa
            this.fields.set(name, index < count ? bytes.subarray(offset, offset + length + 1) : new Uint8Array(length + 1));
            offset += length + 1;
        });
    }

    /** Ostatni bajt pola musi być zerem (setValue ucina wartość do długości pola). */
    hasTerminator(name) {
        const field = this.fields.get(name);
        return field[field.length - 1] === 0;
    }

    /** Bajty wartości do pierwszego zera. */
    raw(name) {
        const field = this.fields.get(name);
        const end = field.indexOf(0);
        return field.subarray(0, end < 0 ? field.length : end);
    }

    index(name) {
        return this.order.indexOf(name);
    }

    rawValue(name) {
        return decoder.decode(this.raw(name));
    }

    value(name) {
        const value = this.rawValue(name);
        return NUMERIC_FIELD.test(name) && !/^[0-9,.\-]*$/.test(value) ? '' : value;
    }

    int(name) {
        return toInt(this.value(name));
    }

    element(name, index) {
        const value = this.value(name);
        return value === '' ? '' : (value.split(',')[index] ?? '');
    }

    elementInt(name, index) {
        return toInt(this.element(name, index));
    }

    /** Pierwsze 16 bajtów pola GUID/AUTHKEY — dokładnie te, z którymi urządzenie rejestrowało się w chmurze. */
    key16(name) {
        return this.fields.get(name).slice(0, 16);
    }

    gpioElement(gpio, index) {
        return this.elementInt('GPIO' + gpio, index);
    }

    /** Odpowiednik SuplaConfigESP::getGpio(nr, function). */
    getGpio(nr, fn) {
        for (let gpio = 0; gpio <= this.variant.maxGpio; gpio++) {
            if (this.gpioElement(gpio, E.FUNCTION) === fn && this.gpioElement(gpio, E.NR) === nr + 1) {
                return gpio;
            }
        }
        if (fn === F.RELAY && this.elementInt('VIRTUAL_RELAY', nr)) {
            return VIRTUAL_RELAY_GPIO;
        }
        if (fn === F.BUTTON && this.variant.arch === 'esp8266' && this.elementInt('ANALOG_BUTTON', nr)) {
            return ANALOG_BUTTON_GPIO;
        }
        return OFF;
    }

    numberButton(nr) {
        const value = this.element('NUMBER_BUTTON', nr);
        return value === '' ? nr : toInt(value);
    }

    level(gpio) {
        return isPhysical(gpio) ? this.gpioElement(gpio, E.LEVEL) : 0;
    }
}

function toInt(text) {
    const value = parseInt(text, 10);
    return Number.isNaN(value) ? 0 : value;
}

function isPhysical(gpio) {
    return Number.isInteger(gpio) && gpio >= 0 && gpio !== VIRTUAL_RELAY_GPIO;
}

export class ConversionError extends Error {}

/** Pola dostępowe na początku pliku — ten sam układ we wszystkich wersjach GG (także 2.x). */
const CREDENTIAL_FIELDS = 9;

export function parseDat(input) {
    const bytes = input instanceof Uint8Array ? input : new Uint8Array(input);
    const variant = detectVariant(bytes);
    if (variant) {
        return new GgConfig(bytes, variant);
    }
    // Nieznany układ dalszej części pliku (np. GG 2.x) — przenosimy tylko dane dostępowe
    const credentials = { arch: null, maxGpio: 17, credentialsOnly: true, fieldCount: CREDENTIAL_FIELDS };
    const prefix = layoutSize(ggLayout(credentials).slice(0, CREDENTIAL_FIELDS));
    if (bytes.length > prefix) {
        const cfg = new GgConfig(bytes, credentials);
        if (credentialsLookValid(cfg)) {
            return cfg;
        }
    }
    throw new ConversionError(T('notRecognized', { size: bytes.length }));
}

function credentialsLookValid(cfg) {
    const strict = new TextDecoder('utf-8', { fatal: true });
    const texts = ['WIFI_SSID', 'WIFI_PASS', 'LOGIN', 'LOGIN_PASS', 'HOST_NAME', 'SUPLA_SERVER', 'SUPLA_EMAIL'];
    return cfg.value('SUPLA_SERVER') !== '' && texts.every((name) => {
        try {
            return cfg.hasTerminator(name) && !/[\u0000-\u001f]/.test(strict.decode(cfg.raw(name)));
        } catch {
            return false;
        }
    });
}

// ---------------------------------------------------------------------------------------------------------------------
// Numeracja kanałów GG i mapowanie na SuplaDeviceGUI
// ---------------------------------------------------------------------------------------------------------------------

/** ChannelType z SuplaDeviceGUI (src/src/device/device_types.h). */
export const SDG = {
    RELAY: 1, BUTTON: 2, LED: 3, ROLLER_SHUTTER_MOTOR_UP: 4, ROLLER_SHUTTER_MOTOR_DOWN: 5, DS18X20: 8, DHT22: 9,
    I2C_SCL: 11, I2C_SDA: 12, PZEM_TX: 21, PZEM_RX: 22, POWER_CF: 23, POWER_CF1: 24, POWER_SEL: 25, CSE7766_RX: 27,
    BINARY_SENSOR: 28, STATUS_LED: 32, ULTRASONIC_TRIG: 41, ULTRASONIC_ECHO: 42, SPI_SCK: 44, ADC: 49, SPI_MISO: 52,
    MAX6675_CS: 56, MAX31855_CS: 57, ADE7953_IRQ: 59, IMPULSE_COUNTER: 67,
    FLAG_INVERTED: 0x40, FLAG_NO_PULLUP: 0x80,
};
/**
 * Flagi w osobnym bajcie wpisu kanału (nowy GUI-Generic od NX26.11.19.2, ChannelConfig::flags). Starszy, 5-bajtowy
 * wpis trzyma flagi w bitach 0x40 / 0x80 typu i nowa wersja nadal go wczytuje, ale nie zmieści w nim typu ≥ 0x40.
 */
const CHANNEL_FLAG = { INVERTED: 1, NO_PULLUP: 2 };
/** Typy od 0xE0 w starym wpisie nie mają flag (src/src/device/storage.cpp, migracja konfiguracji). */
const CHANNEL_EXTENDED_TYPE_MIN = 0xE0;
const CHANNEL_TYPE_MASK = 0x3F;
/** Numer kanału wpisu bez kanału Supla (tak zapisuje go nowy GUI-Generic) — 0 zajmowałby kanał 0. */
const NO_CHANNEL = 0xff;
/** Magistrala I2C wpisów SDA / SCL — nowy GUI-Generic od NEW26.10.12.1 uruchamia I2C tylko z grupy 1 (pierwsza magistrala). */
const I2C_BUS = 1;
const BUTTON_TYPE = { MONOSTABLE: 0, BISTABLE: 1, MOTION_SENSOR: 2 };
const BUTTON_FUNCTION = { LEGACY: 0, ROLLER_UP: 4, ROLLER_DOWN: 5, PANEL_PLUS: 7 };
const BUTTON_FUNCTION_SHIFT = 2;
const BUTTON_CONFIG_DISABLED = 0x80;
/**
 * Stan wyjścia po restarcie w buttonType wpisu przekaźnika (src/src/device/output_startup.cpp): bit 0x40 = stan
 * ustawiony (0x80 włączony, bez niego wyłączony), bez bitu 0x40 — przywróć ostatni stan.
 */
const STARTUP = { OFF: 0x40, ON: 0xC0, RESTORE: 0 };
/**
 * Przekaźniki wirtualne nowego GUI-Generic (src/src/device/virtual_relays.cpp): blob vRelay1, bajt na przekaźnik —
 * indeks w pulach kanałów 0–15 i 97–111 (bity 0–4) i stan po restarcie OutputStartup (bity 5–7: 0 przywróć,
 * 1 wyłączony, 2 włączony). Blob < 32 B, więc trafia do supla-dev.cfg.
 */
const VIRTUAL_RELAY_POOLS = [{ first: 0, count: 16 }, { first: 97, count: 15 }];
const VIRTUAL_STARTUP = { RESTORE: 0, OFF: 1, ON: 2 };
const VIRTUAL_STARTUP_SHIFT = 5;
const I2C_SENSOR = { BMP280: 2, BME280: 3, BH1750: 4, OLED: 5, INA219: 6, AHT10: 7, SHT3X: 9 };
/** Adresy AHTx0 w GG (KEY_ACTIVE_SENSOR_2); nowy GUI-Generic ma AHT10 tylko pod 0x38. */
const AHT_ADDRESS = { X38: 1, X39: 2, BOTH: 3 };
/** Jedyny adres INA219 w nowym GUI-Generic (GG zapisuje adres dziesiętnie: 64 = 0x40, 68 = 0x44). */
const INA219_ADDRESS = 0x40;
/** OledConfigBlob z nowego GUI-Generic (src/src/display/oled.h) — wartości domyślne z initOledConfig(). */
const OLED_MAX_FRAMES = 8;
const OLED_TEXT_SIZE = 32;
const OLED_DEFAULT = { type: 2, brightness: 100, backlightTime: 60, screenTime: 10 };
/** Domyślny poziom przygaszenia OLED w GG (%). */
const GG_OLED_BACK_LIGHT = 20;
const BMX280_ADDRESS_0X76 = 1;

export const SDG_LIMITS = {
    esp8266: { channels: 16, i2c: 8, directLinks: 1 },
    esp32: { channels: 32, i2c: 16, directLinks: 6 },
};

/**
 * Czujniki direct links nowego GUI-Generic (src/src/sensor/direct_links.cpp): stałe kanały od 122, blob dl<slot>_v1
 * Settings {char url[256]; u16 interval; u8 type; u8 enabled} (260 B, bez dopełnienia).
 * Typy GG (enum DIRECT_LINKS_TYPE): 1 temperatura, 2 temp. + wilgotność, 3 ciśnienie, 4 licznik 1F, 5 odległość,
 * 6 głębokość, 7 licznik 3F; w SDG (DirectLinks::Type): 1, 2, 3, 4 (Meter1), 6, 7, 5 (Meter3).
 */
const DL_FIRST_CHANNEL = 122;
const DL_URL_SIZE = 256;
const DL_INTERVAL = 60;
const DL_TYPE = { 1: 1, 2: 2, 3: 3, 4: 4, 5: 6, 6: 7, 7: 5 };
const DL_TEMPERATURE = 1;
/** Link zapisany przez GG — tylko znaki drukowalne ASCII (inaczej pole nieczytane, przypadkowe bajty). */
const PRINTABLE = /^[\x20-\x7e]+$/;
/**
 * Czujnik ultradźwiękowy nowego GUI-Generic (src/src/sensor/UltrasonicSensor.cpp): kanał pomiaru ogólnego z numerem
 * wpisu TRIG z zakresu 81–111, blob us_v4 {u8 enabled; u8 model; u8 mode; u16 minDistance; u16 maxDistance;
 * u16 intervalMs} (tryb odległości — bez pól zbiornika), odległości w 0,01 cm.
 */
const ULTRASONIC_CHANNELS = { first: 81, end: 112 };
const ULTRASONIC_DEFAULT = { minDistance: 200, maxDistance: 40000, intervalMs: 1000 };
const MAX_CONTROL_GROUPS = 32;
/** Numer w wierszu GPIO: formularz nowego GUI-Generic ma w każdym wierszu pole z min=1 (także ukryte), więc 0 blokuje zapis. */
const DEFAULT_GROUP = 1;
/** Klasyczny ESP32: nowy GUI-Generic przyjmuje ADC tylko na ADC1 (GPIO32–39). */
const ESP32_ADC1_FIRST = 32;
const ESP32_ADC1_LAST = 39;
/** Nowy GUI-Generic na ESP8266 przyjmuje licznik impulsów tylko na GPIO0–16 (isImpulseCounterGpio). */
const ESP8266_IMPULSE_COUNTER_MAX_GPIO = 16;
/** Numer w wierszu ADE7953 IRQ: nowy GUI-Generic uruchamia licznik tylko z modelem 3 (initAde7953). */
const ADE7953_MODEL = 3;
/** Domyślny czas debounce licznika impulsów w supla-device i w GG (ms); nowy GUI-Generic go nie zmienia. */
const IMPULSE_COUNTER_DEBOUNCE_MS = 10;
/** MULTI_DS_MAX_DEVICES_COUNT z supla-device. */
const SDG_MAX_DS_SENSORS = 10;

/**
 * Odtwarza listę kanałów GG (kolejność tworzenia z GUI-Generic.ino) i buduje konfigurację kanałów SDG.
 * options.actionTrigger — czy firmware GG był skompilowany z SUPLA_ACTION_TRIGGER (nie wynika z pliku .dat);
 * domyślnie tak, a dla GG sprzed Action Trigger (generacje 2.x i 4.x) — nie.
 */
export function defaultActionTrigger(cfg, options = {}) {
    if (options.actionTrigger !== undefined) {
        return Boolean(options.actionTrigger);
    }
    return !cfg.variant.legacy;
}

export function planChannels(cfg, options = {}) {
    const legacy = Boolean(cfg.variant.legacy);
    const actionTrigger = defaultActionTrigger(cfg, options);
    const plan = {
        channels: [],
        entries: [],
        i2cSensors: [],
        dsSensors: [],
        directLinks: [],
        virtualRelays: [],
        ultrasonic: null,
        bmeAltitude: null,
        warnings: [],
        uncertain: [],
    };
    if (cfg.variant.credentialsOnly) {
        plan.warnings.push(T('credentialsOnly'));
        return plan;
    }
    let next = 0;
    const addChannel = (label, transferred, extra = {}) => {
        const channel = { number: next++, label, transferred, ...extra };
        plan.channels.push(channel);
        return channel;
    };
    const warn = (text) => plan.warnings.push(text);
    const entry = (gpio, type, group = DEFAULT_GROUP, buttonType = 0, number = NO_CHANNEL, flags = undefined) => {
        plan.entries.push(flags === undefined ? { gpio, type, group, buttonType, number }
            : { gpio, type, group, buttonType, number, flags });
    };
    const atActive = new Set();
    const pendingButtons = [];

    // Tryb konfiguracji tylko z przycisku, który był nim w GG — o ile ten przycisk jest też przyciskiem kanału
    // (osobnego przycisku konfiguracji nowy GUI-Generic nie ma; wtedy zostaje włączony na wszystkich przyciskach)
    const cfgButtonExists = rangeGpio(cfg).some((gpio) => cfg.gpioElement(gpio, E.CFG) === 1
        && cfg.gpioElement(gpio, E.FUNCTION) === F.BUTTON);
    const buttonEntry = (b, gpio, group, fn) => {
        if (gpio === ANALOG_BUTTON_GPIO) {
            warn(T('analogButton', { b: b + 1 }));
            return null;
        }
        const event = cfg.gpioElement(gpio, E.EVENT);
        const action = cfg.gpioElement(gpio, E.ACTION);
        let type = SDG.BUTTON;
        if (!cfg.gpioElement(gpio, E.INVERSED)) {
            type |= SDG.FLAG_INVERTED;
        }
        if (!cfg.gpioElement(gpio, E.PULL_UP)) {
            type |= SDG.FLAG_NO_PULLUP;
        }
        let buttonType = BUTTON_TYPE.MONOSTABLE;
        if (event === EVENT_ON_CHANGE) {
            buttonType = BUTTON_TYPE.BISTABLE;
        } else if (event === EVENT_ON_MOTION_SENSOR) {
            buttonType = BUTTON_TYPE.MOTION_SENSOR;
        }
        if (event === EVENT_ON_HOLD || action === ACTION_AUTOMATIC_STAIRCASE) {
            warn(T('buttonHold', { b: b + 1, gpio }));
        }
        buttonType |= fn << BUTTON_FUNCTION_SHIFT;
        if (cfgButtonExists && cfg.gpioElement(gpio, E.CFG) !== 1) {
            buttonType |= BUTTON_CONFIG_DISABLED;
        }
        const item = { gpio, type, group, buttonType, number: null };
        plan.entries.push(item);
        return item;
    };
    const buttonAt = (b, item, label) => {
        if (actionTrigger) {
            const channel = addChannel(label, item !== null, { kind: 'at' });
            atActive.add(b);
            if (item) {
                item.number = channel.number;
            }
        } else if (item) {
            pendingButtons.push({ item, label });
        }
    };

    // Ekspandery (MCP23017, PCF857x): przekaźniki, przyciski i inne funkcje na ekspanderze GG szuka inną ścieżką —
    // nie są jeszcze przenoszone, a ich kanały mogą przesunąć numerację pozostałych
    const expanderTypes = Array.from({ length: 40 }, (_, fn) => cfg.elementInt('ACTIVE_EXPENDER', fn));
    // Przypisanie do ekspandera to para MCP23017_NR_n / MCP23017_FUNCTION_n (elementy 8/9 … 14/15); pojedyncze wartości
    // to pozostałości starszego układu elementów (np. w GG 2.0.x)
    const expanderPins = rangeGpio(cfg).some((gpio) => [8, 10, 12, 14].some((element) => cfg.gpioElement(gpio, element) !== 0
        && cfg.gpioElement(gpio, element + 1) !== 0));
    if (expanderTypes.some((type) => type !== 0) || expanderPins) {
        plan.uncertain.push(T('expanderUncertain'));
        warn(T('expanderWarn'));
    }

    // 1. Przekaźniki, rolety i termostaty
    let rollerShutters = cfg.int('MAX_ROLLERSHUTTER');
    const maxRelay = cfg.int('MAX_RELAY');
    const maxButton = cfg.int('MAX_BUTTON');
    for (let nr = 0; nr < maxRelay; nr++) {
        // Starsze GG pomijały numer bez przekaźnika, nie zużywając rolety
        if (legacy && cfg.getGpio(nr, F.RELAY) === OFF) {
            continue;
        }
        if (rollerShutters > 0) {
            const up = cfg.getGpio(nr, F.RELAY);
            const down = cfg.getGpio(nr + 1, F.RELAY);
            const ok = isPhysical(up) && isPhysical(down);
            const channel = addChannel(T('roller', { nr: nr + 1, up, down }), ok, { kind: 'rs' });
            const group = nr + 1;
            if (ok) {
                // Jak przy przekaźniku: flaga odwrócenia = załączany stanem wysokim (GG LEVEL 1)
                entry(up, SDG.ROLLER_SHUTTER_MOTOR_UP | (cfg.level(up) ? SDG.FLAG_INVERTED : 0), group, 0,
                    channel.number);
                entry(down, SDG.ROLLER_SHUTTER_MOTOR_DOWN | (cfg.level(down) ? SDG.FLAG_INVERTED : 0), group, 0,
                    channel.number);
            } else {
                warn(T('rollerMissing', { nr: nr + 1 }));
            }
            const buttonUp = cfg.getGpio(nr, F.BUTTON);
            const buttonDown = cfg.getGpio(nr + 1, F.BUTTON);
            const action = isPhysical(buttonUp) ? cfg.gpioElement(buttonUp, E.ACTION) : -1;
            if (buttonUp !== OFF && action === RS_STEP_BY_STEP) {
                const item = buttonEntry(nr, buttonUp, group, BUTTON_FUNCTION.LEGACY);
                buttonAt(nr, item, T('rollerButtonStep', { nr: nr + 1 }));
            } else if (buttonUp !== OFF && buttonDown !== OFF) {
                const itemUp = buttonEntry(nr, buttonUp, group, BUTTON_FUNCTION.ROLLER_UP);
                const itemDown = buttonEntry(nr + 1, buttonDown, group, BUTTON_FUNCTION.ROLLER_DOWN);
                buttonAt(nr, itemUp, T('rollerButtonUp', { nr: nr + 1 }));
                buttonAt(nr + 1, itemDown, T('rollerButtonDown', { nr: nr + 1 }));
            }
            if (cfg.getGpio(nr, F.BUTTON_STOP) !== OFF) {
                warn(T('rollerStop', { nr: nr + 1 }));
            }
            rollerShutters--;
            nr++;
            continue;
        }

        const pinRelay = cfg.getGpio(nr, F.RELAY);
        if (pinRelay === OFF) {
            continue;
        }
        if (cfg.elementInt('THERMOSTAT_TYPE', nr) !== 0) {
            addChannel(T('thermostat', { nr: nr + 1 }), false, { kind: 'hvac' });
            plan.uncertain.push(T('thermostatUncertain', { nr: nr + 1 }));
            warn(T('thermostatWarn', { nr: nr + 1 }));
            continue;
        }
        const group = nr + 1;
        if (pinRelay === VIRTUAL_RELAY_GPIO) {
            const channel = addChannel(T('virtualRelay', { nr: nr + 1 }), true, { kind: 'relay' });
            const index = virtualRelayIndex(channel.number);
            if (index === null) {
                channel.transferred = false;
                warn(T('virtualRelayChannel', { nr: nr + 1, number: channel.number }));
            } else {
                plan.virtualRelays.push({ index, number: channel.number,
                    startup: virtualStartup(cfg.elementInt('VIRTUAL_RELAY_MEMORY', nr)) });
            }
        } else {
            const channel = addChannel(T('relay', { nr: nr + 1, gpio: pinRelay }), true, { kind: 'relay' });
            entry(pinRelay, SDG.RELAY | (cfg.level(pinRelay) ? SDG.FLAG_INVERTED : 0), group,
                startupState(cfg.gpioElement(pinRelay, E.MEMORY)), channel.number);
            const pinLed = cfg.getGpio(nr, F.LED);
            if (isPhysical(pinLed)) {
                entry(pinLed, SDG.LED | (cfg.level(pinLed) ? 0 : SDG.FLAG_INVERTED), group);
            }
        }
        for (let b = 0; b < maxButton; b++) {
            const target = cfg.numberButton(b);
            const pinButton = cfg.getGpio(b, F.BUTTON);
            if (pinButton !== OFF && target === nr && cfg.getGpio(target, F.RELAY) !== OFF) {
                // Przycisk nie steruje przekaźnikiem wirtualnym (poza mapą przekaźników nowego GUI-Generic)
                const item = buttonEntry(b, pinButton, pinRelay === VIRTUAL_RELAY_GPIO ? 0 : group, BUTTON_FUNCTION.LEGACY);
                buttonAt(b, item, T('buttonRelay', { b: b + 1, nr: nr + 1 }));
                if (pinRelay === VIRTUAL_RELAY_GPIO) {
                    warn(T('virtualRelayButton', { b: b + 1, nr: nr + 1 }));
                }
            }
        }
    }
    if (plan.virtualRelays.length > 0) {
        warn(T('virtualRelayWarn'));
    }

    // 2. Krańcówki
    for (let nr = 0; nr < cfg.int('MAX_LIMIT_SWITCH'); nr++) {
        const gpio = cfg.getGpio(nr, F.LIMIT_SWITCH);
        if (isPhysical(gpio)) {
            const channel = addChannel(T('limitSwitch', { nr: nr + 1, gpio }), true, { kind: 'binary' });
            const pullUp = legacy || cfg.gpioElement(gpio, E.PULL_UP);
            entry(gpio, SDG.BINARY_SENSOR | SDG.FLAG_INVERTED | (pullUp ? 0 : SDG.FLAG_NO_PULLUP),
                nr + 1, 0, channel.number);
        }
    }

    // 3. Wake on LAN
    for (let nr = 0; nr < cfg.int('WAKE_ON_LAN_MAX'); nr++) {
        if (cfg.element('WAKE_ON_LAN_MAC', nr) !== '') {
            addChannel(`Wake on LAN ${nr + 1}`, false, { kind: 'other' });
            warn(T('notSupported', { label: `Wake on LAN ${nr + 1}` }));
        }
    }

    // 4. DS18B20
    const pinDs = cfg.getGpio(0, F.DS18B20);
    if (isPhysical(pinDs)) {
        const ggCount = Math.max(1, cfg.int('MULTI_MAX_DS18B20'));
        const count = Math.min(ggCount, SDG_MAX_DS_SENSORS);
        const first = addChannel(`DS18B20 1 (GPIO${pinDs})`, true, { kind: 'ds' });
        for (let i = 1; i < ggCount; i++) {
            addChannel(`DS18B20 ${i + 1}`, i < count, { kind: 'ds' });
        }
        if (ggCount > count) {
            warn(T('dsLimit', { max: SDG_MAX_DS_SENSORS }));
        }
        entry(pinDs, SDG.DS18X20, DEFAULT_GROUP, 0, first.number);
        // Nowy GUI-Generic tworzy kanał termometru tylko dla czujnika zapisanego w konfiguracji (sam go nie szuka),
        // dlatego zapisujemy adresy z GG — przy jednym czujniku GG też je czasem ma.
        const addresses = Array.from({ length: count }, (_, i) => parseDsAddress(cfg.element('ADDR_DS18B20', i)));
        if (addresses.every((address) => address !== null)) {
            addresses.forEach((address, i) => {
                plan.dsSensors.push({ subDeviceId: i + 1, number: first.number + i, address });
            });
        } else {
            warn(T(count > 1 ? 'dsNoAddresses' : 'dsConnect'));
        }
    }

    // 5. Czujniki direct links: kanał w kolejności GG, w nowym GUI-Generic na stałym kanale 122 + slot
    directLinkSensors(cfg, plan, addChannel, warn);

    // Czujniki bez odpowiednika w SuplaDeviceGUI (liczone, żeby zachować numerację)
    for (let nr = 0; nr < cfg.int('MAX_DHT11'); nr++) {
        const gpio = cfg.getGpio(nr, F.DHT11);
        if (gpio !== OFF) {
            addChannel(`DHT11 ${nr + 1} (GPIO${gpio})`, false, { kind: 'other' });
            warn(T('dht11Warn', { nr: nr + 1 }));
        }
    }
    for (let nr = 0; nr < cfg.int('MAX_DHT22'); nr++) {
        const gpio = cfg.getGpio(nr, F.DHT22);
        if (isPhysical(gpio)) {
            const channel = addChannel(`DHT22 ${nr + 1} (GPIO${gpio})`, true, { kind: 'dht' });
            entry(gpio, SDG.DHT22, nr + 1, 0, channel.number);
        }
    }
    const unsupported = (condition, label, count = 1) => {
        if (condition) {
            for (let i = 0; i < count; i++) {
                addChannel(count > 1 ? `${label} ${i + 1}` : label, false, { kind: 'other' });
            }
            warn(T('notSupported', { label }));
        }
    };
    const has = (fn) => cfg.getGpio(0, fn) !== OFF;
    const spi = has(F.CLK) && has(F.CS) && has(F.MISO);
    unsupported(has(F.SI7021_SONOFF), 'Si7021 Sonoff');
    const pinTrig = cfg.getGpio(0, F.TRIG);
    const pinEcho = cfg.getGpio(0, F.ECHO);
    let ultrasonicChannel = null;
    if (isPhysical(pinTrig) && isPhysical(pinEcho)) {
        // Kanał w kolejności GG, w nowym GUI-Generic na pierwszym wolnym kanale od 81 (numer na końcu planu)
        ultrasonicChannel = addChannel('HC-SR04', false, { kind: 'us' });
        plan.ultrasonic = { trig: pinTrig, echo: pinEcho, depth: cfg.int('HC_SR04_MAX_SENSOR_READ') };
    }
    // Termopary: CLK i MISO wspólne (grupa 1), kanał na wpisie CS. GG tworzył oba czujniki na tych samych pinach,
    // nowy GUI-Generic ma jeden czujnik na pin CS — drugi nie jest przenoszony.
    let thermocouple = false;
    for (const [sensor, label, type] of [[SENSOR.MAX6675, 'MAX6675', SDG.MAX6675_CS],
        [SENSOR.MAX31855, 'MAX31855', SDG.MAX31855_CS]]) {
        if (!spi || cfg.elementInt('ACTIVE_SENSOR', sensor) === 0) {
            continue;
        }
        const pins = [F.CLK, F.CS, F.MISO].map((fn) => cfg.getGpio(0, fn));
        if (thermocouple || !pins.every(isPhysical)) {
            unsupported(true, label);
            continue;
        }
        const channel = addChannel(`${label} (GPIO${pins[1]})`, true, { kind: 'temp' });
        entry(pins[0], SDG.SPI_SCK);
        entry(pins[2], SDG.SPI_MISO);
        entry(pins[1], type, DEFAULT_GROUP, 0, channel.number);
        warn(T('thermocoupleWarn', { label }));
        thermocouple = true;
    }
    if (cfg.elementInt('ACTIVE_SENSOR_2', SENSOR2.CC1101) !== 0) {
        plan.uncertain.push(T('cc1101Uncertain'));
        warn(T('notSupported', { label: 'CC1101 (wM-Bus)' }));
    }
    unsupported(has(F.NTC_10K), 'NTC 10K');
    unsupported(has(F.MPX_5XXX), 'MPX5XXX', 2);
    // Odczyt analogowy: w nowym GUI-Generic numer w wierszu GPIO to numer wejścia ADC (adcCfg1); kalibracja GG
    // (min / max) była w pamięci stanu, nie w pliku .dat
    for (let nr = 0; nr < cfg.int('MAX_ANALOG_READING'); nr++) {
        const gpio = cfg.getGpio(nr, F.ANALOG_READING);
        if (gpio === OFF) {
            continue;
        }
        const channel = addChannel(`${T('analogReading', { nr: nr + 1 })} (GPIO${gpio})`, isPhysical(gpio),
            { kind: 'adc' });
        if (!channel.transferred) {
            warn(T('notSupported', { label: channel.label }));
            continue;
        }
        entry(gpio, SDG.ADC, nr + 1, 0, channel.number);
        warn(T('analogReadingWarn', { nr: nr + 1 }));
        if (cfg.variant.arch === 'esp32' && (gpio < ESP32_ADC1_FIRST || gpio > ESP32_ADC1_LAST)) {
            warn(T('analogReadingAdc1', { nr: nr + 1, gpio }));
        }
    }
    unsupported(has(F.VINDRIKTNING_IKEA), 'IKEA Vindriktning');
    unsupported(has(F.PMSX003_RX), 'PMSx003', 3);

    // 6. RGBW, liczniki impulsów, liczniki energii
    for (let nr = 0; nr < cfg.int('MAX_RGBW'); nr++) {
        const pins = [F.RGBW_RED, F.RGBW_GREEN, F.RGBW_BLUE, F.RGBW_BRIGHTNESS].map((fn) => cfg.getGpio(nr, fn));
        const rgb = pins[0] !== OFF && pins[1] !== OFF && pins[2] !== OFF;
        if (rgb || pins[3] !== OFF) {
            addChannel(`RGBW ${nr + 1}`, false, { kind: 'other' });
            warn(T('rgbwWarn', { nr: nr + 1 }));
            plan.uncertain.push(T('rgbwUncertain', { nr: nr + 1 }));
        }
    }
    // Liczniki impulsów: zbocze narastające (GG LEVEL) = flaga odwrócenia, podciąganie GG trzymał w polu MEMORY
    let impulseCounters = 0;
    for (let nr = 0; nr < cfg.int('MAX_IMPULSE_COUNTER'); nr++) {
        const gpio = cfg.getGpio(nr, F.IMPULSE_COUNTER);
        if (gpio === OFF) {
            continue;
        }
        const label = T('impulseCounter', { nr: nr + 1 });
        const valid = isPhysical(gpio) && (cfg.variant.arch !== 'esp8266' || gpio <= ESP8266_IMPULSE_COUNTER_MAX_GPIO);
        const channel = addChannel(`${label} (GPIO${gpio})`, valid, { kind: 'ic' });
        if (!valid) {
            warn(T('impulseCounterGpio', { label, gpio }));
            continue;
        }
        const flags = (cfg.gpioElement(gpio, E.LEVEL) ? CHANNEL_FLAG.INVERTED : 0)
            | (cfg.gpioElement(gpio, E.MEMORY) ? 0 : CHANNEL_FLAG.NO_PULLUP);
        entry(gpio, SDG.IMPULSE_COUNTER, DEFAULT_GROUP, 0, channel.number, flags);
        impulseCounters++;
        const pinLed = cfg.getGpio(nr, F.LED);
        if (isPhysical(pinLed) && !plan.entries.some((item) => item.gpio === pinLed)) {
            warn(T('impulseCounterLed', { label, gpio: pinLed }));
        }
    }
    if (impulseCounters > 0) {
        warn(T('impulseCounterWarn'));
        const debounce = cfg.value('IMPULSE_COUNTER_DEBOUNCE_TIMEOUT');
        if (debounce !== '' && toInt(debounce) !== IMPULSE_COUNTER_DEBOUNCE_MS) {
            warn(T('impulseCounterDebounce', { ms: toInt(debounce), sdg: IMPULSE_COUNTER_DEBOUNCE_MS }));
        }
    }
    const pinCf = cfg.getGpio(0, F.CF);
    const pinCf1 = cfg.getGpio(0, F.CF1);
    const pinSel = cfg.getGpio(0, F.SEL);
    if (isPhysical(pinCf) && isPhysical(pinCf1) && isPhysical(pinSel)) {
        const channel = addChannel('HLW8012', true, { kind: 'em' });
        entry(pinCf, SDG.POWER_CF, DEFAULT_GROUP, 0, channel.number);
        entry(pinCf1, SDG.POWER_CF1, DEFAULT_GROUP, 0, channel.number);
        entry(pinSel, SDG.POWER_SEL, DEFAULT_GROUP, 0, channel.number);
        warn(T('hlwWarn'));
    }
    const pzem = [1, 2, 3].map((nr) => [cfg.getGpio(nr, F.PZEM_RX), cfg.getGpio(nr, F.PZEM_TX)]);
    if (pzem[0][0] !== OFF && pzem[0][1] !== OFF) {
        const threePhase = pzem[1][1] !== OFF || pzem[2][1] !== OFF;
        if (threePhase) {
            addChannel(T('pzem3'), false, { kind: 'em' });
            warn(T('pzem3Warn'));
        } else {
            const channel = addChannel('PZEM v3', true, { kind: 'em' });
            entry(pzem[0][0], SDG.PZEM_RX, DEFAULT_GROUP, 0, channel.number);
            entry(pzem[0][1], SDG.PZEM_TX, DEFAULT_GROUP, 0, channel.number);
        }
    }
    const pinCse = cfg.getGpio(0, F.CSE7766_RX);
    if (isPhysical(pinCse)) {
        const channel = addChannel('CSE7766', true, { kind: 'em' });
        entry(pinCse, SDG.CSE7766_RX, DEFAULT_GROUP, 0, channel.number);
    }
    unsupported(has(F.SDM_RX) && has(F.SDM_TX), T('sdm'));

    // 7. Magistrala I2C i czujniki
    let oledButton = false;
    let ade = null;
    const pinSda = cfg.getGpio(0, F.SDA);
    const pinScl = cfg.getGpio(0, F.SCL);
    if (isPhysical(pinSda) && isPhysical(pinScl)) {
        entry(pinScl, SDG.I2C_SCL, I2C_BUS);
        entry(pinSda, SDG.I2C_SDA, I2C_BUS);
        const bmx = (sensor, label, type, measured) => {
            const address = cfg.elementInt('ACTIVE_SENSOR', sensor);
            if (!address) {
                return;
            }
            const count = address === 3 ? 2 : 1;
            for (let i = 0; i < count; i++) {
                const thermometer = addChannel(`${label} — ${measured}`, address === BMX280_ADDRESS_0X76 && i === 0,
                    { kind: 'i2c' });
                const pressure = addChannel(`${label} — ${T('pressure')}`, address === BMX280_ADDRESS_0X76 && i === 0,
                    { kind: 'i2c' });
                if (address === BMX280_ADDRESS_0X76 && i === 0) {
                    plan.i2cSensors.push({ type, enabled: 1, number: thermometer.number, pressureNumber: pressure.number });
                }
            }
            if (address !== BMX280_ADDRESS_0X76) {
                warn(T('bmxAddress', { label }));
            }
            const altitude = cfg.int('ALTITUDE_BMX280');
            if (altitude === 0) {
                return;
            }
            // ok. 0,12 hPa na metr w dolnej atmosferze
            const hpa = Math.round(altitude * 0.12);
            // nowy GG ma wysokość (bme_alt, -500…9000 m) tylko dla BME280, przenoszony jest czujnik pod 0x76
            const transferred = address === BMX280_ADDRESS_0X76 || address === 3;
            if (type === I2C_SENSOR.BME280 && transferred && altitude >= -500 && altitude <= 9000) {
                plan.bmeAltitude = altitude;
                warn(T('bmeAltitude', { label, altitude, hpa }));
            } else {
                warn(T('bmxAltitude', { label, altitude, hpa }));
            }
        };
        // BME280: kanał temperatury i wilgotności + ciśnienie; BMP280: temperatura + ciśnienie
        bmx(SENSOR.BME280, 'BME280', I2C_SENSOR.BME280, T('tempHum'));
        bmx(SENSOR.BMP280, 'BMP280', I2C_SENSOR.BMP280, T('temp'));
        // SHT3x: nowy GUI-Generic sam wykrywa adres 0x44 albo 0x45, ale obsługuje jeden czujnik — przy dwóch
        // (wartość 3 w GG) przenoszony jest pierwszy
        const sht = cfg.elementInt('ACTIVE_SENSOR', SENSOR.SHT3X);
        if (sht !== 0) {
            const count = sht === 3 ? 2 : 1;
            for (let i = 0; i < count; i++) {
                const channel = addChannel(count > 1 ? `SHT3x ${i + 1}` : 'SHT3x', i === 0, { kind: 'i2c' });
                if (i === 0) {
                    plan.i2cSensors.push({ type: I2C_SENSOR.SHT3X, enabled: 1, number: channel.number, pressureNumber: NO_CHANNEL });
                    warn(T('shtWarn'));
                }
            }
            if (count > 1) {
                warn(T('shtSecond'));
            }
        }
        unsupported(cfg.elementInt('ACTIVE_SENSOR', SENSOR.SI7021) !== 0, 'Si7021');
        unsupported(cfg.elementInt('ACTIVE_SENSOR', SENSOR.VL53L0X) !== 0, 'VL53L0X');
        unsupported(cfg.elementInt('ACTIVE_SENSOR', SENSOR.HDC1080) !== 0, 'HDC1080');
        if (cfg.elementInt('ACTIVE_SENSOR', SENSOR.BH1750) !== 0) {
            const channel = addChannel('BH1750', true, { kind: 'i2c' });
            plan.i2cSensors.push({ type: I2C_SENSOR.BH1750, enabled: 1, number: channel.number, pressureNumber: NO_CHANNEL });
        }
        unsupported(cfg.elementInt('ACTIVE_SENSOR', SENSOR.MAX44009) !== 0, 'MAX44009');
        // ADE7953: w GG jeden kanał (suma obu torów) w tym miejscu kolejności, w nowym GUI-Generic dwa kanały (tor A
        // i B) od numeru wpisu IRQ — numer toru B ustalany za ostatnim kanałem GG
        const pinAde = cfg.getGpio(0, F.ADE7953_IRQ);
        if (pinAde !== OFF) {
            const channel = addChannel(`ADE7953 — A (GPIO${pinAde})`, isPhysical(pinAde), { kind: 'em' });
            if (channel.transferred) {
                ade = { channel, gpio: pinAde };
            } else {
                warn(T('notSupported', { label: channel.label }));
            }
        }
        // MS5611 (temperatura + ciśnienie), AHTx0 i SPS30 (5 kanałów pyłów) powstają w GG w tej kolejności przed INA219
        if (cfg.elementInt('ACTIVE_SENSOR_2', SENSOR2.MS5611) !== 0) {
            addChannel(`MS5611 — ${T('temp')}`, false, { kind: 'other' });
            addChannel(`MS5611 — ${T('pressure')}`, false, { kind: 'other' });
            warn(T('notSupported', { label: 'MS5611' }));
        }
        const ahtAddress = cfg.elementInt('ACTIVE_SENSOR_2', SENSOR2.AHTX0);
        if (ahtAddress !== 0) {
            const count = ahtAddress === AHT_ADDRESS.BOTH ? 2 : 1;
            for (let i = 0; i < count; i++) {
                const ok = i === 0 && (ahtAddress === AHT_ADDRESS.X38 || ahtAddress === AHT_ADDRESS.BOTH);
                const channel = addChannel(count > 1 ? `AHTx0 ${i + 1}` : 'AHTx0', ok, { kind: 'i2c' });
                if (ok) {
                    plan.i2cSensors.push({ type: I2C_SENSOR.AHT10, enabled: 1, number: channel.number, pressureNumber: NO_CHANNEL });
                    warn(T('ahtWarn'));
                }
            }
            if (ahtAddress !== AHT_ADDRESS.X38) {
                warn(T('ahtAddress'));
            }
        }
        unsupported(cfg.elementInt('ACTIVE_SENSOR_2', SENSOR2.SPS30) !== 0, 'SPS30', 5);
        const inaAddress = cfg.elementInt('ACTIVE_SENSOR_2', SENSOR2.INA219);
        if (inaAddress !== 0) {
            const ok = inaAddress === INA219_ADDRESS;
            const channel = addChannel('INA219', ok, { kind: 'i2c' });
            if (ok) {
                plan.i2cSensors.push({ type: I2C_SENSOR.INA219, enabled: 1, number: channel.number, pressureNumber: NO_CHANNEL });
                warn(T('ina219Warn'));
            } else {
                warn(T('ina219Address', { address: '0x' + inaAddress.toString(16).toUpperCase() }));
            }
        }
        // OLED: w nowym GUI-Generic pozycja listy czujników I2C bez kanału (wymaga opcji OLED w firmware)
        const oledType = cfg.elementInt('ACTIVE_SENSOR', SENSOR.OLED);
        if (oledType !== 0) {
            plan.i2cSensors.push({ type: I2C_SENSOR.OLED, enabled: 1, number: NO_CHANNEL, pressureNumber: NO_CHANNEL });
            plan.oled = oledSettings(cfg, oledType);
            oledButton = true;
            warn(T('oledWarn'));
        }
        if (cfg.elementInt('ACTIVE_SENSOR', SENSOR.HD44780) !== 0) {
            warn(T('notSupported', { label: T('lcd') }));
        }
    }

    // 8. Kanały Action Trigger przycisków bez przekaźnika (na końcu, jak addButtonActionTrigger)
    for (let b = 0; b < maxButton; b++) {
        const pinButton = cfg.getGpio(b, F.BUTTON);
        if (pinButton !== OFF && !atActive.has(b) && actionTrigger) {
            const item = buttonEntry(b, pinButton, 0, BUTTON_FUNCTION.LEGACY);
            buttonAt(b, item, T('button', { b: b + 1 }));
        } else if (pinButton !== OFF && !actionTrigger && !plan.entries.some((item) => item.gpio === pinButton)) {
            const item = buttonEntry(b, pinButton, 0, BUTTON_FUNCTION.LEGACY);
            if (item) {
                pendingButtons.push({ item, label: T('button', { b: b + 1 }) });
            }
        }
    }

    // ADE7953: tor B musi mieć kolejny numer — wolny tylko wtedy, gdy licznik był ostatnim kanałem GG; inaczej oba
    // tory na pierwszych numerach za kanałami GG
    if (ade) {
        if (next !== ade.channel.number + 1) {
            ade.channel.movedTo = next++;
        }
        const number = ade.channel.movedTo ?? ade.channel.number;
        addChannel('ADE7953 — B', true, { kind: 'em', added: true });
        entry(ade.gpio, SDG.ADE7953_IRQ, ADE7953_MODEL, 0, number);
        warn(T('ade7953Warn', { a: number, b: number + 1 }));
        if (ade.channel.movedTo !== undefined) {
            warn(T('ade7953Moved', { number: ade.channel.number }));
        }
    }

    // GG bez Action Trigger: SuplaDeviceGUI i tak tworzy kanał dla każdego przycisku — numery za ostatnim kanałem GG
    for (const { item, label } of pendingButtons) {
        const channel = addChannel(label, true, { kind: 'at', added: true });
        item.number = channel.number;
    }

    // Przycisk OLED: w GG 2.x–4.x to GPIO przycisku konfiguracji (włącza ekran i przełącza na następny) — w nowym
    // GUI-Generic przycisk z funkcją panelu PLUS (włącza ekran, następny ekran); tryb konfiguracji zostaje na nim.
    // W GG 5.x przycisk OLED to jeden z przycisków kanałów (KEY_NUMBER_BUTTON_ADDITIONAL) — tylko uwaga.
    const cfgGpio = rangeGpio(cfg).find((gpio) => cfg.gpioElement(gpio, E.CFG) === 1);
    let oledButtonGpio = null;
    if (oledButton && legacy && cfgGpio !== undefined && cfg.gpioElement(cfgGpio, E.FUNCTION) !== F.BUTTON) {
        oledButtonGpio = cfgGpio;
        const item = { gpio: cfgGpio, type: SDG.BUTTON, group: DEFAULT_GROUP,
            buttonType: BUTTON_TYPE.MONOSTABLE | (BUTTON_FUNCTION.PANEL_PLUS << BUTTON_FUNCTION_SHIFT), number: null };
        plan.entries.push(item);
        // Nowy GUI-Generic tworzy kanał Action Trigger dla każdego przycisku — numer za ostatnim kanałem GG
        item.number = addChannel(T('oledButton', { gpio: cfgGpio }), true, { kind: 'at', added: true }).number;
    } else if (oledButton && !legacy) {
        warn(T('oledButtonWarn'));
    }

    // Dioda i przycisk trybu konfiguracji (GG używa pierwszego GPIO z diodą konfiguracji)
    let statusLed = false;
    for (const gpio of rangeGpio(cfg)) {
        const fn = cfg.gpioElement(gpio, E.FUNCTION);
        if (!statusLed && (fn === F.CFG_LED || (fn === F.OFF && cfg.gpioElement(gpio, E.CFG_LED) === 1))) {
            entry(gpio, SDG.STATUS_LED | (cfg.level(gpio) ? 0 : SDG.FLAG_INVERTED));
            statusLed = true;
        }
        if (cfg.gpioElement(gpio, E.CFG) === 1 && fn !== F.BUTTON && gpio !== oledButtonGpio) {
            warn(T('cfgButtonWarn', { gpio }));
        }
    }

    if (ultrasonicChannel) {
        ultrasonicSensor(plan, ultrasonicChannel, entry, warn);
    }

    checkLimits(cfg, plan);
    return plan;
}

/**
 * HC-SR04: w GG kanał czujnika odległości (metry), z ustawioną głębokością D odczyt D − odległość. Nowy GUI-Generic
 * ma kanał pomiaru ogólnego w cm — zawsze tryb odległości z zakresem do D, uwaga o głębokości.
 */
function ultrasonicSensor(plan, channel, entry, warn) {
    const used = new Set(plan.channels.flatMap((item) => [item.number, item.movedTo]));
    let number = ULTRASONIC_CHANNELS.first;
    while (number < ULTRASONIC_CHANNELS.end && used.has(number)) {
        number++;
    }
    if (number >= ULTRASONIC_CHANNELS.end) {
        plan.ultrasonic = null;
        warn(T('ultrasonicNoSlot'));
        return;
    }
    const { trig, echo, depth } = plan.ultrasonic;
    channel.movedTo = number;
    entry(trig, SDG.ULTRASONIC_TRIG, DEFAULT_GROUP, 0, number);
    entry(echo, SDG.ULTRASONIC_ECHO);
    plan.ultrasonic.maxDistance = depth > ULTRASONIC_DEFAULT.minDistance / 100
        ? Math.min(depth * 100, ULTRASONIC_DEFAULT.maxDistance) : ULTRASONIC_DEFAULT.maxDistance;
    warn(T('ultrasonicMoved', { number }));
    if (depth > 0) {
        warn(T('ultrasonicDepth', { depth }));
    }
}

/** Reakcja po restarcie z GG; wartości spoza enum GG pomijał (stan domyślny supla-device — wyłączony). */
function startupState(memory) {
    if (memory === MEMORY_RESTORE) {
        return STARTUP.RESTORE;
    }
    return memory === MEMORY_ON ? STARTUP.ON : STARTUP.OFF;
}

/** Indeks przekaźnika wirtualnego dla numeru kanału GG; null — numer poza pulami nowego GUI-Generic. */
function virtualRelayIndex(number) {
    let offset = 0;
    for (const { first, count } of VIRTUAL_RELAY_POOLS) {
        if (number >= first && number < first + count) {
            return offset + number - first;
        }
        offset += count;
    }
    return null;
}

/** Reakcja przekaźnika wirtualnego po restarcie z GG (KEY_VIRTUAL_RELAY_MEMORY) w kodowaniu OutputStartup. */
function virtualStartup(memory) {
    if (memory === MEMORY_RESTORE) {
        return VIRTUAL_STARTUP.RESTORE;
    }
    return memory === MEMORY_ON ? VIRTUAL_STARTUP.ON : VIRTUAL_STARTUP.OFF;
}

/**
 * Ustawienia OLED (nowy GUI-Generic przejął obsługę ze starego): typ wyświetlacza o tych samych wartościach,
 * KEY_OLED_BACK_LIGHT_TIME i KEY_OLED_ANIMATION w sekundach, nazwy ekranów z KEY_NAME_SENSOR według numeru ramki.
 * Jasność: GG z czasem podświetlenia świeci pełną jasnością i po czasie przygasza do KEY_OLED_BACK_LIGHT (%),
 * bez czasu podświetlenia świeci stale z KEY_OLED_BACK_LIGHT (%). Nowy GUI-Generic ma jedną jasność 0–255
 * i po czasie podświetlenia wygasza ekran.
 */
function oledSettings(cfg, type) {
    const seconds = (name, fallback) => (cfg.value(name) === '' ? fallback : cfg.int(name));
    const backlightTime = Math.min(65535, seconds('OLED_BACK_LIGHT_TIME', OLED_DEFAULT.backlightTime));
    const level = Math.min(100, seconds('OLED_BACK_LIGHT', GG_OLED_BACK_LIGHT));
    return {
        type: type >= 1 && type <= 3 ? type : OLED_DEFAULT.type,
        brightness: backlightTime !== 0 ? 255 : Math.floor((level / 100) * 255),
        backlightTime,
        screenTime: Math.min(65535, seconds('OLED_ANIMATION', OLED_DEFAULT.screenTime)),
        texts: Array.from({ length: OLED_MAX_FRAMES }, (_, frame) => cfg.element('NAME_SENSOR', frame)),
    };
}

/**
 * Czujniki direct links GG: ścieżka „xx/xxxxxxxxx/read” odczytywana z serwera Supla urządzenia (https, port
 * z „host:port”) co 60 s. Typ 0 albo brak pola: stara opcja odczytu temperatury (kanał zawsze) — przy opcji
 * „odczyt wartości kanału” GG nie tworzy wtedy kanału, więc numeracja jest niepewna.
 * Linki przekaźników (wywołanie przy włączeniu / wyłączeniu) nie mają odpowiednika — tylko uwaga.
 */
function directLinkSensors(cfg, plan, addChannel, warn) {
    for (let nr = 0; nr < cfg.int('MAX_RELAY'); nr++) {
        if (PRINTABLE.test(cfg.element('DIRECT_LINKS_ON', nr)) || PRINTABLE.test(cfg.element('DIRECT_LINKS_OFF', nr))) {
            warn(T('directLinksRelay', { nr: nr + 1 }));
        }
    }
    const server = cfg.value('SUPLA_SERVER');
    const colon = server.indexOf(':');
    const host = colon < 0 ? server : server.slice(0, colon);
    const port = colon < 0 ? 0 : toInt(server.slice(colon + 1));
    const slots = SDG_LIMITS[cfg.variant.arch].directLinks;
    let moved = 0;
    let untyped = false;
    for (let nr = 0; nr < cfg.int('MAX_DIRECT_LINKS_SENSOR'); nr++) {
        const path = cfg.element('DIRECT_LINKS_SENSOR', nr).trim().replace(/^\/+/, '').replace(/^direct\//, '');
        if (!PRINTABLE.test(path)) {
            continue;
        }
        const ggType = cfg.elementInt('DIRECT_LINKS_TYPE', nr);
        untyped ||= ggType === 0;
        const type = ggType === 0 ? DL_TEMPERATURE : DL_TYPE[ggType];
        const label = `Direct links ${nr + 1}`;
        const url = `https://${host}${port > 0 ? ':' + port : ''}/direct/${path}`;
        if (type === undefined) {
            addChannel(label, false, { kind: 'other' });
            warn(T('directLinksType', { nr: nr + 1 }));
        } else if (!directLinkUrlValid(url)) {
            addChannel(label, false, { kind: 'other' });
            warn(T('directLinksUrl', { nr: nr + 1 }));
        } else if (moved >= slots) {
            addChannel(label, false, { kind: 'other' });
            warn(T('directLinksNoSlot', { nr: nr + 1, slots, arch: cfg.variant.arch.toUpperCase() }));
        } else {
            const channel = addChannel(label, false, { kind: 'dl', movedTo: DL_FIRST_CHANNEL + moved });
            plan.directLinks.push({ slot: moved, url, type, interval: DL_INTERVAL, number: channel.movedTo });
            moved++;
        }
    }
    if (untyped) {
        plan.uncertain.push(T('directLinksUncertain'));
    }
    if (moved > 0) {
        warn(T('directLinksMoved', { first: DL_FIRST_CHANNEL }));
    }
}

/** Adres przyjmowany przez nowy GUI-Generic (DirectLinks::parseAddress): http(s)://host[:port]/direct/…, bez spacji. */
function directLinkUrlValid(url) {
    const match = /^https?:\/\/([A-Za-z0-9.-]+)(?::(\d{1,5}))?(\/direct\/[\x21-\x7e]+)$/.exec(url);
    if (!match || match[3].includes('#') || (match[2] !== undefined && (toInt(match[2]) < 1 || toInt(match[2]) > 65535))) {
        return false;
    }
    let path = match[3];
    const read = path.indexOf('/read?format=json');
    if (read >= 0) {
        if (read + 17 !== path.length) {
            return false;
        }
        path = path.slice(0, read);
    } else if (path.includes('?')) {
        return false;
    } else if (path.endsWith('/read')) {
        path = path.slice(0, -5);
    }
    return path.length > 8 && path.length + 17 < DL_URL_SIZE && match[1].length < 64;
}

/**
 * Opcje buildera, bez których nowy GUI-Generic nie utworzy przeniesionych kanałów (warunki #ifdef w
 * src/src/device/channel_manager.cpp). Wpisy bez osobnej opcji (dioda statusu, SPI, SDA/SCL) nie mają pozycji.
 */
const ENTRY_OPTIONS = new Map([
    [SDG.RELAY, 'SUPLA_RELAY'], [SDG.LED, 'SUPLA_RELAY'], [SDG.BUTTON, 'SUPLA_BUTTON'],
    [SDG.ROLLER_SHUTTER_MOTOR_UP, 'SUPLA_ROLLERSHUTTER'], [SDG.ROLLER_SHUTTER_MOTOR_DOWN, 'SUPLA_ROLLERSHUTTER'],
    [SDG.BINARY_SENSOR, 'SUPLA_LIMIT_SWITCH'], [SDG.DS18X20, 'SUPLA_DS18B20'], [SDG.DHT22, 'SUPLA_DHT22'],
    [SDG.ULTRASONIC_TRIG, 'SUPLA_ULTRASONIC'], [SDG.MAX6675_CS, 'SUPLA_THERMOCOUPLE'],
    [SDG.MAX31855_CS, 'SUPLA_THERMOCOUPLE'], [SDG.ADC, 'SUPLA_ADC'], [SDG.IMPULSE_COUNTER, 'SUPLA_IMPULSE_COUNTER'],
    [SDG.POWER_CF, 'SUPLA_HLW8012'], [SDG.PZEM_RX, 'SUPLA_PZEM'], [SDG.CSE7766_RX, 'SUPLA_CSE7766'],
    [SDG.ADE7953_IRQ, 'SUPLA_ADE7953'],
]);
const I2C_OPTIONS = new Map([
    [I2C_SENSOR.BMP280, 'SUPLA_BMP280'], [I2C_SENSOR.BME280, 'SUPLA_BME280'], [I2C_SENSOR.SHT3X, 'SUPLA_SHT3X'],
    [I2C_SENSOR.AHT10, 'SUPLA_AHT10'], [I2C_SENSOR.BH1750, 'SUPLA_BH1750'], [I2C_SENSOR.INA219, 'SUPLA_INA219'],
    [I2C_SENSOR.OLED, 'SUPLA_OLED'],
]);

/** Opcje do zaznaczenia przy budowie nowego GUI-Generic: kopia zapasowa (przywracanie pliku .tar) i funkcje z planu. */
export function requiredOptions(plan) {
    const options = new Set(['SUPLA_BACKUP']);
    for (const item of plan.entries) {
        // Typ bez flag — tak samo jak przy wczytywaniu starego wpisu w nowym GUI-Generic
        const type = item.flags === undefined && item.type < CHANNEL_EXTENDED_TYPE_MIN ? item.type & CHANNEL_TYPE_MASK
            : item.type;
        if (ENTRY_OPTIONS.has(type)) {
            options.add(ENTRY_OPTIONS.get(type));
        }
    }
    for (const sensor of plan.i2cSensors) {
        if (I2C_OPTIONS.has(sensor.type)) {
            options.add(I2C_OPTIONS.get(sensor.type));
        }
    }
    if (plan.virtualRelays.length > 0) {
        options.add('SUPLA_VIRTUAL_RELAY');
    }
    if (plan.directLinks.length > 0) {
        options.add('SUPLA_DIRECT_LINKS');
    }
    return [...options];
}

/** Blob dl<slot>_v1: char url[256], u16 interval, u8 type, u8 enabled. */
export function writeDirectLink(link) {
    const out = new Uint8Array(DL_URL_SIZE + 4);
    out.set(encoder.encode(link.url).subarray(0, DL_URL_SIZE - 1));
    new DataView(out.buffer).setUint16(DL_URL_SIZE, link.interval, true);
    out[DL_URL_SIZE + 2] = link.type;
    out[DL_URL_SIZE + 3] = 1;
    return out;
}

/** Adres DS18B20 zapisany przez GG: 16 znaków szesnastkowych, bajty w kolejności adresu urządzenia. */
function parseDsAddress(text) {
    if (!/^[0-9A-Fa-f]{16}$/.test(text)) {
        return null;
    }
    const address = Uint8Array.from({ length: 8 }, (_, i) => parseInt(text.slice(i * 2, i * 2 + 2), 16));
    return address.some((byte) => byte !== 0) ? address : null;
}

function rangeGpio(cfg) {
    return Array.from({ length: cfg.variant.maxGpio + 1 }, (_, gpio) => gpio);
}

function checkLimits(cfg, plan) {
    const limits = SDG_LIMITS[cfg.variant.arch];
    if (plan.entries.length > limits.channels) {
        throw new ConversionError(T('tooManyEntries', {
            count: plan.entries.length, limit: limits.channels, arch: cfg.variant.arch.toUpperCase(),
        }));
    }
    if (plan.i2cSensors.length > limits.i2c) {
        throw new ConversionError(T('tooManyI2c'));
    }
    if (plan.entries.some((item) => item.group > MAX_CONTROL_GROUPS)) {
        throw new ConversionError(T('tooManyRelays', { max: MAX_CONTROL_GROUPS }));
    }
    if (plan.channels.some((channel) => channel.number > 255)) {
        throw new ConversionError(T('tooManyChannels'));
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Pliki SuplaDeviceGUI
// ---------------------------------------------------------------------------------------------------------------------

const encoder = new TextEncoder();
const KV_KEY_SIZE = 15;
export const KV_TYPE = { UINT8: 1, INT8: 2, UINT32: 3, INT32: 4, BLOB: 5, STRING: 6 };

/** Serializacja KeyValue z supla-device (KeyValueElement::serialize). */
export function writeKeyValue(records) {
    const blocks = records.map(({ key, type, value }) => {
        let data;
        let size;
        if (type === KV_TYPE.STRING) {
            const bytes = value instanceof Uint8Array ? value : encoder.encode(value);
            data = new Uint8Array(bytes.length + 1);
            data.set(bytes);
            size = data.length;
        } else if (type === KV_TYPE.BLOB) {
            data = value;
            size = data.length;
        } else if (type === KV_TYPE.INT32 || type === KV_TYPE.UINT32) {
            data = new Uint8Array(4);
            new DataView(data.buffer).setUint32(0, value >>> 0, true);
            size = 0;
        } else {
            data = new Uint8Array([value & 0xff]);
            size = 0;
        }
        const block = new Uint8Array(KV_KEY_SIZE + 3 + data.length);
        const keyBytes = encoder.encode(key);
        if (keyBytes.length > KV_KEY_SIZE) {
            throw new ConversionError(T('keyTooLong', { key }));
        }
        block.set(keyBytes);
        block[KV_KEY_SIZE] = type;
        new DataView(block.buffer).setUint16(KV_KEY_SIZE + 1, size, true);
        block.set(data, KV_KEY_SIZE + 3);
        return block;
    });
    return concat(blocks);
}

/**
 * Blob ConfigData (src/src/device/device_config.h), packed. Wpis 5-bajtowy (flagi w typie) czyta każda wersja nowego
 * GUI-Generic; 6-bajtowy (osobny bajt flag, od NX26.11.19.2) tylko wtedy, gdy jakiś wpis go wymaga (pole flags).
 */
export function writeChannelConfig(plan, arch) {
    const limits = SDG_LIMITS[arch];
    const extended = plan.entries.some((item) => item.flags !== undefined);
    const entrySize = extended ? 6 : 5;
    const out = new Uint8Array(1 + limits.channels * entrySize + 1 + limits.i2c * 4);
    out[0] = plan.entries.length;
    for (let i = 0; i < limits.channels; i++) {
        const item = plan.entries[i];
        const offset = 1 + i * entrySize;
        if (item) {
            let type = item.type;
            let flags = item.flags;
            if (extended && flags === undefined) {
                // Ta sama zamiana co przy wczytywaniu starego wpisu w nowym GUI-Generic
                flags = type < CHANNEL_EXTENDED_TYPE_MIN ? type >> 6 : 0;
                type = type < CHANNEL_EXTENDED_TYPE_MIN ? type & CHANNEL_TYPE_MASK : type;
            }
            out[offset] = item.gpio & 0xff;
            out[offset + 1] = type;
            out[offset + 2] = item.group;
            out[offset + 3] = item.buttonType;
            out[offset + 4] = item.number ?? NO_CHANNEL;
            if (extended) {
                out[offset + 5] = flags;
            }
        } else {
            out[offset] = 0xff;
        }
    }
    const i2cOffset = 1 + limits.channels * entrySize;
    out[i2cOffset] = plan.i2cSensors.length;
    plan.i2cSensors.forEach((sensor, i) => {
        const offset = i2cOffset + 1 + i * 4;
        out[offset] = sensor.type;
        out[offset + 1] = sensor.enabled;
        out[offset + 2] = sensor.number;
        out[offset + 3] = sensor.pressureNumber;
    });
    return out;
}

/** Blob oledConfig, packed: u8 type, u8 brightness, u16 backlightTime, u16 screenTime, char text[8][32]. */
export function writeOledConfig(oled) {
    const out = new Uint8Array(6 + OLED_MAX_FRAMES * OLED_TEXT_SIZE);
    const view = new DataView(out.buffer);
    out[0] = oled.type;
    out[1] = oled.brightness;
    view.setUint16(2, oled.backlightTime, true);
    view.setUint16(4, oled.screenTime, true);
    oled.texts.forEach((text, frame) => {
        out.set(encoder.encode(text).subarray(0, OLED_TEXT_SIZE - 1), 6 + frame * OLED_TEXT_SIZE);
    });
    return out;
}

/** Czujniki DS18B20 z adresami z GG — klucze <subDeviceId>_ds_sensor, blob DsSensorConfig {channelNumber, address[8]}. */
export function dsSensorRecords(plan) {
    return plan.dsSensors.map(({ subDeviceId, number, address }) => {
        const value = new Uint8Array(9);
        value[0] = number;
        value.set(address, 1);
        return { key: `${subDeviceId}_ds_sensor`, type: KV_TYPE.BLOB, value };
    });
}

/** Przekaźniki wirtualne — blob vRelay1 w supla-dev.cfg (bez rekordu, gdy ich nie ma). */
export function virtualRelayRecords(plan) {
    if (plan.virtualRelays.length === 0) {
        return [];
    }
    const value = Uint8Array.from(plan.virtualRelays, ({ index, startup }) => index | (startup << VIRTUAL_STARTUP_SHIFT));
    return [{ key: 'vRelay1', type: KV_TYPE.BLOB, value }];
}

/** Wysokość n.p.m. BME280 — int32 bme_alt w supla-dev.cfg (wspólna dla wszystkich BME280). */
export function bmeAltitudeRecords(plan) {
    return plan.bmeAltitude === null ? [] : [{ key: 'bme_alt', type: KV_TYPE.INT32, value: plan.bmeAltitude }];
}

/** Czujnik ultradźwiękowy — blob us_v4 w supla-dev.cfg: włączony, HC-SR04, tryb odległości. */
export function ultrasonicRecords(plan) {
    if (!plan.ultrasonic) {
        return [];
    }
    const value = new Uint8Array(9);
    const view = new DataView(value.buffer);
    value[0] = 1;
    view.setUint16(3, ULTRASONIC_DEFAULT.minDistance, true);
    view.setUint16(5, plan.ultrasonic.maxDistance, true);
    view.setUint16(7, ULTRASONIC_DEFAULT.intervalMs, true);
    return [{ key: 'us_v4', type: KV_TYPE.BLOB, value }];
}

/** Ustawienia ogólne (supla-dev.cfg). */
export function settingsRecords(cfg) {
    const records = [];
    const string = (key, name) => {
        const raw = cfg.raw(name);
        if (raw.length > 0) {
            records.push({ key, type: KV_TYPE.STRING, value: raw });
        }
    };
    string('wifissid', 'WIFI_SSID');
    string('wifipasswd', 'WIFI_PASS');
    const server = cfg.value('SUPLA_SERVER');
    const colon = server.indexOf(':');
    if (server !== '') {
        records.push({ key: 'suplaserver', type: KV_TYPE.STRING, value: colon < 0 ? server : server.slice(0, colon) });
    }
    if (colon >= 0 && toInt(server.slice(colon + 1)) > 0) {
        records.push({ key: 'suplaport', type: KV_TYPE.INT32, value: toInt(server.slice(colon + 1)) });
    }
    string('email', 'SUPLA_EMAIL');
    records.push({ key: 'guid', type: KV_TYPE.BLOB, value: cfg.key16('GUID') });
    records.push({ key: 'authkey', type: KV_TYPE.BLOB, value: cfg.key16('AUTHKEY') });
    string('devicename', 'HOST_NAME');
    string('auth_user', 'LOGIN');
    string('auth_pass', 'LOGIN_PASS');
    return records;
}

/** Archiwum ustar zgodne z BackupRestore::restoreArchive (SuplaDeviceGUI). */
export function writeTar(files) {
    const blocks = [];
    for (const [name, data] of files) {
        const header = new Uint8Array(512);
        const put = (offset, length, text) => header.set(encoder.encode(text).subarray(0, length), offset);
        put(0, 100, name);
        put(100, 8, '0000600');
        put(124, 12, data.length.toString(8).padStart(11, '0'));
        put(136, 12, '00000000000');
        header[156] = '0'.charCodeAt(0);
        put(257, 6, 'ustar');
        put(263, 2, '00');
        header.fill(0x20, 148, 156);
        const sum = header.reduce((total, byte) => total + byte, 0);
        put(148, 8, sum.toString(8).padStart(7, '0'));
        header[155] = 0;
        blocks.push(header, data, new Uint8Array((512 - (data.length % 512)) % 512));
    }
    blocks.push(new Uint8Array(1024));
    return concat(blocks);
}

function concat(parts) {
    const out = new Uint8Array(parts.reduce((sum, part) => sum + part.length, 0));
    let offset = 0;
    for (const part of parts) {
        out.set(part, offset);
        offset += part.length;
    }
    return out;
}

/** Podsumowanie danych dostępowych do wyświetlenia (hasła tylko jako informacja, czy są ustawione). */
export function summary(cfg) {
    const hex = (bytes) => Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0').toUpperCase()).join('');
    return {
        arch: cfg.variant.arch,
        hostName: cfg.value('HOST_NAME'),
        ssid: cfg.value('WIFI_SSID'),
        wifiPassword: cfg.raw('WIFI_PASS').length > 0,
        server: cfg.value('SUPLA_SERVER'),
        email: cfg.value('SUPLA_EMAIL'),
        guid: hex(cfg.key16('GUID')),
        authkey: cfg.raw('AUTHKEY').length > 0 || cfg.key16('AUTHKEY').some((byte) => byte !== 0),
        login: cfg.value('LOGIN'),
        loginPassword: cfg.raw('LOGIN_PASS').length > 0,
        ssl: cfg.value('ENABLE_SSL') !== '0',
        credentialsOnly: Boolean(cfg.variant.credentialsOnly),
        generation: cfg.variant.generation ?? null,
        actionTrigger: defaultActionTrigger(cfg),
    };
}

// ---------------------------------------------------------------------------------------------------------------------
// Zgłoszenia problemów: plik bez danych wrażliwych
// ---------------------------------------------------------------------------------------------------------------------

/** Zastępcze dane dostępowe w pliku zgłoszenia — ten sam układ, konwerter dalej działa. */
export const ANONYMOUS = {
    guid: Uint8Array.from({ length: 16 }, (_, i) => 0xA0 + i),
    authkey: Uint8Array.from({ length: 16 }, (_, i) => 0xB0 + i),
    hostName: 'GUI-Generic',
    server: 'svr0.supla.org',
};

/** Pola z danymi prywatnymi poza początkiem pliku (tokeny, linki z kluczami, adresy MAC, klucze wM-Bus). */
const PRIVATE_FIELDS = ['PUSHOVER_TOKEN', 'PUSHOVER_USER', 'PUSHOVER_MASSAGE', 'DIRECT_LINKS_ON', 'DIRECT_LINKS_OFF',
    'DIRECT_LINKS_SENSOR', 'WAKE_ON_LAN_MAC', 'WMBUS_SENSOR_ID', 'WMBUS_SENSOR_KEY'];

/** Wartości, które zostają w pliku o nierozpoznanym układzie: liczba do 6 znaków albo adres DS18B20. */
const SAFE_VALUE = /^(?:[-+]?[0-9.]{1,6}|28[0-9A-F]{14})$/;

/**
 * Zamienia na „x” wartości (rozdzielone zerem albo przecinkiem) od podanego miejsca, oprócz SAFE_VALUE. Długości zostają,
 * żeby dało się ustalić układ pliku. To samo robi serwer (FeedbackSanitizer::maskUnknown).
 */
function maskUnknown(bytes, from) {
    const separator = (byte) => byte === 0 || byte === 0x2C;
    let start = from;
    while (start < bytes.length) {
        let end = start;
        while (end < bytes.length && !separator(bytes[end])) {
            end++;
        }
        if (end > start && !SAFE_VALUE.test(String.fromCharCode(...bytes.subarray(start, end)))) {
            bytes.fill(0x78, start, end);
        }
        start = end + 1;
    }
}

/**
 * Kopia pliku .dat do zgłoszenia problemu: ten sam rozmiar i układ, bez danych dostępowych (początek pliku, wspólny
 * dla wszystkich wersji GG) oraz bez tokenów, linków, adresów MAC i kluczy wM-Bus. Przy nierozpoznanym układzie nie
 * wiadomo, gdzie są te pola, więc maskowane jest wszystko poza krótkimi liczbami i adresami DS18B20 (maskUnknown).
 */
export function anonymizeDat(input) {
    // Zawsze nowa tablica Uint8Array (także dla Buffer z Node i ArrayBuffer z przeglądarki)
    const bytes = new Uint8Array(input instanceof ArrayBuffer ? input.slice(0) : input);
    const clear = (offset, length, value = new Uint8Array(0)) => {
        if (offset + length + 1 > bytes.length) {
            return;
        }
        bytes.fill(0, offset, offset + length + 1);
        bytes.set(value.subarray(0, length), offset);
    };
    const variant = detectVariant(bytes);
    const layout = ggLayout(variant ?? { maxGpio: 17 });
    const count = variant ? (variant.fieldCount ?? layout.length) : CREDENTIAL_FIELDS;
    const replacement = {
        GUID: ANONYMOUS.guid,
        AUTHKEY: ANONYMOUS.authkey,
        HOST_NAME: encoder.encode(ANONYMOUS.hostName),
        SUPLA_SERVER: encoder.encode(ANONYMOUS.server),
    };
    let offset = 0;
    layout.forEach(([name, length], index) => {
        if (index < count && (index < CREDENTIAL_FIELDS || PRIVATE_FIELDS.includes(name))) {
            clear(offset, length, replacement[name]);
        }
        offset += length + 1;
    });
    if (!variant) {
        maskUnknown(bytes, layoutSize(layout.slice(0, CREDENTIAL_FIELDS)));
    }
    return bytes;
}

/** Pełna konwersja: .dat → { summary, plan, tar }. */
export function convert(input, options = {}) {
    const cfg = parseDat(input);
    if (cfg.key16('GUID').every((byte) => byte === 0)) {
        throw new ConversionError(T('noGuid'));
    }
    const plan = planChannels(cfg, options);
    if (!cfg.variant.credentialsOnly && !summary(cfg).ssl) {
        plan.warnings.push(T('sslWarn'));
    }
    const files = [['supla-dev.cfg', writeKeyValue([...settingsRecords(cfg), ...dsSensorRecords(plan),
        ...virtualRelayRecords(plan), ...ultrasonicRecords(plan), ...bmeAltitudeRecords(plan)])]];
    if (!cfg.variant.credentialsOnly) {
        files.push(['supla/cfg', writeChannelConfig(plan, cfg.variant.arch)]);
        if (plan.oled) {
            // Blob ≥ 32 B — LittleFsConfig trzyma go w osobnym pliku supla/<klucz>
            files.push(['supla/oledConfig', writeOledConfig(plan.oled)]);
        }
        for (const link of plan.directLinks) {
            files.push([`supla/dl${link.slot}_v1`, writeDirectLink(link)]);
        }
    }
    const tar = writeTar(files);
    return { summary: summary(cfg), plan, tar };
}
