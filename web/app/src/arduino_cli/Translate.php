<?php

namespace arduino_cli;

use RuntimeException;
use function file_exists;
use function file_get_contents;
use function json_decode;
use function str_replace;
use const LANG_DIR;
class Translate
{
	private static ?Translate $instance = null;
	private array $translations = [];
	private string $lang = 'default';
	private function __construct(string $lang)
	{
		if($lang != 'default')
		{
			$this->lang = $lang;
			$this->loadTranslationsForLanguage();
		}
		elseif($this->lang == 'default')
		{
			$this->lang = 'pl';
			$this->loadTranslationsForLanguage();
		}
	}
	public static function get(string $lang = 'default'): Translate
	{
		if(self::$instance === null)
		{
			self::$instance = new self($lang);
		}
		return self::$instance;
	}
	private function loadTranslationsForLanguage(): void
	{
		$languageDir = LANG_DIR;
		$filePath = $languageDir . '/' . $this->lang . '.json';

		if(!file_exists($filePath))
		{
			throw new RuntimeException('Translation file not found for language: ' . $this->lang);
		}

		$data = file_get_contents($filePath);
		$translations = json_decode($data, true);

		if($translations === null)
		{
			throw new RuntimeException("Invalid JSON in file: $filePath");
		}

		$this->translations = $translations;
	}
	public function addTranslation(string $key, string $value): void
	{
		$this->translations[$key] = $value;
	}
	public function getTranslation(string $key): string
	{
		return $this->translations[$key] ?? '';
	}
	public function allTranslations(): array
	{
		return $this->translations;
	}
}
function F($tekst): string
{
	$translate = Translate::get();
	$translation = $translate->getTranslation($tekst);
	if(!empty($translation))
	{
		return (string)str_replace(['"', "'"], ['&quot;', '&acute;'], $translation);
	}
	if(!str_contains($tekst, "_DET"))
	{
		return (string)str_replace(['"', "'"], ['&quot;', '&acute;'], $tekst);
	}
	return "";
}

/**
 * Tekst w języku strony bez encji — dla szablonów Twig (App\View\Fragments), które escapują wartości same.
 */
function T(mixed $tekst): string
{
	$tekst = \is_scalar($tekst) ? (string)$tekst : '';
	$translation = Translate::get()->getTranslation($tekst);
	if(!empty($translation))
	{
		return (string)$translation;
	}
	return str_contains($tekst, "_DET") ? "" : $tekst;
}
