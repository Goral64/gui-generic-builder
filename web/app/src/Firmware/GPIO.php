<?php

namespace App\Firmware;

use arduino_cli\EnumCpp;
use arduino_cli\GpioRules;

use function array_search;
use function in_array;

/**
 * @author Goral64
 */
class GPIO
{
    public const NAME = [ //@formatter:off
        CPU::ESP8266 => ["00", "01", "02", "03", "04", "05", "09", "10", "12", "13", "14", "15", "16", "A0"],
        CPU::ESP8285 => ["00", "01", "02", "03", "04", "05", "09", "10", "12", "13", "14", "15", "16", "A0"],
        CPU::ESP32   => ["00", "01", "02", "03", "04", "05", "09", "10", "12", "13", "14", "15", "16", "17",
            "18", "19", "20", "21", "22", "23", "24", "25", "26", "27", "06", "07", "08", "11",
            "32", "33", "34", "35", "36", "37", "38", "39",],
        // Pozycja szablonu → GPIO jak w Tasmocie i SuplaDeviceGUI: C3/C5/C6 po kolei, S2/S3 0–21, potem od 33
        CPU::ESP32C3 => ["00", "01", "02", "03", "04", "05", "06", "07", "08", "09", "10", "11", "12", "13",
            "14", "15", "16", "17", "18", "19", "20", "21",],
        CPU::ESP32C5 => ["00", "01", "02", "03", "04", "05", "06", "07", "08", "09", "10", "11", "12", "13",
            "14", "15", "16", "17", "18", "19", "20", "21", "22", "23", "24", "25", "26", "27",
            "28",],
        CPU::ESP32C6 => ["00", "01", "02", "03", "04", "05", "06", "07", "08", "09", "10", "11", "12", "13",
            "14", "15", "16", "17", "18", "19", "20", "21", "22", "23", "24", "25", "26", "27",
            "28", "29", "30",],
        // CPU::ESP32H2 => [];
        CPU::ESP32S2 => ["00", "01", "02", "03", "04", "05", "06", "07", "08", "09", "10", "11", "12", "13",
            "14", "15", "16", "17", "18", "19", "20", "21", "33", "34", "35", "36", "37", "38",
            "39", "40", "41", "42", "43", "44", "45", "46",],
        CPU::ESP32S3 => ["00", "01", "02", "03", "04", "05", "06", "07", "08", "09", "10", "11", "12", "13",
            "14", "15", "16", "17", "18", "19", "20", "21", "33", "34", "35", "36", "37", "38",
            "39", "40", "41", "42", "43", "44", "45", "46", "47", "48",],
    ];
    // Funkcja szablonu „ADC Pin” (SUPLA_ADC) — kod własny SuplaDeviceGUI, na ESP8266 tylko A0, na ESP32 piny ADC1
    public const ADC_PIN = 12000;
    // Pola szablonu bez funkcji (None, User) — nie wymagają opisu w builder.yaml
    public const EMPTY_FUNCTIONS = ["NewNone", "NewUsers"];
    // BL0942 Rx: kod zależny od układu (w SuplaDeviceGUI #ifdef ARDUINO_ARCH_ESP8266), obsługiwane 8 kolejnych kodów
    public const BL0942_RX = [CPU::ESP8266 => 7520, CPU::ESP8285 => 7520];
    public const BL0942_RX_ESP32 = 8160;
    public const BL0942_RX_COUNT = 8;
    public const A0 = [
        JsonBoard::FORMAT_OLD => [
            0 => "None",
            1 => "Analog",
            2 => "Temperature",
            3 => "Light",
            4 => "Button",
            5 => "Buttoni",
            6 => "Range",
            7 => "CT Power",
            8 => "Joystick",
            15 => "User",
        ],
        JsonBoard::FORMAT_NEW => [
            0 => "None",
            4704 => "Analog",
            4736 => "Temperature",
            4768 => "Light",
            4800 => "Button",
            4832 => "Buttoni",
            4864 => "Range",
            4896 => "CT Power",
            3328 => "Joystick",
            12000 => "ADC Pin",
            15 => "User",
        ],
    ];
    public const IO = [
        JsonBoard::FORMAT_OLD => [
            255 => "User",    // User
            0 => "None",    // Not used
            1 => "DHT11",    // DHT11 sensor
            2 => "AM2301",    // AM230X, DHT21 and DHT22 sensor
            3 => "SI7021",    // Only for Sonoff Si7021, not the i2c version
            4 => "DS18x20",    // Dallas Semiconductor DS18b20 1-Wire temperature sensor
            5 => "I2C SCL",    // I2C serial clock pin, used with any I2C component (sensors, displays, ...)
            6 => "I2C SDA",    // I2C serial data pin, used with any I2C component (sensors, displays, ...)
            7 => "WS2812",    // Addressable LEDs such as WS281X or Neopixel
            8 => "IRsend",    // IR Transmitter LED
            9 => "Switch 1",    // Switch, internal pull-up resistor
            10 => "Switch 2",    // Switch, internal pull-up resistor
            11 => "Switch 3",    // Switch, internal pull-up resistor
            12 => "Switch 4",    // Switch, internal pull-up resistor
            13 => "Switch 5",    // Switch, internal pull-up resistor
            14 => "Switch 6",    // Switch, internal pull-up resistor
            15 => "Switch 7",    // Switch, internal pull-up resistor
            16 => "Switch 8",    // Switch, internal pull-up resistor
            17 => "Button 1",    // Button active low, internal pull-up resistor
            18 => "Button 2",    // Button active low, internal pull-up resistor
            19 => "Button 3",    // Button active low, internal pull-up resistor
            20 => "Button 4",    // Button active low, internal pull-up resistor
            21 => "Relay 1",    // Relay
            22 => "Relay 2",    // Relay
            23 => "Relay 3",    // Relay
            24 => "Relay 4",    // Relay
            25 => "Relay 5",    // Relay
            26 => "Relay 6",    // Relay
            27 => "Relay 7",    // Relay
            28 => "Relay 8",    // Relay
            29 => "Relay_i 1",    // Relay inverted
            30 => "Relay_i 2",    // Relay inverted
            31 => "Relay_i 3",    // Relay inverted
            32 => "Relay_i 4",    // Relay inverted
            33 => "Relay_i 5",    // Relay inverted
            34 => "Relay_i 6",    // Relay inverted
            35 => "Relay_i 7",    // Relay inverted
            36 => "Relay_i 8",    // Relay inverted
            37 => "PWM 1",    // Pulse Width Modulated Output
            38 => "PWM 2",    // Pulse Width Modulated Output
            39 => "PWM 3",    // Pulse Width Modulated Output
            40 => "PWM 4",    // Pulse Width Modulated Output
            41 => "PWM 5",    // Pulse Width Modulated Output
            42 => "Counter 1",    // Counter Input
            43 => "Counter 2",    // Counter Input
            44 => "Counter 3",    // Counter Input
            45 => "Counter 4",    // Counter Input
            46 => "PWM_i 1",    // Pulse Width Modulated inverted Output
            47 => "PWM_i 2",    // Pulse Width Modulated inverted Output
            48 => "PWM_i 3",    // Pulse Width Modulated inverted Output
            49 => "PWM_i 4",    // Pulse Width Modulated inverted Output
            50 => "PWM_i 5",    // Pulse Width Modulated inverted Output
            51 => "IRrecv",    // IR Receiver Input (for example TSOP1838)
            52 => "Led 1",    // LED
            53 => "Led 2",    // LED
            54 => "Led 3",    // LED
            55 => "Led 4",    // LED
            56 => "Led_i 1",    // Inverted LED - default state ON
            57 => "Led_i 2",    // Inverted LED - default state ON
            58 => "Led_i 3",    // Inverted LED - default state ON
            59 => "Led_i 4",    // Inverted LED - default state ON
            60 => "MHZ Rx",    // MHZ 19 CO2 Sensor
            61 => "MHZ Tx",    // MHZ 19 CO2 Sensor
            62 => "PZEM0XX Tx",    // Peacefair Pzem-0XX Power Meter Tx pin
            63 => "PZEM004 Rx",    // Peacefair Pzem-004 Power Meter Rx pin
            64 => "SAir Rx",    // Sensor Senseair
            65 => "SAir Tx",    // Sensor Senseair
            66 => "SPI CS",    // SPI Interface (ePaper Display)
            67 => "SPI DC",    // SPI Interface (ePaper Display)
            68 => "BkLight",    // Backlight (Display)
            69 => "PMS5003",    // PMS5003 Air Quality Sensor
            70 => "SDS0X1 Rx",    // Nova Fitness SDS011 Laser Dust Sensor Rx pin
            71 => "SerBr Rx",    // Serial Bridge Receive
            72 => "SerBr Tx",    // Serial Bridge Transmit
            73 => "SR04 Tri",    // Ultrasonic Sensor HC-SR04 Trigger pin
            74 => "SR04 Ech",    // Ultrasonic Sensor HC-SR04 Echo pin
            75 => "SDMx20 Tx",    // SDMx20-Modbus Multifunction Power Analyser Tx pin
            76 => "SDMx20 Rx",    // SDMx20-Modbus Multifunction Power Analyser Rx pin
            77 => "SDM630 Tx",    // SDM630-Modbus Multifunction Power Analyser Tx pin
            78 => "SDM630 Rx",    // SDM630-Modbus Multifunction Power Analyser Rx pin
            // => "SDM72 Tx",    // SDM72 Power Analyser Tx pin
            // => "SDM72 Rx",    // SDM72 Power Analyser Rx pin
            79 => "TM16 CLK",    // TM1638 Switch Module
            80 => "TM16 DIO",    // TM1638 Switch Module
            81 => "TM16 STB",    // TM1638 Switch Module
            82 => "Switch_n 1",    // Switch, no pull-up resistor
            83 => "Switch_n 2",    // Switch, no pull-up resistor
            84 => "Switch_n 3",    // Switch, no pull-up resistor
            85 => "Switch_n 4",    // Switch, no pull-up resistor
            86 => "Switch_n 5",    // Switch, no pull-up resistor
            87 => "Switch_n 6",    // Switch, no pull-up resistor
            88 => "Switch_n 7",    // Switch, no pull-up resistor
            89 => "Switch_n 8",    // Switch, no pull-up resistor
            90 => "Button_n 1",    // Button, active low, no internal pull-up resistor
            91 => "Button_n 2",    // Button, active low, no internal pull-up resistor
            92 => "Button_n 3",    // Button, active low, no internal pull-up resistor
            93 => "Button_n 4",    // Button, active low, no internal pull-up resistor
            94 => "Counter_n 1",    // Counter sensor, no pull-up resistor
            95 => "Counter_n 2",    // Counter sensor, no pull-up resistor
            96 => "Counter_n 3",    // Counter sensor, no pull-up resistor
            97 => "Counter_n 4",    // Counter sensor, no pull-up resistor
            98 => "PZEM016 Rx",    // Peacefair Pzem-016 Power Meter Rx pin
            99 => "PZEM017 Rx",    // Peacefair Pzem-017 Power Meter Rx pin
            100 => "MP3 Player",    // DF MP3 Player mini (Input)
            101 => "SDS0X1 Tx",    // Nova Fitness SDS011 Laser Dust Sensor Tx pin
            102 => "HX711 SCK",    // HX711 weight sensor serial clock input
            103 => "HX711 DAT",    // HX711 weight sensor data output
            104 => "TX20",    // TX20 Wind Sensor Input (Tx from sensor)
            105 => "RFSend",    // RF Emitter (433Mhz module needed; Requires self-compile with RF_SENSOR and USE_RC_SWITCH)
            106 => "RFrecv",    // RF Receiver (433Mhz module needed; Requires self-compile with RF_SENSOR and USE_RC_SWITCH)
            107 => "Tuya Tx",    // Tuya Transfer pin
            108 => "Tuya Rx",    // Tuya Receive pin
            109 => "MGC3130 Xfr",    // MGC3130 E-field Xfr pin
            110 => "MGC3130 Rst",    // MGC3130 E-field Reset pin
            111 => "SSPI MISO",    // Software SPI MISO (Display)
            112 => "SSPI MOSI",    // Software SPI MOSI (Display)
            113 => "SSPI SCLK",    // Software SPI SCLK (Display)
            114 => "SSPI CS",    // Software SPI CS (Display)
            115 => "SSPI DC",    // Software SPI DC (Display)
            116 => "RF Sensor",    // Theo Arendst RF433 Sensor
            117 => "AZ Rx",    // AZ 7798 CO2 datalogger
            118 => "AZ Tx",    // AZ 7798 CO2 datalogger
            119 => "MX31855 CS",    // MAX31855 Thermocouple Sensor Chip Select pin
            120 => "MX31855 CLK",    // MAX31855 Thermocouple Sensor Serial Clock pin
            121 => "MX31855 DO",    // MAX31855 Thermocouple Sensor Digital Output pin
            122 => "Button_i 1",    // Button inverted, active high with internal pull-up resistor
            123 => "Button_i 2",    // Button inverted, active high with internal pull-up resistor
            124 => "Button_i 3",    // Button inverted, active high with internal pull-up resistor
            125 => "Button_i 4",    // Button inverted, active high with internal pull-up resistor
            126 => "Button_in 1",    // Button inverted, active high no internal pull-up resistor
            127 => "Button_in 2",    // Button inverted, active high no internal pull-up resistor
            128 => "Button_in 3",    // Button inverted, active high no internal pull-up resistor
            129 => "Button_in 4",    // Button inverted, active high no internal pull-up resistor
            130 => "HLWBL SEL",    // Energy Monitoring (for example Pow)
            131 => "HLWBL SELi",    // Energy Monitoring (for example Pow)
            132 => "HLWBL CF1",    // Energy Monitoring (for example Pow)
            133 => "HLW8012 CF",    // HLW8012 Single Phase Energy Monitor Chip CF pin
            134 => "BL0937 CF",    // BL0937 Single Phase Energy Monitor Chip CF pin
            135 => "MCP39F5 Tx",    // Energy Monitoring (for example Shelly2)
            136 => "MCP39F5 Rx",    // Energy Monitoring (for example Shelly2)
            137 => "MCP39F5 Rst",    // Energy Monitoring (for example Shelly2)
            138 => "PN532 Tx",    // PN532 RFID/NFC Reader Tx pin
            139 => "PN532 Rx",    // PN532 RFID/NFC Reader Rx pin
            140 => "SM16716 CLK",    // SM16716 Pixel LED Serial Clock pin
            141 => "SM16716 DAT",    // SM16716 Pixel LED Data pin
            142 => "SM16716 PWR",    // SM16716 Pixel LED Power pin
            143 => "MY92x1 DI",    // Light Bulb with MY92x controller
            144 => "MY92x1 DCKI",    // Light Bulb with MY92x controller
            145 => "CSE7766 Tx",    // CSE7766 Single Phase Energy Monitor Chip Tx pin
            146 => "CSE7766 Rx",    // CSE7766 Single Phase Energy Monitor Chip Rx pin
            147 => "ALux IrRcv",    // AriLux RGB Controller IR receive (Input)
            148 => "Serial Tx",    // Serial Transfer pin
            149 => "Serial Rx",    // Serial Receive pin
            150 => "Rotary A 1",    // Rotary Encoder (Mi Desk Lamp)
            151 => "Rotary B 1",    // Rotary Encoder (Mi Desk Lamp)
            152 => "Rotary A 2",    // Rotary Encoder (Mi Desk Lamp)
            153 => "Rotary B 2",    // Rotary Encoder (Mi Desk Lamp)
            154 => "HRE CLOCK",    // Clock/Power line for HR-E Water Meter
            155 => "HRE DATA",    // Data line for HR-E Water Meter
            156 => "ADE7953_IRQ",    // ADE7953 IRQ
            157 => "LedLink",    // Device Status LED
            158 => "LedLinki",    // Device Status LED, inverted
            159 => "ALux IrSel",    // For AriLux devices - switches between IR/RF mode
            160 => "Buzzer",    // Sonoff iFan03 Buzzer
            161 => "Buzzeri",    // Sonoff iFan03 Buzzer inverted
            162 => "OLED Reset",    // OLED Display Reset
            163 => "SolaxX1 Tx",    // Solax Inverter Tx pin
            164 => "SolaxX1 Rx",    // Solax Inverter Rx pin
            165 => "Zigbee Tx",    // Zigbee Serial interface Tx
            166 => "Zigbee Rx",    // Zigbee Serial interface Rx
            167 => "RDM6300 Rx",    // RDM6300 RX
            168 => "iBeacon Tx",    // HM17 iBeacon Tx
            169 => "iBeacon Rx",    // HM17 iBeacon Rx
            170 => "A4988 DIR",    // A4988 Motor Direction
            171 => "A4988 STP",    // A4988 Step motor
            172 => "A4988 ENA",    // A4988 Enable motor
            173 => "A4988 MS1",    // A4988 Microstep increment select pin1
            174 => "A4988 MS2",    // A4988 Microstep increment select pin2
            175 => "A4988 MS3",    // A4988 Microstep increment select pin3
            // => "Output Hi",    // Fixed output state to high
            // => "Output Lo",    // Fixed output state to low
            176 => "DDS238-2 Tx",    // DDS2382 Serial interface Tx
            177 => "DDS238-2 Rx",    // DDS2382 Serial interface Rx
            178 => "DDSU666 Tx",    // DDSU666 Serial interface Tx
            179 => "DDSU666 Rx",    // DDSU666 Serial interface Rx
            180 => "SM2135 CLK",    // SM2135 Clk
            181 => "SM2135 DAT",    // SM2135 Dat
            182 => "DeepSleep",    // DeepSleep wake switch
            183 => "EXS Enable",    // EXS Dimmer MCU Enable
            184 => "Client TX",    // TasmotaClient TX
            185 => "Client RX",    // TasmotaClient RX
            186 => "Client RST",    // TasmotaClient Reset Pin
            187 => "Client RSTi",    // TasmotaClient Reset Inverted
            188 => "HPMA RX",    // Honeywell HPMA115S0 Serial Rx
            189 => "HPMA TX",    // Honeywell HPMA115S0 Serial Tx
            190 => "GPS RX",    // GPS Serial Tx
            191 => "GPS TX",    // GPS Serial Tx
            192 => "DSB OUT",    // Pseudo Single wire DS18B20 or DS18S20
            193 => "DHT11 OUT",    // Pseudo Single wire DHT11, DHT21, DHT22, AM2301, AM2302, AM2321
            194 => "HM10 RX",    // HM10-BLE-Mijia-bridge Serial
            195 => "HM10 TX",    // HM10-BLE-Mijia-bridge Serial
            196 => "LE01MR RX",    // F&F LE-01MR Energy Meter Serial
            197 => "LE01MR TX",    // F&F LE-01MR Energy Meter Serial
            198 => "CC1101 GDO0",    // CC1101 RX Pin
            199 => "CC1101 GDO2",    // CC1101 TX Pin
            200 => "HRXL RX",    // Data from MaxBotix HRXL sonar range sensor
            201 => "MOODL TX",    // ElectriQ iQ-wifiMOODL Serial TX
            202 => "AS3935",    // Lightning Detector Interrupt Pin
            203 => "PMS5003 TX",    // Plantower PMS5003 Serial interface
            204 => "Boiler OT Rx",    // OpenTherm Boiler RX pin
            205 => "Boiler OT Tx",    // OpenTherm Boiler TX pin
            206 => "Windmeter Speed",    // WindMeter speed counter pin
            207 => "BL0940 RX",    // BL0940 serial interface
            208 => "TCP TX",    // TCP to serial bridge
            209 => "TCP RX",    // TCP to serial bridge
            210 => "TELEINFO RX",    // Teleinfo serial interface
            211 => "TELEINFO Enable",    // Teleinfo Enable PIN
            212 => "LMT01",    // LMT01 input counting pin
            213 => "IEM3000 TX",    // IEM3000 Serial interface
            214 => "IEM3000 RX",    // IEM3000 Serial interface
            215 => "Zigbee RST",    // Zigbee reset
            216 => "DYP Rx",    // DYP-ME007 Rx pin
            217 => "Binary 1",    //
            218 => "Binary 2",    //
            219 => "Binary 3",    //
            220 => "Binary 4",    //
            //221 => "Binary_i 1",    //
            //222 => "Binary_i 2",    //
            //223 => "Binary_i 3",    //
            //224 => "Binary_i 4",    //
        ],
        JsonBoard::FORMAT_NEW => [
            1 => "User",    // User
            0 => "None",    // Not used
            1184 => "DHT11",    // DHT11 sensor
            1216 => "AM2301",    // AM230X, DHT21 and DHT22 sensor
            1248 => "SI7021",    // Only for Sonoff Si7021, not the i2c version
            1312 => "DS18x20",    // Dallas Semiconductor DS18b20 1-Wire temperature sensor
            608 => "I2C SCL",    // I2C serial clock pin, used with any I2C component (sensors, displays, ...)
            640 => "I2C SDA",    // I2C serial data pin, used with any I2C component (sensors, displays, ...)
            609 => "I2C SCL 2",    // Druga magistrala I2C (np. ekspandery boneIO)
            641 => "I2C SDA 2",    // Druga magistrala I2C (np. ekspandery boneIO)
            1376 => "WS2812",    // Addressable LEDs such as WS281X or Neopixel
            1056 => "IRsend",    // IR Transmitter LED
            160 => "Switch 1",    // Switch, internal pull-up resistor
            161 => "Switch 2",    // Switch, internal pull-up resistor
            162 => "Switch 3",    // Switch, internal pull-up resistor
            163 => "Switch 4",    // Switch, internal pull-up resistor
            164 => "Switch 5",    // Switch, internal pull-up resistor
            165 => "Switch 6",    // Switch, internal pull-up resistor
            166 => "Switch 7",    // Switch, internal pull-up resistor
            167 => "Switch 8",    // Switch, internal pull-up resistor
            32 => "Button 1",    // Button active low, internal pull-up resistor
            33 => "Button 2",    // Button active low, internal pull-up resistor
            34 => "Button 3",    // Button active low, internal pull-up resistor
            35 => "Button 4",    // Button active low, internal pull-up resistor
            224 => "Relay 1",    // Relay
            225 => "Relay 2",    // Relay
            226 => "Relay 3",    // Relay
            227 => "Relay 4",    // Relay
            228 => "Relay 5",    // Relay
            229 => "Relay 6",    // Relay
            230 => "Relay 7",    // Relay
            231 => "Relay 8",    // Relay
            256 => "Relay_i 1",    // Relay inverted
            257 => "Relay_i 2",    // Relay inverted
            258 => "Relay_i 3",    // Relay inverted
            259 => "Relay_i 4",    // Relay inverted
            260 => "Relay_i 5",    // Relay inverted
            261 => "Relay_i 6",    // Relay inverted
            262 => "Relay_i 7",    // Relay inverted
            263 => "Relay_i 8",    // Relay inverted
            416 => "PWM 1",    // Pulse Width Modulated Output
            417 => "PWM 2",    // Pulse Width Modulated Output
            418 => "PWM 3",    // Pulse Width Modulated Output
            419 => "PWM 4",    // Pulse Width Modulated Output
            420 => "PWM 5",    // Pulse Width Modulated Output
            352 => "Counter 1",    // Counter Input
            353 => "Counter 2",    // Counter Input
            354 => "Counter 3",    // Counter Input
            355 => "Counter 4",    // Counter Input
            448 => "PWM_i 1",    // Pulse Width Modulated inverted Output
            449 => "PWM_i 2",    // Pulse Width Modulated inverted Output
            450 => "PWM_i 3",    // Pulse Width Modulated inverted Output
            451 => "PWM_i 4",    // Pulse Width Modulated inverted Output
            452 => "PWM_i 5",    // Pulse Width Modulated inverted Output
            1088 => "IRrecv",    // IR Receiver Input (for example TSOP1838)
            288 => "Led 1",    // LED
            289 => "Led 2",    // LED
            290 => "Led 3",    // LED
            291 => "Led 4",    // LED
            320 => "Led_i 1",    // Inverted LED - default state ON
            321 => "Led_i 2",    // Inverted LED - default state ON
            322 => "Led_i 3",    // Inverted LED - default state ON
            323 => "Led_i 4",    // Inverted LED - default state ON
            1408 => "MHZ Rx",    // MHZ 19 CO2 Sensor
            1440 => "MHZ Tx",    // MHZ 19 CO2 Sensor
            1472 => "PZEM0XX Tx",    // Peacefair Pzem-0XX Power Meter Tx pin
            1504 => "PZEM004 Rx",    // Peacefair Pzem-004 Power Meter Rx pin
            1600 => "SAir Rx",    // Sensor Senseair
            1632 => "SAir Tx",    // Sensor Senseair
            768 => "SPI CS",    // SPI Interface (ePaper Display)
            800 => "SPI DC",    // SPI Interface (ePaper Display)
            992 => "BkLight",    // Backlight (Display)
            1696 => "PMS5003",    // PMS5003 Air Quality Sensor
            1760 => "SDS0X1 Rx",    // Nova Fitness SDS011 Laser Dust Sensor Rx pin
            1792 => "SerBr Rx",    // Serial Bridge Receive
            1824 => "SerBr Tx",    // Serial Bridge Transmit
            1856 => "SR04 Tri",    // Ultrasonic Sensor HC-SR04 Trigger pin
            1888 => "SR04 Ech",    // Ultrasonic Sensor HC-SR04 Echo pin
            1920 => "SDMx20 Tx",    // SDMx20-Modbus Multifunction Power Analyser Tx pin
            1952 => "SDMx20 Rx",    // SDMx20-Modbus Multifunction Power Analyser Rx pin
            1984 => "SDM630 Tx",    // SDM630-Modbus Multifunction Power Analyser Tx pin
            2016 => "SDM630 Rx",    // SDM630-Modbus Multifunction Power Analyser Rx pin
            // => "SDM72 Tx",    // SDM72 Power Analyser Tx pin
            // => "SDM72 Rx",    // SDM72 Power Analyser Rx pin
            2048 => "TM16 CLK",    // TM1638 Switch Module
            2080 => "TM16 DIO",    // TM1638 Switch Module
            2112 => "TM16 STB",    // TM1638 Switch Module
            192 => "Switch_n 1",    // Switch, no pull-up resistor
            193 => "Switch_n 2",    // Switch, no pull-up resistor
            194 => "Switch_n 3",    // Switch, no pull-up resistor
            195 => "Switch_n 4",    // Switch, no pull-up resistor
            196 => "Switch_n 5",    // Switch, no pull-up resistor
            197 => "Switch_n 6",    // Switch, no pull-up resistor
            198 => "Switch_n 7",    // Switch, no pull-up resistor
            199 => "Switch_n 8",    // Switch, no pull-up resistor
            64 => "Button_n 1",    // Button, active low, no internal pull-up resistor
            65 => "Button_n 2",    // Button, active low, no internal pull-up resistor
            66 => "Button_n 3",    // Button, active low, no internal pull-up resistor
            67 => "Button_n 4",    // Button, active low, no internal pull-up resistor
            384 => "Counter_n 1",    // Counter sensor, no pull-up resistor
            385 => "Counter_n 2",    // Counter sensor, no pull-up resistor
            386 => "Counter_n 3",    // Counter sensor, no pull-up resistor
            387 => "Counter_n 4",    // Counter sensor, no pull-up resistor
            1536 => "PZEM016 Rx",    // Peacefair Pzem-016 Power Meter Rx pin
            1568 => "PZEM017 Rx",    // Peacefair Pzem-017 Power Meter Rx pin
            2144 => "MP3 Player",    // DF MP3 Player mini (Input)
            1728 => "SDS0X1 Tx",    // Nova Fitness SDS011 Laser Dust Sensor Tx pin
            2176 => "HX711 SCK",    // HX711 weight sensor serial clock input
            2208 => "HX711 DAT",    // HX711 weight sensor data output
            2240 => "TX20",    // TX20 Wind Sensor Input (Tx from sensor)
            1120 => "RFSend",    // RF Emitter (433Mhz module needed; Requires self-compile with RF_SENSOR and USE_RC_SWITCH)
            1152 => "RFrecv",    // RF Receiver (433Mhz module needed; Requires self-compile with RF_SENSOR and USE_RC_SWITCH)
            2272 => "Tuya Tx",    // Tuya Transfer pin
            2304 => "Tuya Rx",    // Tuya Receive pin
            2336 => "MGC3130 Xfr",    // MGC3130 E-field Xfr pin
            2368 => "MGC3130 Rst",    // MGC3130 E-field Reset pin
            832 => "SSPI MISO",    // Software SPI MISO (Display)
            864 => "SSPI MOSI",    // Software SPI MOSI (Display)
            896 => "SSPI SCLK",    // Software SPI SCLK (Display)
            928 => "SSPI CS",    // Software SPI CS (Display)
            960 => "SSPI DC",    // Software SPI DC (Display)
            2400 => "RF Sensor",    // Theo Arendst RF433 Sensor
            2432 => "AZ Rx",    // AZ 7798 CO2 datalogger
            2464 => "AZ Tx",    // AZ 7798 CO2 datalogger
            2496 => "MX31855 CS",    // MAX31855 Thermocouple Sensor Chip Select pin
            2528 => "MX31855 CLK",    // MAX31855 Thermocouple Sensor Serial Clock pin
            2560 => "MX31855 DO",    // MAX31855 Thermocouple Sensor Digital Output pin
            96 => "Button_i 1",    // Button inverted, active high with internal pull-up resistor
            97 => "Button_i 2",    // Button inverted, active high with internal pull-up resistor
            98 => "Button_i 3",    // Button inverted, active high with internal pull-up resistor
            99 => "Button_i 4",    // Button inverted, active high with internal pull-up resistor
            128 => "Button_in 1",    // Button inverted, active high no internal pull-up resistor
            129 => "Button_in 2",    // Button inverted, active high no internal pull-up resistor
            130 => "Button_in 3",    // Button inverted, active high no internal pull-up resistor
            131 => "Button_in 4",    // Button inverted, active high no internal pull-up resistor
            2592 => "HLWBL SEL",    // Energy Monitoring (for example Pow)
            2624 => "HLWBL SELi",    // Energy Monitoring (for example Pow)
            2656 => "HLWBL CF1",    // Energy Monitoring (for example Pow)
            2688 => "HLW8012 CF",    // HLW8012 Single Phase Energy Monitor Chip CF pin
            2720 => "BL0937 CF",    // BL0937 Single Phase Energy Monitor Chip CF pin
            2752 => "MCP39F5 Tx",    // Energy Monitoring (for example Shelly2)
            2784 => "MCP39F5 Rx",    // Energy Monitoring (for example Shelly2)
            2816 => "MCP39F5 Rst",    // Energy Monitoring (for example Shelly2)
            2848 => "PN532 Tx",    // PN532 RFID/NFC Reader Tx pin
            2880 => "PN532 Rx",    // PN532 RFID/NFC Reader Rx pin
            2912 => "SM16716 CLK",    // SM16716 Pixel LED Serial Clock pin
            2944 => "SM16716 DAT",    // SM16716 Pixel LED Data pin
            2976 => "SM16716 PWR",    // SM16716 Pixel LED Power pin
            3008 => "MY92x1 DI",    // Light Bulb with MY92x controller
            3040 => "MY92x1 DCKI",    // Light Bulb with MY92x controller
            3072 => "CSE7766 Tx",    // CSE7766 Single Phase Energy Monitor Chip Tx pin
            3104 => "CSE7766 Rx",    // CSE7766 Single Phase Energy Monitor Chip Rx pin
            3136 => "ALux IrRcv",    // AriLux RGB Controller IR receive (Input)
            3200 => "BL0939 Tx",    // W Tasmocie Serial Tx; SuplaDeviceGUI używa tego kodu dla BL0939 Tx
            3232 => "Serial Rx",    // Serial Receive pin
            3264 => "Rotary A 1",    // Rotary Encoder (Mi Desk Lamp)
            3296 => "Rotary B 1",    // Rotary Encoder (Mi Desk Lamp)
            3265 => "Rotary A 2",    // Rotary Encoder (Mi Desk Lamp)
            3297 => "Rotary B 2",    // Rotary Encoder (Mi Desk Lamp)
            3392 => "HRE CLOCK",    // Clock/Power line for HR-E Water Meter
            3424 => "HRE DATA",    // Data line for HR-E Water Meter
            3456 => "ADE7953_IRQ",    // ADE7953 IRQ
            544 => "LedLink",    // Device Status LED
            576 => "LedLinki",    // Device Status LED, inverted
            3168 => "ALux IrSel",   // For AriLux devices - switches between IR/RF mode
            480 => "Buzzer",    // Sonoff iFan03 Buzzer
            512 => "Buzzeri",    // Sonoff iFan03 Buzzer inverted
            1024 => "OLED Reset",    // OLED Display Reset
            3488 => "SolaxX1 Tx",    // Solax Inverter Tx pin
            3520 => "SolaxX1 Rx",    // Solax Inverter Rx pin
            3552 => "Zigbee Tx",    // Zigbee Serial interface Tx
            3584 => "Zigbee Rx",    // Zigbee Serial interface Rx
            3616 => "RDM6300 Rx",    // RDM6300 RX
            3648 => "iBeacon Tx",    // HM17 iBeacon Tx
            3680 => "iBeacon Rx",    // HM17 iBeacon Rx
            3712 => "A4988 DIR",    // A4988 Motor Direction
            3744 => "A4988 STP",    // A4988 Step motor
            3776 => "A4988 ENA",    // A4988 Enable motor
            3808 => "A4988 MS1",    // A4988 Microstep increment select pin1
            3809 => "A4988 MS2",    // A4988 Microstep increment select pin2
            3810 => "A4988 MS3",    // A4988 Microstep increment select pin3
            3840 => "Output Hi",    // Fixed output state to high
            3872 => "Output Lo",    // Fixed output state to low
            3904 => "DDS238-2 Tx",    // DDS2382 Serial interface Tx
            3936 => "DDS238-2 Rx",    // DDS2382 Serial interface Rx
            3968 => "DDSU666 Tx",    // DDSU666 Serial interface Tx
            4000 => "DDSU666 Rx",    // DDSU666 Serial interface Rx
            4032 => "SM2135 CLK",    // SM2135 Clk
            4064 => "SM2135 DAT",    // SM2135 Dat
            4096 => "DeepSleep",    // DeepSleep wake switch
            4128 => "EXS Enable",    // EXS Dimmer MCU Enable
            4160 => "Client TX",    // TasmotaClient TX
            4192 => "Client RX",    // TasmotaClient RX
            4224 => "Client RST",    // TasmotaClient Reset Pin
            4256 => "Client RSTi",    // TasmotaClient Reset Inverted
            4288 => "HPMA RX",    // Honeywell HPMA115S0 Serial Rx
            4320 => "HPMA TX",    // Honeywell HPMA115S0 Serial Tx
            4352 => "GPS RX",    // GPS Serial Tx
            4384 => "GPS TX",    // GPS Serial Tx
            1344 => "DSB OUT",    // Pseudo Single wire DS18B20 or DS18S20
            1280 => "DHT11 OUT",    // Pseudo Single wire DHT11, DHT21, DHT22, AM2301, AM2302, AM2321
            4416 => "HM10 RX",    // HM10-BLE-Mijia-bridge Serial
            4448 => "HM10 TX",    // HM10-BLE-Mijia-bridge Serial
            4480 => "LE01MR RX",    // F&F LE-01MR Energy Meter Serial
            4512 => "LE01MR TX",    // F&F LE-01MR Energy Meter Serial
            4544 => "CC1101 GDO0",    // CC1101 RX Pin
            4576 => "CC1101 GDO2",    // CC1101 TX Pin
            4608 => "HRXL RX",    // Data from MaxBotix HRXL sonar range sensor
            4640 => "MOODL TX",    // ElectriQ iQ-wifiMOODL Serial TX
            4672 => "AS3935",    // Lightning Detector Interrupt Pin
            1664 => "PMS5003 TX",    // Plantower PMS5003 Serial interface
            4928 => "Boiler OT Rx",    // OpenTherm Boiler RX pin
            4960 => "Boiler OT Tx",    // OpenTherm Boiler TX pin
            4992 => "Windmeter Speed",    // WindMeter speed counter pin
            5056 => "BL0940 RX",    // BL0940 serial interface
            5088 => "TCP TX",    // TCP to serial bridge
            5120 => "TCP RX",    // TCP to serial bridge
            5152 => "TELEINFO RX",    // Teleinfo serial interface
            5184 => "TELEINFO Enable",    // Teleinfo Enable PIN
            5216 => "LMT01",    // LMT01 input counting pin
            5248 => "IEM3000 TX",    // IEM3000 Serial interface
            5280 => "IEM3000 RX",    // IEM3000 Serial interface
            5312 => "Zigbee RST",    // Zigbee reset
            5344 => "DYP Rx",    // DYP-ME007 Rx pin
            50 => "Binary 1",    //
            51 => "Binary 2",    //
            52 => "Binary 3",    //
            53 => "Binary 4",    //
            //54 => "Binary_i 1",    //
            //55 => "Binary_i 2",    //
            //56 => "Binary_i 3",    //
            //57 => "Binary_i 4",    //
            // => "Miel Hvac Tx",    // Mitsubishi Electric HVAC TX pin
            // => "Miel Hvac Rx",    // Mitsubishi Electric HVAC RX pin
            // => "We517 Tx",    // ORNO WE517 Serial interface
            // => "We517 Rx",    // ORNO WE517 Serial interface
            // => "As608 Tx",    // Serial interface AS608 / R503
            // => "As608 Rx",    // Serial interface AS608 / R503
            // => "Rc522 RST",    // RC522 reset
            // => "P9813 Clk",    // P9813 Clock
            // => "P9813 Dat",    // P9813 Data
            5536 => "ETH POWER",    // Ethernet
            5568 => "ETH MDC",    // Ethernet
            5600 => "ETH MDIO",    // Ethernet
            5728 => "Option a 1",    // Enable PWM2 high impedance if powered off as used by Wyze bulbs
            5729 => "Option a 2",    // Enable dummy energy monitor
            5730 => "Option a 3",    // Enable UDisplay universal display driver
            5731 => "Option a 4",    // Enable CCLoader using Zigbee Rx/Tx/Rst Gpios
            // => "Ftc532",    // FTC532 touch controller serial input
            6336 => "ADC pH",    // Analog PH sensor
            12000 => "ADC Pin",    // Pomiar analogowy SuplaDeviceGUI (kod własny, nie Tasmota)
            7296 => "CSE7761 Tx",    // CSE7761 Single Phase Energy Monitor Chip Tx pin
            7328 => "CSE7761 Rx",    // CSE7761 Single Phase Energy Monitor Chip Rx pin
            8128 => "BL0939 Rx",    // BL0939 Dual Channel Energy Monitor Chip Rx pin
            // BL0942 Rx ma kod zależny od układu — GPIO::BL0942_RX
            60000 => "SPI MOSI",    // Wyświetlacz TFT ILI9341 (kody własne SuplaDeviceGUI)
            60001 => "SPI SCK",
            60002 => "TFT CS",
            60003 => "TFT DC",
            60004 => "TFT RST",
            60005 => "TFT BL",
            // => "Bs814 Clk",    // Bs814 Clock
            // => "Bs814 Dat",    // Bs814 Data
            // => "Wiegand D0",    // Wiegand data lines
            // => "Wiegand D1",    // Wiegand data lines
            // => "Neopool Tx",    // Sugar Valley RS485 interface
            // => "Neopool Rx",    // Sugar Valley RS485 interface
            // => "TM1637 Tx",    // TM1637 interface
            // => "TM1637 Rx",    // TM1637 interface
            // => "Projector Ctrl Tx",    // LCD/DLP Projector Serial Control
            // => "Projector Ctrl Rx",    // LCD/DLP Projector Serial Control
            // => "XPT2046 Cs",    // XPT2046 SPI Chip Select
            // => "CSE7761 Tx",    // CSE7761 Single Phase Energy Monitor Chip Tx pin
            // => "CSE7761 Rx",    // CSE7761 Single Phase Energy Monitor Chip Rx pin
            // => "VL53L0X XSHUT1",    // VL53L0X_XSHUT (the max number of sensors is VL53L0X_MAX_SENSORS) Used when connecting multiple VL53L0X
            // => "MAX7219 Clk",    // MAX7219 interface
            // => "MAX7219 Din",    // MAX7219 interface
            // => "MAX7219 Cs",    // MAX7219 interface
            // => "TFMINIPLUS Tx",    // TFmini Plus ToF sensor interface
            // => "TFMINIPLUS Rx",    // TFmini Plus ToF sensor interface
            // => "Zerocross",    // Zerocross detection
            // => "Rotary A_n",    // Rotary Encoder
            // => "Rotary B_n",    // Rotary Encoder
            // => "Button_d 1",    // Button, active low with internal pull-down resistor
            // => "Button_d 2",    // Button, active low with internal pull-down resistor
            // => "Button_d 3",    // Button, active low with internal pull-down resistor
            // => "Button_d 4",    // Button, active low with internal pull-down resistor
            // => "Button_id 1",    // Button inverted, active high with internal pull-down resistor
            // => "Button_id 2",    // Button inverted, active high with internal pull-down resistor
            // => "Button_id 3",    // Button inverted, active high with internal pull-down resistor
            // => "Button_id 4",    // Button inverted, active high with internal pull-down resistor
            // => "Switch_d 1",    // Switch, with pull-down resistor
            // => "Switch_d 2",    // Switch, with pull-down resistor
            // => "Switch_d 3",    // Switch, with pull-down resistor
            // => "Switch_d 4",    // Switch, with pull-down resistor
            // => "Switch_d 5",    // Switch, with pull-down resistor
            // => "Switch_d 6",    // Switch, with pull-down resistor
            // => "Switch_d 7",    // Switch, with pull-down resistor
            // => "Switch_d 8",    // Switch, with pull-down resistor
            // => "Button_d 1",    // Button, active low with internal pull-down resistor
            // => "Button_d 2",    // Button, active low with internal pull-down resistor
            // => "Button_d 3",    // Button, active low with internal pull-down resistor
            // => "Button_d 4",    // Button, active low with internal pull-down resistor
            // => "Button_id 1",    // Button inverted, active high with internal pull-down resistor
            // => "Button_id 2",    // Button inverted, active high with internal pull-down resistor
            // => "Button_id 3",    // Button inverted, active high with internal pull-down resistor
            // => "Button_id 4",    // Button inverted, active high with internal pull-down resistor
            // => "EPD Data",    // Base connection EPD driver
            // => "Halleffect",    // Built in hall sensor
            // => "Key1 TC",    // ESP32 Touch pin as button
            // => "Key1 PD",    // ESP32 Touch pin as button
            // => "Key1 Inv PD",    // ESP32 Touch pin as button
            // => "Switch_d 1",    // Switch, with pull-down resistor
            // => "Switch_d 2",    // Switch, with pull-down resistor
            // => "Switch_d 3",    // Switch, with pull-down resistor
            // => "Switch_d 4",    // Switch, with pull-down resistor
            // => "Switch_d 5",    // Switch, with pull-down resistor
            // => "Switch_d 6",    // Switch, with pull-down resistor
            // => "Switch_d 7",    // Switch, with pull-down resistor
            // => "Switch_d 8",    // Switch, with pull-down resistor
            // => "Swt1 PD",    // ESP32 Touch pin as button
        ],
    ];
    public const OPTION = [
        // Opcje SuplaDeviceGUI: action trigger tworzy obsługa przycisków (SUPLA_BUTTON), diody stanu działają
        // pod SUPLA_RELAY, PZEM to SUPLA_PZEM (w GUI-Generic: SUPLA_ACTION_TRIGGER, SUPLA_LED, SUPLA_PZEM_V_3)
        "User" => [],
        "None" => [],
        "DHT11" => ["SUPLA_DHT11"],
        "AM2301" => ["SUPLA_DHT22"],
        "SI7021" => ["SUPLA_SI7021_SONOFF"],
        "DS18x20" => ["SUPLA_DS18B20"],
        "Switch 1" => ["SUPLA_BUTTON"],
        "Switch 2" => ["SUPLA_BUTTON"],
        "Switch 3" => ["SUPLA_BUTTON"],
        "Switch 4" => ["SUPLA_BUTTON"],
        "Switch 5" => ["SUPLA_BUTTON"],
        "Switch 6" => ["SUPLA_BUTTON"],
        "Switch 7" => ["SUPLA_BUTTON"],
        "Switch 8" => ["SUPLA_BUTTON"],
        "Button 1" => ["SUPLA_BUTTON"],
        "Button 2" => ["SUPLA_BUTTON"],
        "Button 3" => ["SUPLA_BUTTON"],
        "Button 4" => ["SUPLA_BUTTON"],
        "Relay 1" => ["SUPLA_RELAY"],
        "Relay 2" => ["SUPLA_RELAY"],
        "Relay 3" => ["SUPLA_RELAY"],
        "Relay 4" => ["SUPLA_RELAY"],
        "Relay 5" => ["SUPLA_RELAY"],
        "Relay 6" => ["SUPLA_RELAY"],
        "Relay 7" => ["SUPLA_RELAY"],
        "Relay 8" => ["SUPLA_RELAY"],
        "Relay_i 1" => ["SUPLA_RELAY"],
        "Relay_i 2" => ["SUPLA_RELAY"],
        "Relay_i 3" => ["SUPLA_RELAY"],
        "Relay_i 4" => ["SUPLA_RELAY"],
        "Relay_i 5" => ["SUPLA_RELAY"],
        "Relay_i 6" => ["SUPLA_RELAY"],
        "Relay_i 7" => ["SUPLA_RELAY"],
        "Relay_i 8" => ["SUPLA_RELAY"],
        "PWM 1" => ["SUPLA_RGBW"],
        "PWM 2" => ["SUPLA_RGBW"],
        "PWM 3" => ["SUPLA_RGBW"],
        "PWM 4" => ["SUPLA_RGBW"],
        "PWM 5" => ["SUPLA_RGBW"],
        "Counter 1" => ["SUPLA_IMPULSE_COUNTER"],
        "Counter 2" => ["SUPLA_IMPULSE_COUNTER"],
        "Counter 3" => ["SUPLA_IMPULSE_COUNTER"],
        "Counter 4" => ["SUPLA_IMPULSE_COUNTER"],
        "PWM_i 1" => ["SUPLA_RGBW"],
        "PWM_i 2" => ["SUPLA_RGBW"],
        "PWM_i 3" => ["SUPLA_RGBW"],
        "PWM_i 4" => ["SUPLA_RGBW"],
        "PWM_i 5" => ["SUPLA_RGBW"],
        "Led 1" => ["SUPLA_RELAY"],
        "Led 2" => ["SUPLA_RELAY"],
        "Led 3" => ["SUPLA_RELAY"],
        "Led 4" => ["SUPLA_RELAY"],
        "Led_i 1" => ["SUPLA_RELAY"],
        "Led_i 2" => ["SUPLA_RELAY"],
        "Led_i 3" => ["SUPLA_RELAY"],
        "Led_i 4" => ["SUPLA_RELAY"],
        "PZEM0XX Tx" => ["SUPLA_PZEM"],
        "PZEM004 Rx" => ["SUPLA_PZEM"],
        "SDMx20 Tx" => ["SUPLA_SDM_ENERGU_METER"],
        "SDMx20 Rx" => ["SUPLA_SDM_ENERGU_METER"],
        "SDM630 Tx" => ["SUPLA_SDM_ENERGU_METER"],
        "SDM630 Rx" => ["SUPLA_SDM_ENERGU_METER"],
        "SR04 Tri" => ["SUPLA_HC_SR04"],
        "SR04 Ech" => ["SUPLA_HC_SR04"],
        "Switch_n 1" => ["SUPLA_BUTTON"],
        "Switch_n 2" => ["SUPLA_BUTTON"],
        "Switch_n 3" => ["SUPLA_BUTTON"],
        "Switch_n 4" => ["SUPLA_BUTTON"],
        "Switch_n 5" => ["SUPLA_BUTTON"],
        "Switch_n 6" => ["SUPLA_BUTTON"],
        "Switch_n 7" => ["SUPLA_BUTTON"],
        "Switch_n 8" => ["SUPLA_BUTTON"],
        "Button_n 1" => ["SUPLA_BUTTON"],
        "Button_n 2" => ["SUPLA_BUTTON"],
        "Button_n 3" => ["SUPLA_BUTTON"],
        "Button_n 4" => ["SUPLA_BUTTON"],
        "Counter_n 1" => ["SUPLA_IMPULSE_COUNTER"],
        "Counter_n 2" => ["SUPLA_IMPULSE_COUNTER"],
        "Counter_n 3" => ["SUPLA_IMPULSE_COUNTER"],
        "Counter_n 4" => ["SUPLA_IMPULSE_COUNTER"],
        "Button_i 1" => ["SUPLA_BUTTON"],
        "Button_i 2" => ["SUPLA_BUTTON"],
        "Button_i 3" => ["SUPLA_BUTTON"],
        "Button_i 4" => ["SUPLA_BUTTON"],
        "Button_in 1" => ["SUPLA_BUTTON"],
        "Button_in 2" => ["SUPLA_BUTTON"],
        "Button_in 3" => ["SUPLA_BUTTON"],
        "Button_in 4" => ["SUPLA_BUTTON"],
        "HLWBL SEL" => ["SUPLA_HLW8012"],
        "HLWBL SELi" => ["SUPLA_HLW8012"],
        "HLWBL CF1" => ["SUPLA_HLW8012"],
        "HLW8012 CF" => ["SUPLA_HLW8012"],
        "BL0937 CF" => ["SUPLA_HLW8012"],
        "CSE7766 Tx" => ["SUPLA_CSE7766"],
        "CSE7766 Rx" => ["SUPLA_CSE7766"],
        "CSE7761 Tx" => ["SUPLA_CSE7761"],
        "CSE7761 Rx" => ["SUPLA_CSE7761"],
        "BL0939 Tx" => ["SUPLA_BL0939"],
        "BL0939 Rx" => ["SUPLA_BL0939"],
        "BL0942 Rx" => ["SUPLA_BL0942"],
        "SPI MOSI" => ["SUPLA_TFT_ILI9341"],
        "SPI SCK" => ["SUPLA_TFT_ILI9341"],
        "TFT CS" => ["SUPLA_TFT_ILI9341"],
        "TFT DC" => ["SUPLA_TFT_ILI9341"],
        "TFT RST" => ["SUPLA_TFT_ILI9341"],
        "TFT BL" => ["SUPLA_TFT_ILI9341"],
        "LedLink" => [],
        "LedLinki" => [],
        "Button_d 1" => ["SUPLA_BUTTON"],
        "Button_d 2" => ["SUPLA_BUTTON"],
        "Button_d 3" => ["SUPLA_BUTTON"],
        "Button_d 4" => ["SUPLA_BUTTON"],
        "Button_id 1" => ["SUPLA_BUTTON"],
        "Button_id 2" => ["SUPLA_BUTTON"],
        "Button_id 3" => ["SUPLA_BUTTON"],
        "Button_id 4" => ["SUPLA_BUTTON"],
        "Switch_d 1" => ["SUPLA_BUTTON"],
        "Switch_d 2" => ["SUPLA_BUTTON"],
        "Switch_d 3" => ["SUPLA_BUTTON"],
        "Switch_d 4" => ["SUPLA_BUTTON"],
        "Switch_d 5" => ["SUPLA_BUTTON"],
        "Switch_d 6" => ["SUPLA_BUTTON"],
        "Switch_d 7" => ["SUPLA_BUTTON"],
        "Switch_d 8" => ["SUPLA_BUTTON"],
        "Key1 TC" => ["SUPLA_BUTTON"],
        "Key1 PD" => ["SUPLA_BUTTON"],
        "Key1 Inv PD" => ["SUPLA_BUTTON"],
        "Swt1 PD" => ["SUPLA_BUTTON"],
        "Binary 1" => ["SUPLA_LIMIT_SWITCH"],
        "Binary 2" => ["SUPLA_LIMIT_SWITCH"],
        "Binary 3" => ["SUPLA_LIMIT_SWITCH"],
        "Binary 4" => ["SUPLA_LIMIT_SWITCH"],
        //"Binary_i 1" => ["SUPLA_LIMIT_SWITCH"],
        //"Binary_i 2" => ["SUPLA_LIMIT_SWITCH"],
        //"Binary_i 3" => ["SUPLA_LIMIT_SWITCH"],
        //"Binary_i 4" => ["SUPLA_LIMIT_SWITCH"],
        "I2C SCL" => [],
        "I2C SDA" => [],
        "I2C SCL 2" => [],
        "I2C SDA 2" => [],
        "ADE7953_IRQ" => ["SUPLA_ADE7953"],
        "ETH POWER" => ["SUPLA_WT32_ETH01_LAN8720"],
        "ETH MDC" => ["SUPLA_WT32_ETH01_LAN8720"],
        "ETH MDIO" => ["SUPLA_WT32_ETH01_LAN8720"],
        "ADC Pin" => ["SUPLA_ADC"],
    ];
    //@formatter:on

    private static array $registered = [];
    private array $available = [];
    private array $new = [];

    private static array $instances = [];

    public function __construct()
    {
        $this->setRegistered();
        $this->setNew();
        $this->setAvailable();
    }

    protected function __clone() {}

    public static function get(): GPIO
    {
        $cls = static::class;
        if (!isset(self::$instances[$cls])) {
            self::$instances[$cls] = new self();
        }

        return self::$instances[$cls];
    }

    public static function init(): void
    {
        $cls = static::class;
        if (!isset(self::$instances[$cls])) {
            self::$instances[$cls] = new self();
        }
    }

    /**
     * @return array
     */
    public static function getRegistered(): array
    {
        self::init();
        return self::$registered;
    }

    protected function setRegistered(): void
    {
        $registered = [];
        // Funkcje szablonów obsługiwane przez SuplaDeviceGUI (w GUI-Generic: src/SuplaTemplateBoard.h)
        $registered[JsonBoard::FORMAT_OLD] = EnumCpp::getArrayFromCppFile("src/template/tasmota_functions", "FunctionOld");
        $registered[JsonBoard::FORMAT_NEW] = EnumCpp::getArrayFromCppFile("src/template/tasmota_functions", "FunctionNew");
        self::$registered = $registered;
    }

    /**
     * @return array
     */
    public function getAvailable(): array
    {
        return $this->available;
    }

    public function setAvailable(): void
    {
        $available = self::$registered;
        $this->available = $available;
    }

    /**
     * @return array
     */
    public function getNew(): array
    {
        return $this->new;
    }

    public function setNew(): void
    {
        $new = [];
        $this->new = $new;
    }

    /**
     * Nazwa funkcji szablonu (klucz GPIO::OPTION) z uwzględnieniem kodów zależnych od układu;
     * nieznany kod wraca bez zmian.
     */
    public static function getFunction(?string $format, mixed $gpio, ?string $cpu): mixed
    {
        if (self::isBl0942Rx($format, $gpio, $cpu)) {
            return "BL0942 Rx";
        }
        if (!is_int($gpio) && !is_string($gpio)) {
            return $gpio;
        }
        return self::IO[$format ?? ''][$gpio] ?? $gpio;
    }

    /**
     * Nazwa funkcji z enum FunctionNew firmware (np. „SuplaWts01Rx”); null, gdy firmware nie zna kodu.
     * Kod w starym formacie przechodzi przez nazwę Tasmoty na kod nowego formatu. Kod z zakresu (GPIO.ranges
     * w builder.yaml, np. kolejne czujniki MAX6675) dostaje nazwę pierwszego kodu zakresu.
     */
    public static function enumName(?string $format, mixed $gpio, ?string $cpu, ?GpioRules $rules = null): ?string
    {
        if (!is_int($gpio) && !is_string($gpio)) {
            return null;
        }
        if ($format === JsonBoard::FORMAT_OLD) {
            if (!isset(self::IO[JsonBoard::FORMAT_OLD][$gpio])) {
                return null;
            }
            $gpio = self::gpioOld2New($gpio);
            if (!is_int($gpio) && !is_string($gpio)) {
                return null;
            }
            $format = JsonBoard::FORMAT_NEW;
        }
        $registered = self::getRegistered()[JsonBoard::FORMAT_NEW] ?? [];
        if (!is_array($registered)) {
            return null;
        }
        if (self::isRegistered($format, $gpio, $cpu)) {
            $name = $registered[self::isBl0942Rx($format, $gpio, $cpu) ? self::bl0942Rx($cpu) : $gpio] ?? null;

            return is_string($name) ? $name : null;
        }
        // Zakresy kodów; BL0942 Rx ma kod zależny od układu, obsługuje go isRegistered()
        foreach ($rules?->ranges() ?? [] as $function => $count) {
            if ($function === "NewBL0942Rx") {
                continue;
            }
            foreach ($registered as $first => $name) {
                if ($name === $function && (int) $gpio > (int) $first && (int) $gpio < (int) $first + $count) {
                    return $function;
                }
            }
        }

        return null;
    }

    /**
     * Opcje włączane przez funkcję szablonu; null, gdy funkcja nie ma obsługi w szablonie.
     * Gdy builder.yaml opisuje powiązania (pole gpio, sekcja GPIO), wyznacza je wyłącznie firmware;
     * w przeciwnym razie obowiązuje tablica GPIO::OPTION (firmware sprzed pola gpio).
     *
     * @return list<string>|null
     */
    public static function options(?string $format, mixed $gpio, ?string $cpu, GpioRules $rules): ?array
    {
        if ($rules->describes()) {
            $name = self::enumName($format, $gpio, $cpu, $rules);

            return in_array($name, self::EMPTY_FUNCTIONS, true) ? [] : $rules->options($name);
        }
        $function = self::getFunction($format, $gpio, $cpu);

        return is_string($function) && isset(self::OPTION[$function]) ? self::OPTION[$function] : null;
    }

    /**
     * Nazwa funkcji w tabeli pinów: nazwa Tasmoty, a dla kodów, których builder nie zna, nazwa z enuma firmware.
     */
    public static function label(?string $format, mixed $gpio, ?string $cpu, ?GpioRules $rules = null): mixed
    {
        $function = self::getFunction($format, $gpio, $cpu);
        if (is_string($function)) {
            return $function;
        }

        return self::enumName($format, $gpio, $cpu, $rules) ?? $function;
    }

    /**
     * Czy firmware obsługuje kod funkcji szablonu (enumy w src/template/tasmota_functions.h).
     */
    public static function isRegistered(?string $format, mixed $gpio, ?string $cpu): bool
    {
        $registered = self::getRegistered()[$format ?? ''] ?? [];
        if (!is_array($registered) || (!is_int($gpio) && !is_string($gpio))) {
            return false;
        }
        if (self::isBl0942Rx($format, $gpio, $cpu)) {
            return isset($registered[self::bl0942Rx($cpu)]);
        }
        // Kod BL0942 drugiego układu (parser bierze obie gałęzie #ifdef) — firmware go nie zna
        return isset($registered[$gpio]) && $registered[$gpio] !== "NewBL0942Rx";
    }

    public static function bl0942Rx(?string $cpu): int
    {
        return self::BL0942_RX[$cpu ?? ''] ?? self::BL0942_RX_ESP32;
    }

    private static function isBl0942Rx(?string $format, mixed $gpio, ?string $cpu): bool
    {
        $base = self::bl0942Rx($cpu);
        return $format === JsonBoard::FORMAT_NEW && is_int($gpio) && $gpio >= $base && $gpio < $base + self::BL0942_RX_COUNT;
    }

    public static function translateFromOld2New(array $gpios, $flag): array
    {
        $result = [];
        foreach ($gpios as $gpio) {
            $result[] = self::gpioOld2New($gpio);
        }
        $result[] = self::flagOld2New($flag);
        return $result;
    }

    public static function gpioOld2New($gpio)
    {
        return array_search(self::IO[JsonBoard::FORMAT_OLD][$gpio], self::IO[JsonBoard::FORMAT_NEW]);
    }

    public static function flagOld2New($flag)
    {
        return array_search(self::A0[JsonBoard::FORMAT_OLD][$flag], self::A0[JsonBoard::FORMAT_NEW]);
    }

}
