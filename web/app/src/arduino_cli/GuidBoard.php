<?php

namespace arduino_cli;

use App\Firmware\FlashSizes;
use App\Firmware\Guid;
use App\Firmware\Hash;

use App\Sources\OrderPath;
use App\Sources\SourceMode;
use App\View\Fragments;

class GuidBoard
{
    use BoardTrait;

    private string $success = '';
    private string $errors = '';
    protected array $options = [];
    protected $flashSize = null;
    /** Kompilator zamówienia (arduino / platformio) — formularz ustawia go przy ponowieniu przez GUID */
    protected string $compiler = 'arduino';
    protected $cpu = null;
    // Tryb, z którego pochodzi zamówienie (/, /test, /fork, /fork-test)
    protected ?SourceMode $orderMode = null;
    /** @var list<string|array<string, mixed>> teksty (ze znakami nowego wiersza) albo pozycje szablonu fragment/details */
    protected array $details = [];
    /** @var list<string> wiersze pod tytułem komunikatu (GUID) */
    protected array $headerLines = [];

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
                $this->success = T('guid.board');
                $this->headerLines = [Guid::format($guid,true)];
            }
            else
            {
                $this->errors = T('guid.not_found');
                $this->headerLines = [$guid];
            }
        }
        else
        {
            $this->errors = T('guid.invalid');
            $this->headerLines = [$guid];
            $this->details[] = T('guid.format') . "\n" . T('guid.example_hyphens') . "\n";
            $this->details[] = ['type' => 'strong', 'text' => '599b1630-2f0c-7db5-11ce-75fe16523045'];
            $this->details[] = T('guid.example_plain') . "\n";
            $this->details[] = ['type' => 'strong', 'text' => '599b16302f0c7db511ce75fe16523045'];
        }
        if(!empty($this->success))
        {
            $mode = $this->orderMode ?? SourceMode::current();
            $result = ["success" => Fragments::message(Fragments::OK, $this->success, $this->headerLines), "options" => $this->options,
                "details" => $this->renderDetails(),
                "cpu" => \json_decode(Board::getBoardCpu($this->cpu, true)), "cpuFreq" => \json_decode(Board::getCpuFrequency($this->cpu, true)),
                "flashSize" => \json_decode(FlashSizes::getFlashSizes($this->cpu, true)), "flashSizeSelected" => $this->flashSize ?? "",
                "boardGuid" => $this->cpu,
                "compiler" => $this->compiler,
                // Zamówienie z innego trybu — formularz przechodzi na stronę tamtego trybu albo pokazuje błąd
                "mode" => $mode->value,
                "modeUrl" => $mode->urlPrefix() . "/",
                "modeError" => F('guid.mode_unavailable', ['mode' => $mode->urlPrefix() . "/"]),
                "modeReady" => $mode->isReady(DATA_DIR),
                // Układ płytki z GUID — formularz blokuje opcje na nim niedostępne
                "soc" => BoardCatalog::current()->soc(is_string($this->cpu) ? $this->cpu : ""),
            ];
        }
        else if(!empty($this->errors))
        {
            $result = ["error" => Fragments::message(Fragments::ERROR, $this->errors, $this->headerLines),
                "details" => $this->renderDetails()];
        }
        return $result;
    }

    private function renderDetails(): string
    {
        $items = [];
        foreach($this->details as $detail)
        {
            $items[] = is_array($detail) ? $detail : ['type' => 'text', 'text' => $detail];
        }

        return Fragments::details($items);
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
                $this->details[] = T('guid.waiting_again');
            }
            else if(glob(DATA_DIR . '/*_' . $guid . '.sh.run'))
            {
                $this->details[] = T('guid.building_again');
            }
            else
            {
                $this->details[] = T('guid.built', ['date' => date("Y-m-d H:i",$stored->generatedAt ?? time())]) . "\n";
                $this->details[] = sprintf("GUI-Generic: %s, Builder: %s, Board %s: %s, " . T('guid.language') . ": %s",
                    substr($path->gv ?? '', 1),
                    substr($path->bv ?? '', 1),
                    $build->getMode(), $build->getBoardVersion(),
                    $path->lang ?? '',
                    ) . "\n";
            }
            $this->flashSize = $build->getFlashSize();
            $this->compiler = $build->usesPlatformio() ? 'platformio' : 'arduino';
            $this->cpu = Board::getBoardIdFromBuildBoard($build->getBoard());
            // Opcje wycofane z builder.json: następca (pole „replaces”) albo ostrzeżenie — formularz pomija opcje bez
            // checkboxa, więc bez tego znikałyby po cichu (np. SUPLA_CCT włączone do SUPLA_RGBW)
            $options = Options::get();
            $carried = StoredOptions::resolve(
                $build->getOptions(),
                $options->getFormOptions(),
                $options->getReplacements(),
                [...GUI_DEF_FLAGS, 'TEMPLATE_BOARD_JSON', Build::PLATFORMIO_OPTION],
            );
            foreach($carried->checked as $option)
            {
                $this->options[] = ["name" => $option, "checked" => true];
            }
            foreach($carried->replaced as $old => $new)
            {
                $this->details[] = T('guid.option_replaced', ['old' => $old, 'new' => $new]) . "\n";
            }
            if($carried->missing !== [])
            {
                $this->details[] = T('guid.options_removed', ['options' => implode(", ", $carried->missing)]) . "\n";
            }
        }
        else
        {
            if(glob(DATA_DIR . '/*_' . $guid . '.sh'))
            {
                $this->details[] = T('guid.waiting_first');
            }
            else if(glob(DATA_DIR . '/*_' . $guid . '.sh.run'))
            {
                $this->details[] = T('guid.building_first');
            }
            else
            {
                $result = false;
            }
        }
        return $result;
    }

}