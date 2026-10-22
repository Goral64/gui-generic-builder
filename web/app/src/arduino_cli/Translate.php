<?php

namespace arduino_cli;

use RuntimeException;
use function file_exists;
use function file_get_contents;
use function is_array;
use function is_string;
use function json_decode;
use function str_replace;
use const LANG_DIR;
class Translate
{
	private static ?Translate $instance = null;
	private array $translations = [];
	/**
	 * Tłumaczenia angielskie — zastępcze dla języków innych niż polski (klucz to tekst polski)
	 *
	 * @var array<mixed>
	 */
	private array $fallback = [];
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
		if($this->lang != 'pl' && $this->lang != 'en')
		{
			$fallback = json_decode((string)file_get_contents($languageDir . '/en.json'), true);
			$this->fallback = is_array($fallback) ? $fallback : [];
		}
	}
	public function addTranslation(string $key, string $value): void
	{
		$this->translations[$key] = $value;
	}
	public function getTranslation(string $key): string
	{
		$translation = $this->translations[$key] ?? '';
		$fallback = $this->fallback[$key] ?? '';

		return $translation !== '' ? $translation : (is_string($fallback) ? $fallback : '');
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
		return (string)str_replace(['"', "'"], ['&quot;', '&#39;'], $translation);
	}
	if(!str_contains($tekst, "_DET"))
	{
		return (string)str_replace(['"', "'"], ['&quot;', '&#39;'], $tekst);
	}
	return "";
}
