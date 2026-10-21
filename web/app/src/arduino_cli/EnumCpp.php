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
			// Linie preprocesora (#ifdef, #else, #endif) i komentarze nie są elementami enuma;
			// przy #ifdef zostają wartości ze wszystkich gałęzi
			$enumLine = trim((string) preg_replace("#//.*$#", "", $enumLine));
			if($enumLine === "" || $enumLine[0] === "#")
			{
				continue;
			}
			if(\preg_match("/^([A-Za-z_]\w*)\s*=\s*(-?\d+)\s*,?$/", $enumLine, $m))
			{
				$enum[$m[2]] = $m[1];
				$index = $m[2];
			}
			else if(\preg_match("/^([A-Za-z_]\w*)\s*,?$/", $enumLine, $m))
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

