<?php

namespace arduino_cli;

use App\Firmware\Soc;

use function is_string;
use function json_encode;
use function str_contains;
/**
 * @author Goral64
 */
trait BoardTrait
{
	
	public static function getBoardCpu($boardId, $json = false)
	{
		$result = (new self())->getValidBoardCpu($boardId);
		return $json ? json_encode($result) : $result;
	}
	
	public static function getCpuFrequency($boardId, $json = false)
	{
		$result = (new self())->getValidCpuFrequency($boardId);
		return $json ? json_encode($result) : $result;
	}
	
	public static function getFlashSizes($boardId, $json = false)
	{
		$result = (new self())->getValidFlashSizes($boardId);
		return $json ? json_encode($result) : $result;
	}
	
	public static function changeBoard($boardId, $json = false)
	{
		$result = (new self())->getBoardOptions($boardId);
		return $json ? json_encode($result) : $result;
	}
	
	/**
	 * Etykieta układu (np. „ESP32-C3”) → płytka (FQBN) i odwrotnie — z katalogu płytek (deklaracje builder.json
	 * trybu, zapasowo dotychczasowe płytki); nieznana wartość wraca bez zmian.
	 */
	public function translateBoard($boardId)
	{
		if(!is_string($boardId) || $boardId === '') {
			return $boardId;
		}
		$catalog = BoardCatalog::current();
		if(!str_contains($boardId, ':')) {
			return $catalog->fqbnForSoc(Soc::of($boardId)) ?? $boardId;
		}
		$soc = $catalog->soc($boardId);

		return $soc === '' ? $boardId : Soc::label($soc);
	}

}
