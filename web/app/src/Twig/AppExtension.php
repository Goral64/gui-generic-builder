<?php

namespace App\Twig;

use App\Monitoring\BuildSource;
use Config\Languages;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

use function arduino_cli\F;
use function number_format;

/**
 * Rejestruje funkcję F() (tłumaczenia), flagę i nazwę języka jako funkcje Twig oraz filtry: rozmiar pliku, źródło zlecenia kompilacji.
 */
class AppExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('F', F(...)),
            new TwigFunction('language_flag', Languages::flag(...)),
            new TwigFunction('language_name', Languages::name(...)),
        ];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('rozmiar', self::size(...)),
            new TwigFilter('zrodlo_kompilacji', BuildSource::label(...)),
        ];
    }

    /**
     * Rozmiar w bajtach jako „587 kB” / „1,2 MB”.
     */
    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => number_format($bytes / 1048576, 1, ',', ' ') . ' MB',
            $bytes >= 1024 => number_format($bytes / 1024, 0, ',', ' ') . ' kB',
            default => $bytes . ' B',
        };
    }
}
