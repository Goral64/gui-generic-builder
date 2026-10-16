<?php

namespace arduino_cli;

/**
 * @author Goral64
 */
class Condition
{
    // stare
    // {"NAME":"Shelly 2.5","GPIO":[320,0,32,0,224,193,0,0,640,192,608,225,3456,4736],"COND":[{"relay":0,"type":2,"number":1,"condition":1,"data":[20.5,21.1]},{"relay":1,"type":3,"number":1,"condition":1,"data":[20.5,21.1]}]}
    // {"NAME":"Shelly 2.5","GPIO":[320,0,32,0,224,193,0,0,640,192,608,225,3456,4736],"COND":[[0,1,0,1,20.5,21.1],[1,20,0,7,"",1]]}
    // "COND":[numberRelay,type,numberSensor,condition,valueON,valueOFF]
    // nowe
    // {"NAME":"Shelly 2.5","GPIO":[320,0,32,0,224,193,0,0,640,192,608,225,3456,4736],"COND":[[0,0,10,0,0,"",90],[0,1,10,0,0,"",90]]}
    // "COND":[typeExecuitive, numberExecuitive,typeSensor,numberSensor,condition,valueON,valueOFF]
    //"typeExecuitive"
    const EXECUTIVE_RELAY = 0;
    const EXECUTIVE_RGBW = 1;
    //"type"
    const NO_SENSORS = 0;
    const SENSOR_DS18B20 = 1;
    const SENSOR_DHT11 = 2;
    const SENSOR_DHT22 = 3;
    const SENSOR_SI7021_SONOFF = 4;
    const SENSOR_HC_SR04 = 5;
    const SENSOR_BME280 = 6;
    const SENSOR_SHT3x = 7;
    const SENSOR_SI7021 = 8;
    const SENSOR_MAX6675 = 9;
    const SENSOR_NTC_10K = 10;
    const SENSOR_BMP280 = 11;
    const SENSOR_MPX_5XXX = 12;
    const SENSOR_MPX_5XXX_PERCENT = 13;
    const SENSOR_ANALOG_READING_MAP = 14;
    const SENSOR_VL53L0X = 15;
    const SENSOR_DIRECT_LINKS_SENSOR_THERMOMETR = 16;
    const SENSOR_HDC1080 = 17;
    const SENSOR_HLW8012 = 18;
    const SENSOR_PZEM_V3 = 19;
    const SENSOR_BINARY = 20;
    const SENSOR_LIMIT_SWITCH = 21;
    //"condition"
    const CONDITION_HEATING = 0;
    const CONDITION_COOLING = 1;
    const CONDITION_MOISTURIZING = 2;
    const CONDITION_DRAINGE = 3;
    const CONDITION_VOLTAGE = 4;
    const CONDITION_TOTAL_CURRENT = 5;
    const CONDITION_TOTAL_POWER_ACTIVE = 6;
    const CONDITION_GPIO = 7;
    public static function getTypeDesc($type)
    {
        switch($type)
        {
            case self::NO_SENSORS:
                return "NO_SENSORS";
            case self::SENSOR_DS18B20:
                return "DS18B20";
            case self::SENSOR_DHT11:
                return "DHT11";
            case self::SENSOR_DHT22:
                return "DHT22";
            case self::SENSOR_SI7021_SONOFF:
                return "SI7021_SONOFF";
            case self::SENSOR_HC_SR04:
                return "HC_SR04";
            case self::SENSOR_BME280:
                return "BME280";
            case self::SENSOR_SHT3x:
                return "SHT3x";
            case self::SENSOR_SI7021:
                return "SI7021";
            case self::SENSOR_MAX6675:
                return "MAX6675";
            case self::SENSOR_NTC_10K:
                return "NTC_10K";
            case self::SENSOR_BMP280:
                return "BMP280";
            case self::SENSOR_MPX_5XXX:
                return "MPX_5XXX";
            case self::SENSOR_MPX_5XXX_PERCENT:
                return "MPX_5XXX_PERCENT";
            case self::SENSOR_ANALOG_READING_MAP:
                return "ANALOG_READING_MAP";
            case self::SENSOR_VL53L0X:
                return "VL53L0X";
            case self::SENSOR_DIRECT_LINKS_SENSOR_THERMOMETR:
                return "DIRECT_LINKS_SENSOR_THERMOMETR";
            case self::SENSOR_HDC1080:
                return "HDC1080";
            case self::SENSOR_HLW8012:
                return "HLW8012";
            case self::SENSOR_PZEM_V3:
                return "PZEM_V3";
            case self::SENSOR_BINARY:
                return "SENSOR_BINARY";
            case self::SENSOR_LIMIT_SWITCH:
                return "LIMIT_SWITCH";
        }
        return "";
    }
    public static function getConditionDesc($condition)
    {
        switch($condition)
        {
            case self::CONDITION_HEATING:
                return "HEATING";
            case self::CONDITION_COOLING:
                return "COOLING";
            case self::CONDITION_MOISTURIZING:
                return "MOISTURIZING";
            case self::CONDITION_DRAINGE:
                return "DRAINGE";
            case self::CONDITION_VOLTAGE:
                return "VOLTAGE";
            case self::CONDITION_TOTAL_CURRENT:
                return "TOTAL_CURRENT";
            case self::CONDITION_TOTAL_POWER_ACTIVE:
                return "TOTAL_POWER_ACTIVE";
            case self::CONDITION_GPIO:
                return "GPIO";
        }
        return "";
    }
    public static function getTypeExecuitiveDesc($typeExecuitive)
    {
        switch($typeExecuitive)
        {
            case self::EXECUTIVE_RELAY:
                return "RELAY";
            case self::EXECUTIVE_RGBW:
                return "RGBW";
        }
        return "";
    }
    public static function addOptions(array $options, array $conditionType)
    {
        switch($conditionType[0])
        {
            case Condition::EXECUTIVE_RELAY:
                $options = \array_merge($options, ["SUPLA_RELAY"]);
                break;
            case Condition::EXECUTIVE_RGBW:
                $options = \array_merge($options, ["SUPLA_RGBW"]);
                break;
        }
        switch($conditionType[2])
        {
            case Condition::SENSOR_NTC_10K:
                $options = \array_merge($options, ["SUPLA_NTC_10K"]);
                break;
            case Condition::SENSOR_ANALOG_READING_MAP:
                $options = \array_merge($options, ["SUPLA_ANALOG_READING_MAP"]);
                break;
            case Condition::SENSOR_DIRECT_LINKS_SENSOR_THERMOMETR:
                $options = \array_merge($options, ["SUPLA_DIRECT_LINKS_SENSOR_THERMOMETR"]);
                break;
            case Condition::SENSOR_LIMIT_SWITCH:
                $options = \array_merge($options, ["SUPLA_LIMIT_SWITCH"]);
                break;
        }
    }
}