<?php

namespace arduino_cli;

use App\Sources\BuilderFile;
use App\Translation\OptionTexts;
use Config\Languages;

use function array_keys;
use function array_merge;
use function array_unique;
use function explode;
use function is_array;
use function is_string;
use function str_replace;

class Options
{
    /** @var array<string, string[]> */
    private array $opts = [
        "default" => [
            "ATOMIC_FS_UPDATE",
            "MIMETYPE_MINIMAL",
            "BEARSSL_SSL_BASIC",
            "NDEBUG",
            "FP_IN_IRON",
            "VTABLES_IN_FLASH",
            "PIO_FRAMEWORK_ARDUINO_ESPRESSIF_SDK22x_190703",
            "PIO_FRAMEWORK_ARDUINO_LWIP2_HIGHER_BANDWIDTH_LOW_FLASH",
        ],
    ];
    /** @var array<string, string[]> */
    private $prefered = [];
    private $registered = [];
    private $available = [];
    private $availableOptions = [];
    private $diffOptions = [];
    private $new = [];
    private $test = [];
    private $tip = [];
    private $alertOn = [];
    private $alertOff = [];
    private $config = [];
    private $depOn = [];
    private $depOff = [];
    private $depRel = [];
    private $depOpt = [];
    private $build = [];
    // Opcje dostępne tylko na wybranych układach (pole „soc” w builder.json)
    private ?SocRules $socRules = null;
    // Opcje wycofane z builder.json => następca (pole „replaces” przy następcy)
    /** @var array<string, string> */
    private array $replacements = [];
    private ?BoardDeclarations $boardDeclarations = null;
    // Tabele partycji firmware (sekcja PARTITIONS w builder.yaml)
    private ?PartitionDeclarations $partitionDeclarations = null;
    // Opcje dostępne tylko z wybranymi tabelami partycji firmware (pole „partitions” w builder.yaml)
    private ?PartitionRules $partitionRules = null;
    private static $instances = [];

    protected function __construct()
    {
        $this->setRegistered();
        $this->setAvailable();
    }

    protected function __clone()
    {
    }

    public static function get(): Options
    {
        $cls = static::class;
        if(!isset(self::$instances[$cls])) {
            self::$instances[$cls] = new self();
        }

        return self::$instances[$cls];
    }

    /** @return array<string, string[]> */
    public function getOpts(): array
    {
        return $this->opts;
    }

    public function getPrefered()
    {
        return $this->prefered;
    }

    public function getAvailable()
    {
        return $this->available;
    }

    public function getAvailableOptions()
    {
        return $this->availableOptions;
    }

    public function getNew()
    {
        return $this->new;
    }

    public function getTest()
    {
        return $this->test;
    }

    public function getDepOn()
    {
        return $this->depOn;
    }

    public function getDepOff()
    {
        return $this->depOff;
    }

    public function getDepRel()
    {
        return $this->depRel;
    }

    public function getDepOpt()
    {
        return $this->depOpt;
    }

    /**
     * @return array<string, string> opcja wycofana => następca
     */
    public function getReplacements(): array
    {
        return $this->replacements;
    }

    /**
     * Opcje, które mają checkbox w formularzu (builder.json i platformio.ini) oraz taktowanie.
     *
     * @return list<string>
     */
    public function getFormOptions(): array
    {
        $options = ['FCPU160'];
        foreach(is_array($this->available) ? $this->available : [] as $category) {
            foreach(is_array($category) ? array_keys($category) : [] as $name) {
                $options[] = (string)$name;
            }
        }

        return $options;
    }

    /**
     * Układy obsługiwane przez firmware bieżącego trybu (sekcja BOARDS w builder.json; bez niej dotychczasowa lista).
     */
    public function getBoardDeclarations(): BoardDeclarations
    {
        return $this->boardDeclarations ?? BoardDeclarations::fromConfig([]);
    }

    /**
     * Tabele partycji firmware bieżącego trybu (sekcja PARTITIONS w builder.yaml).
     */
    public function getPartitionDeclarations(): PartitionDeclarations
    {
        return $this->partitionDeclarations ?? PartitionDeclarations::fromConfig([]);
    }

    public function getPartitionRules(): PartitionRules
    {
        return $this->partitionRules ?? PartitionRules::fromConfig([]);
    }

    public function getSocRules(): SocRules
    {
        return $this->socRules ?? new SocRules();
    }

    public function getTip($optionValue)
    {
        if(isset($this->tip[$optionValue])) {
            return $this->tip[$optionValue];
        }
        return "";
    }

    public function getAlertOn()
    {
        return $this->alertOn;
    }

    public function getAlertOff()
    {
        return $this->alertOff;
    }

    public function getBuild(): array
    {
        return $this->build;
    }

    public function setAvailable(): void
    {
        $this->available = [];
        foreach($this->registered as $category => $options) {
            if(count($options)) {
                foreach($options as $name => $value) {
                    if(in_array($name, $this->availableOptions)) {
                        $this->available[$category][$name] = $value;
                        $this->diffOptions[] = $name;
                    }
                }
            }
        }
        $this->diffOptions = array_diff($this->availableOptions, $this->diffOptions);
        if(count($this->diffOptions)) {
            foreach($this->diffOptions as $option) {
                if(!is_array($option)) {
                    $this->available[F("TEST")][$option] = F($option);
                }
                else {
                    $this->available[F("TEST")] = $option;
                }
            }
        }
        $this->availableOptions[] = "FCPU160";
    }

    /**
     * @param array<mixed>|null $config zawartość pliku opisu opcji (builder.yaml / builder.json)
     */
    protected function setRegisteredFromConfig(?array $config): void
    {
        $this->config = $config ?? [];
        if(isset($this->config["Opis struktury"])) {
            unset($this->config["Opis struktury"]);
        }
        if(isset($this->config["SECTIONS"])) {
            foreach($this->config["SECTIONS"] as $section => $sectionName) {
                // builder.yaml: pl i en; pozostałe języki — tłumaczenia buildera (domena options)
                $names = is_array($sectionName) ? $sectionName : [];
                $lang = Languages::getCurrentLanguage();
                $name = $lang === 'pl' ? ($names['pl'] ?? $names['en'] ?? '') : ($names['en'] ?? $names['pl'] ?? '');
                if($lang !== 'pl' && $lang !== 'en' && is_string($name) && $name !== '') {
                    $name = Translate::option($name, $lang);
                }
                if(is_string($section)) {
                    Translate::addTranslation($section, is_string($name) ? $name : "");
                }
            }
            unset($this->config["SECTIONS"]);
        }
        // Układy obsługiwane przez firmware (sekcja BOARDS) — nie są opcjami formularza
        $this->boardDeclarations = BoardDeclarations::fromConfig($this->config);
        unset($this->config[BoardDeclarations::SECTION]);
        // Tabele partycji firmware (sekcja PARTITIONS) — pozycje listy pamięci FLASH, nie opcje formularza
        $this->partitionDeclarations = PartitionDeclarations::fromConfig($this->config);
        unset($this->config[PartitionDeclarations::SECTION]);
        $this->socRules = SocRules::fromConfig($this->config);
        $this->partitionRules = PartitionRules::fromConfig($this->config);
        if(!empty($this->config["opts"] ?? [])) {
            $this->opts["default"] = $this->config["opts"];
        }
        $boxOpts = [];
        foreach($this->config as $boxName => $boxContent) {
            if($boxName == "SECTIONS" || $boxName == "version") {
                continue;
            }
            if($boxName == "opts") {
                $boxOpts = $boxContent;
                continue;
            }
            $this->registered[F($boxName)] = [];
            foreach($boxContent as $optionValue => $optionData) {
                if($optionValue == "opts") {
                    continue;
                }
                // Ensure $optionData["opts"] is an array, not a string
                $optsToMerge = $optionData["opts"] ?? [];
                if(is_string($optsToMerge)) {
                    $optsToMerge = [$optsToMerge];
                }
                $this->opts[$optionValue] = array_unique(
                    array_merge($this->opts["default"], $boxOpts, $optsToMerge)
                );
                if(isset($optionData["opts"])) {
                    unset($optionData["opts"]);
                }
                if(isset($optionData["defOn"]) && $optionData["defOn"]) {
                    $this->prefered[] = $optionValue;
                }
                if(isset($optionData["new"]) && $optionData["new"]) {
                    $this->new[] = $optionValue;
                }
                if(isset($optionData["test"]) && $optionData["test"]) {
                    $this->test[] = $optionValue;
                }
                if(isset($optionData["depOn"]) && $optionData["depOn"]) {
                    $this->depOn[$optionValue] = $optionData["depOn"];
                }
                if(isset($optionData["depOff"]) && $optionData["depOff"]) {
                    $this->depOff[$optionValue] = $optionData["depOff"];
                }
                if(isset($optionData["depRel"]) && $optionData["depRel"]) {
                    $this->depRel[$optionValue] = $optionData["depRel"];
                }
                if(isset($optionData["depOpt"]) && $optionData["depOpt"]) {
                    $this->depOpt[$optionValue] = $optionData["depOpt"];
                }
                $replaces = is_array($optionData) ? ($optionData["replaces"] ?? null) : null;
                if(is_array($replaces)) {
                    foreach($replaces as $replaced) {
                        if(is_string($replaced) && $replaced !== '' && is_string($optionValue)) {
                            $this->replacements[$replaced] = $optionValue;
                        }
                    }
                }
                if(isset($optionData["build"]) && $optionData["build"]) {
                    $this->build[] = $optionValue;
                }
                if(Languages::getCurrentLanguage() == "pl") {
                    $this->registered[F($boxName)][$optionValue] = $optionData["name"] ?? '';
                    // $translate->addTranslation($optionValue, $optionData["name"] ?? '');
                    if(isset($optionData["desc"])) {
                        $this->tip[$optionValue] = $optionData["desc"] ?? '';
                        // $translate->addTranslation($optionValue . "_DET", $optionData["desc"]);
                    }
                    if(isset($optionData["alertOn"])) {
                        $this->alertOn[$optionValue] = $this->alertHtml($optionData["alertOn"]);
                        // $translate->addTranslation($optionValue . "_ALERT_DET", $optionData["alert"]);
                    }
                    if(isset($optionData["alertOff"])) {
                        $this->alertOff[$optionValue] = $this->alertHtml($optionData["alertOff"]);
                        // $translate->addTranslation($optionValue . "_ALERT_DET", $optionData["alertOff"]);
                    }
                }
                else {
                    // builder.yaml ma tylko pl i en: tekst angielski (bez niego polski — opcja bez nazwy trafiałaby
                    // do sekcji testowej), w pozostałych językach jego tłumaczenie z buildera (domena options)
                    $lang = Languages::getCurrentLanguage();
                    $data = is_array($optionData) ? $optionData : [];
                    $text = static function(string $field) use ($data, $lang): ?string {
                        $source = OptionTexts::source($data, $field);

                        return $source === null || $lang === 'en' ? $source : Translate::option($source, $lang);
                    };
                    if(($name = $text('name')) !== null) {
                        $this->registered[F($boxName)][$optionValue] = $this->sanityDesc($name);
                    }
                    if(($desc = $text('desc')) !== null) {
                        $this->tip[$optionValue] = $this->sanityDesc($desc);
                    }
                    if(($alertOn = $text('alertOn')) !== null) {
                        $this->alertOn[$optionValue] = $this->sanityDesc($this->alertHtml($alertOn));
                    }
                    if(($alertOff = $text('alertOff')) !== null) {
                        $this->alertOff[$optionValue] = $this->sanityDesc($this->alertHtml($alertOff));
                    }
                }
            }
        }
    }

    // Komunikaty alertOn/alertOff trafiają do okna SweetAlert jako HTML — zostają tylko dozwolone znaczniki
    private function alertHtml(mixed $text): string
    {
        return AlertHtml::filter(is_string($text) ? $text : '');
    }

    private function sanityDesc($desc): string
    {
        return str_replace("'", "´", (string)$desc);
    }

    public function setRegistered(): void
    {
        $this->registered = [];
        $gitVer = $localVer = BUILDER_VERSION;
        // Plik opisu opcji ze źródeł trybu: builder.yaml albo builder.json
        $config = BuilderFile::fromDir(GUI_SOURCE_DIR);
        if(!empty($config["version"])) {
            $gitVer = $config["version"];
        }
        [$x, $y, $z] = explode(".", $gitVer);
        $gitVer = $x * 1000000 + $y * 10000 + $z * 100;
        $localConfig = BuilderFile::parse((string) @file_get_contents(SRC_DIR . "/builder.json"), SRC_DIR . "/builder.json");
        if(!empty($localConfig["version"])) {
            $localVer = $localConfig["version"];
        }
        [$x, $y, $z] = explode(".", $localVer);
        $localVer = $x * 1000000 + $y * 10000 + $z * 100;
        if($localVer > $gitVer) {
            $config = $localConfig;
        }
        $this->setRegisteredFromConfig($config);
        $platformio = @file_get_contents(GUI_SOURCE_DIR . "/platformio.ini");
        $this->availableOptions = [];
        if(preg_match_all("/-D (SUPLA_\S+)/", $platformio, $this->availableOptions)) {
            $this->availableOptions = array_unique($this->availableOptions[1]);
        }
    }
}
