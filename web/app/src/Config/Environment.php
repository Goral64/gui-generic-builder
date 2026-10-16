<?php
/**
 * GUI-Generic Builder
 * Environment.php
 * @author Goral64
 * @create 18.02.2025 20:50
 */

namespace Config;

use App\Settings\Settings;
use App\Sources\SourceMode;

use function define;
use function defined;
use function preg_replace;
use function str_replace;

use const FORK;

/**
 * Environment
 */
final class Environment
{
    private const string GITHUB_BASE = 'https://github.com';
    private const string RAW_BASE    = 'https://raw.githubusercontent.com';

    public static function init(): void
    {
        if(!defined("FORK")) {
            define("FORK", false);
        }
        if(!defined("TEST")) {
            define("TEST", false);
        }
        if(TEST) {
            define("TIMEOUT", Settings::getInt('compile.timeout_test'));
        }
        else {
            define("TIMEOUT", Settings::getInt('compile.timeout'));
        }
        define("PRODUCTION", true);
        define("BASH_EXT", ".sh");
        // Źródła, klucze ustawień i zapisane wersje bieżącego trybu (/, /test, /fork, /fork-test) — App\Sources\SourceMode
        $mode = SourceMode::current();
        self::defineGitConstants($mode->guiVersionKey(), $mode->directory(), $mode->repositoryKey(), $mode->branchKey(), $mode->tokenKey(), $mode->jsonVersionKey());
    }

    private static function defineGitConstants(string $guiVer, string $dirName, string $repositoryKey, string $branchKey, string $tokenKey, string $jsonVer): void
    {
        $github = Settings::get($repositoryKey);
        // Adres raw bez ewentualnej końcówki .git (repozytorium można podać z nią lub bez niej)
        $host = str_replace(self::GITHUB_BASE, self::RAW_BASE, (string) preg_replace('/\.git$/', '', $github));
        $branch = Settings::get($branchKey);
        $token = Settings::get($tokenKey);
        define("BRANCH", $branch);
        define("GUI_VER", $guiVer);
        define("GUI_SOURCE_DIR", Paths::getDataDir() . "/github/$dirName");
        define("GITHUB", $github);
        define("GITHUB_TOKEN", $token);
        define("PLATFORMIO", "$host/$branch/platformio.ini");
        define("BUILDER_JSON", "$host/$branch/builder.json");
        define("TEMPLATES_JSON", "$host/$branch/template_boards.json");
        define("JSON_VER", $jsonVer);
    }
}
