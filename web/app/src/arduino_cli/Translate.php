<?php

namespace arduino_cli;

use Symfony\Contracts\Translation\TranslatorInterface;

use function is_scalar;
use function str_replace;

/**
 * Tłumaczenia starego kodu: F() na translatorze Symfony (translations/messages+intl-icu.<język>.yaml).
 * Nazwy sekcji opcji z builder.yaml dochodzą w czasie działania (addTranslation) i mają pierwszeństwo.
 */
class Translate
{
	private static ?TranslatorInterface $translator = null;
	/** @var array<string, string> */
	private static array $runtime = [];

	public static function setTranslator(TranslatorInterface $translator): void
	{
		self::$translator = $translator;
	}

	public static function addTranslation(string $key, string $value): void
	{
		if($value !== '')
		{
			self::$runtime[$key] = $value;
		}
	}

	/**
	 * @param array<string, string|int> $params parametry ICU ({nazwa})
	 */
	public static function trans(string $id, array $params = []): string
	{
		if(isset(self::$runtime[$id]))
		{
			return self::$runtime[$id];
		}

		// Przed uruchomieniem kontenera (start jądra) — identyfikator bez tłumaczenia
		return self::$translator?->trans($id, $params) ?? $id;
	}
}

/**
 * Tekst w języku strony do wstawienia w HTML budowany w PHP (cudzysłów i apostrof jako encje).
 * Szablony Twig używają filtra |trans.
 *
 * @param mixed $id klucz tłumaczenia albo wartość z danych (np. funkcja GPIO) — bez tłumaczenia zwracana bez zmian
 * @param array<string, string|int> $params parametry ICU ({nazwa})
 */
function F(mixed $id, array $params = []): string
{
	$text = Translate::trans(is_scalar($id) ? (string)$id : '', $params);

	return str_replace(['"', "'"], ['&quot;', '&#39;'], $text);
}
