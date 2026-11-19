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
	
	/**
	 * @return array<mixed>
	 */
	public static function getArrayFromCppFile(string $filename, string $enumname): array
	{
		return self::getArrayFromSource(GUI_SOURCE_DIR, $filename, $enumname);
	}

	/**
	 * Enum z pliku nagłówkowego w źródłach firmware wskazanego katalogu (np. klonu trybu po synchronizacji).
	 *
	 * @return array<mixed>
	 */
	public static function getArrayFromSource(string $sourceDir, string $filename, string $enumname): array
	{
		$result = $match = [];
		$file = (string) @file_get_contents($sourceDir . "/src/" . $filename . ".h");
		if(preg_match("/enum\s+" . $enumname . "[^{]+{([^}]+)}/sm", $file, $match))
		{
			$result = EnumCpp::makeArrayFromEnum($match[1]);
		}
		return is_array($result) ? $result : [];
	}
	
}

