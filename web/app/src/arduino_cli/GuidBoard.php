<?php

namespace arduino_cli;

use App\Sources\OrderPath;
use App\Sources\SourceMode;

use page\Html;

class GuidBoard
{
    use BoardTrait;

    private string $success = '';
    private string $errors = '';
    protected array $options = [];
    protected $flashSize = null;
    protected $cpu = null;
    // Tryb, z którego pochodzi zamówienie (/, /test, /fork, /fork-test)
    protected ?SourceMode $orderMode = null;
    protected array $details = [];

    private static array $instances = [];

    public function __construct()
    {
    }

    protected function __clone()
    {
    }

    public static function get(): GuidBoard
    {
        $cls = static::class;
        if(!isset(self::$instances[$cls]))
        {
            self::$instances[$cls] = new self();
        }

        return self::$instances[$cls];
    }


    public static function verify(string $definition, $json = false)
    {
        $result = (new self())->verifyGuid($definition);
        return $json ? \json_encode($result) : $result;
    }

    protected function verifyGuid(string $guid): array
    {
        $result = [];
        if(Guid::verify($guid))
        {
            $guid = Guid::clean($guid);
            if($this->checkBoard($guid))
            {
                $this->success = F("Płytka wg podanego GUID:" . Html::br() . Html::br() . Guid::format($guid,true));
            }
            else
            {
                $this->errors = F("BŁĄD: Brak płytki o podanym GUID") . Html::br() . Html::br() . $guid;
            }
        }
        else
        {
            $this->errors = F("BŁĄD: Nieprawidłowy GUID") . Html::br() . Html::br() . $guid;
            $this->details[] = F("GUID powinien składać się z 32 znaków alfanumerycznych od 0 do 9 i od A do F (wielkość liter bez znaczenia)");
            $this->details[] = "\n" . F("Przykładowo z łącznikami:") . "\n<strong>599b1630-2f0c-7db5-11ce-75fe16523045</strong>\n" . F("lub bez łączników:")
                . "\n<strong>599b16302f0c7db511ce75fe16523045</strong>";
        }
        if(!empty($this->success))
        {
            $mode = $this->orderMode ?? SourceMode::current();
            $result = ["success" => Html::span($this->success, "style='color:green;'"), "options" => $this->options,
                "details" => Html::span(\nl2br(implode("", $this->details)), "style='font-size:15px;'"),
                "cpu" => \json_decode(Board::getBoardCpu($this->cpu, true)), "cpuFreq" => \json_decode(Board::getCpuFrequency($this->cpu, true)),
                "flashSize" => \json_decode(FlashSizes::getFlashSizes($this->cpu, true)), "flashSizeSelected" => $this->flashSize ?? "",
                "boardGuid" => $this->cpu,
                // Zamówienie z innego trybu — formularz przechodzi na stronę tamtego trybu albo pokazuje błąd
                "mode" => $mode->value,
                "modeUrl" => $mode->urlPrefix() . "/",
                "modeError" => sprintf(F("Zamówienie pochodzi z trybu %s, który jest niedostępny."), $mode->urlPrefix() . "/"),
                "modeReady" => $mode->isReady(DATA_DIR),
                // Układ płytki z GUID — formularz blokuje opcje na nim niedostępne
                "soc" => BoardCatalog::current()->soc(is_string($this->cpu) ? $this->cpu : ""),
            ];
        }
        else if(!empty($this->errors))
        {
            $result = ["error" => Html::span($this->errors, "style='color:red;'"),
                "details" => Html::span(\nl2br(implode("", $this->details)), "style='font-size:15px;'")];
        }
        return $result;
    }

    protected function checkBoard(string $guid): bool
    {
        $result = true;
        // Zamówienie z bazy (firmware_builds.serialized_build), zapasowo z dawnego pliku metas/
        $stored = Hash::getFromMetaFile($guid);
        if($stored !== null && $stored->build !== null)
        {
            $build = $stored->build;
            $path = OrderPath::parse($build->getOptionsHash());
            $this->orderMode = $path->mode ?? SourceMode::fromOrderPath($build->getOptionsHash());

            if(glob(DATA_DIR . '/*_' . $guid . '.sh'))
            {
                $this->details[] = F("Płytka oczekuje na nowe wygenerowanie.");
            }
            else if(glob(DATA_DIR . '/*_' . $guid . '.sh.run'))
            {
                $this->details[] = F("Płytka w trakcie nowego generowania.");
            }
            else
            {
                $this->details[] = sprintf(F("Płytka wygenerowana %s"),date("Y-m-d H:i",$stored->generatedAt ?? time())) . "\n";
                $this->details[] = sprintf("GUI-Generic: %s, Builder: %s, Board %s: %s, Kod języka: %s",
                    substr($path->gv ?? '', 1),
                    substr($path->bv ?? '', 1),
                    $build->getMode(), $build->getBoardVersion(),
                    $path->lang ?? '',
                    ) . "\n";
            }
            $this->flashSize = $build->getFlashSize();
            $this->cpu = Board::getBoardIdFromBuildBoard($build->getBoard());
            // Opcje wycofane z builder.json: następca (pole „replaces”) albo ostrzeżenie — formularz pomija opcje bez
            // checkboxa, więc bez tego znikałyby po cichu (np. SUPLA_CCT włączone do SUPLA_RGBW)
            $options = Options::get();
            $carried = StoredOptions::resolve(
                $build->getOptions(),
                $options->getFormOptions(),
                $options->getReplacements(),
                [...GUI_DEF_FLAGS, 'TEMPLATE_BOARD_JSON'],
            );
            foreach($carried->checked as $option)
            {
                $this->options[] = ["name" => $option, "checked" => true];
            }
            foreach($carried->replaced as $old => $new)
            {
                $this->details[] = sprintf(F("Opcja %s została zastąpiona przez %s."), $old, $new) . "\n";
            }
            if($carried->missing !== [])
            {
                $this->details[] = sprintf(F("UWAGA: zamówienie zawiera opcje, których już nie ma: %s."), implode(", ", $carried->missing)) . "\n";
            }
            // Taktowanie nie jest opcją zamówienia (FCPU160 zamienia się na ,xtal=160), a formularz po wczytaniu GUID
            // odznacza wszystkie checkboxy — bez tego ponowienie zamówienia 160 MHz dawało 80 MHz i inny GUID
            if($build->getMode() === CPU::ESP8266)
            {
                $this->options[] = ["name" => "FCPU160", "checked" => $build->getFCPU() !== ""];
            }
        }
        else
        {
            if(glob(DATA_DIR . '/*_' . $guid . '.sh'))
            {
                $this->details[] = F("Płytka oczekuje na pierwsze wygenerowanie.");
            }
            else if(glob(DATA_DIR . '/*_' . $guid . '.sh.run'))
            {
                $this->details[] = F("Płytka w trakcie pierwszego generowania.");
            }
            else
            {
                $result = false;
            }
        }
        return $result;
    }

}