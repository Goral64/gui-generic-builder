<?php

namespace arduino_cli;

use function file_exists;
use function json_encode;
use function preg_replace;
use function strtoupper;
/**
 * @author Goral64
 */
class JsonBoardDefines
{
	public const DEFINES = [
		"JSON_GOSUND_SP111" => '{"NAME":"Gosund SP111","GPIO":[56,0,57,0,0,134,0,0,131,17,132,21,0],"FLAG":0,"BASE":18}',
		"JSON_GOSUND_SP111_V11" => '{"NAME":"Gosund SP111 v1.1","GPIO":[56,0,158,0,132,134,0,0,131,17,0,21,0],"FLAG":0,"BASE":45}',
		"JSON_GOSUND_SP111_V14" => '{"NAME":"Gosund SP111 v1.4","GPIO":[57,255,56,255,0,134,0,0,131,17,132,21,0],"FLAG":0,"BASE":45}',
		"JSON_GOSUND_SP112_V34" => '{"NAME":"Gosund SP112 v3.4","GPIO":[56,0,57,0,132,134,0,0,131,30,21,0,0],"FLAG":4,"BASE":18}',
		"JSON_GOSUND_INCAN3" => '{"NAME":"inCan3","GPIO":[32,0,320,0,0,224,0,0,161,225,160,0,0,0],"FLAG":0,"BASE":18}',
		"JSON_GOSUND_INCAN4" => '{"NAME":"inCan4","GPIO":[32,0,160,0,224,0,0,161,320,0,225,0,0,0],"FLAG":0,"BASE":18}',
		"JSON_NEO_COOLCAM_10A" => '{"NAME":"Neo Coolcam 10A","GPIO":[32,0,0,0,2720,2656,0,0,2624,320,224,0,0,0],"FLAG":0,"BASE":49}',
		"JSON_NEO_COOLCAM_16A" => '{"NAME":"NEO Coolcam NAS-WR07W-16A","GPIO":[32,0,0,0,2720,2656,1,1,2624,320,224,0,0,1],"FLAG":0,"BASE":18}',
		"JSON_SHELLY_1" => '{"NAME":"Shelly 1","GPIO":[0,0,0,0,21,82,0,0,0,0,0,0,0],"FLAG":0,"BASE":46}',
		"JSON_SHELLY_1PM" => '{"NAME":"Shelly 1PM","GPIO":[56,0,0,0,82,134,0,0,0,0,0,21,0],"FLAG":2,"BASE":18}',
		"JSON_SONOFF_4CH" => '{"NAME":"Sonoff 4CH","GPIO":[17,255,255,255,23,22,18,19,21,56,20,24,0],"FLAG":0,"BASE":7}',
		"JSON_SONOFF_BASIC" => '{"NAME":"Sonoff Basic","GPIO":[17,255,255,255,255,0,0,0,21,56,255,0,0],"FLAG":0,"BASE":1}',
		"JSON_SONOFF_BASIC_R3" => '{"NAME":"Sonoff Basic R3","GPIO":[17,255,0,255,255,0,255,255,21,56,0,0,255],"FLAG":0,"BASE":1}',
		"JSON_SONOFF_DUAL_R2" => '{"NAME":"Sonoff Dual R2","GPIO":[255,255,0,255,0,22,255,17,21,56,0,0,0],"FLAG":0,"BASE":39}',
		"JSON_SONOFF_MINI" => '{"NAME":"Sonoff Mini","GPIO":[17,0,0,0,9,0,0,0,21,56,0,0,255],"FLAG":0,"BASE":1}',
		"JSON_SONOFF_S26" => '{"NAME":"Sonoff S26","GPIO":[17,255,255,255,0,0,0,0,21,56,0,0,0],"FLAG":0,"BASE":8}',
		"JSON_SONOFF_SV" => '{"NAME":"Sonoff SV","GPIO":[17,255,0,255,255,255,0,0,21,56,255,0,0],"FLAG":1,"BASE":3}',
	];
    /**
     * @var array<string, string>
     */
	public static array $DEFINES = [];
	
	public static function init(): void
    {
		if(empty(self::$DEFINES) && file_exists(GUI_SOURCE_DIR . "/template_boards.json"))
		{
			if($templateJsons = json_decode(@file_get_contents(GUI_SOURCE_DIR . "/template_boards.json")))
			{
				$tmp = [];
				foreach($templateJsons as $templateJson)
				{
					$index = strtoupper(preg_replace("/[^0-9A-z]+/", "_", $templateJson->NAME));
					$tmp[$index] = json_encode($templateJson);
				}
				if(!empty($tmp))
				{
					ksort($tmp);
					self::$DEFINES = $tmp;
				}
			}
		}
		if(empty(self::$DEFINES))
		{
			self::$DEFINES = self::DEFINES;
		}
	}
}
