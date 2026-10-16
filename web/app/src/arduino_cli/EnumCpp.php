<?php

namespace arduino_cli;

/**
 * @author Goral64
 */
class EnumCpp
{
	
	public static function makeArrayFromEnum($enumString)
	{
		$enum = $m = [];
		$enumArray = explode("\n", $enumString);
		$index = 0;
		foreach($enumArray as $enumLine)
		{
			if(\preg_match("/\s*([^\s]+)\s*=\s*(-*\d+),*/", $enumLine, $m))
			{
				$enum[$m[2]] = $m[1];
				$index = $m[2];
			}
			else if(\preg_match("/\s*([^\s]+)\s*,*/", $enumLine, $m))
			{
				$index++;
				$enum[$index] = $m[1];
			}
		}
		return $enum;
	}
	
	public static function getArrayFromCppFile($filename, $enumname)
	{
		$result = $match = [];
		$file = file_get_contents(GUI_SOURCE_DIR . "/src/" . $filename . ".h");
		if(preg_match("/enum\s+" . $enumname . "[^{]+{([^}]+)}/sm", $file, $match))
		{
			$result = EnumCpp::makeArrayFromEnum($match[1]);
		}
		return $result;
	}
	
}

