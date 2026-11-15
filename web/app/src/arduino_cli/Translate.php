<?php

namespace arduino_cli;

use App\Translation\OptionCatalog;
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
	 * Tekst z opisu opcji w języku strony (domena options, klucz = tekst angielski z builder.yaml).
	 * Brak tłumaczenia — tekst bez zmian.
	 */
	public static function option(string $text, string $language): string
	{
		$translated = self::$translator?->trans($text, [], OptionCatalog::DOMAIN, $language) ?? $text;

		return $translated === '' ? $text : $translated;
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

/**
 * Tekst w języku strony bez encji — dla szablonów Twig (App\View\Fragments), które escapują wartości same.
 *
 * @param mixed $id klucz tłumaczenia albo wartość z danych — bez tłumaczenia zwracana bez zmian
 * @param array<string, string|int> $params parametry ICU ({nazwa})
 */
function T(mixed $id, array $params = []): string
{
	return Translate::trans(is_scalar($id) ? (string)$id : '', $params);
}
