<?php

declare(strict_types=1);

namespace Tests\Unit\ArduinoCli;

use arduino_cli\AlertHtml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Filtr HTML komunikatów „alertOn” i „alertOff”: dozwolone znaczniki, atrybuty, linki, próby wstrzyknięcia kodu.
 */
final class AlertHtmlTest extends TestCase
{
    #[DataProvider('przypadki')]
    public function testFiltr(string $html, string $expected): void
    {
        self::assertSame($expected, AlertHtml::filter($html));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function przypadki(): iterable
    {
        yield 'zwykły tekst bez zmian' => [
            "Wyłączenie tej opcji wyłączy aktualizację firmware przez HTTP. It's \"ok\" > 5",
            "Wyłączenie tej opcji wyłączy aktualizację firmware przez HTTP. It's \"ok\" > 5",
        ];
        yield 'dozwolone znaczniki' => [
            'Tylko <b>ESP32</b>.<br>Piny:<ul><li>CS=<code>GPIO5</code></li><li><i>IRQ</i>=GPIO4</li></ul>',
            'Tylko <b>ESP32</b>.<br>Piny:<ul><li>CS=<code>GPIO5</code></li><li><i>IRQ</i>=GPIO4</li></ul>',
        ];
        yield 'wielkość liter i br z ukośnikiem' => ['<B>a</B><BR/><Strong>b</Strong>', '<b>a</b><br><strong>b</strong>'];
        yield 'atrybuty usuwane' => [
            '<b onclick="alert(1)" style="color:red" class="x">a</b>',
            '<b>a</b>',
        ];
        yield 'niedozwolony znacznik — zostaje treść' => ['<div><span>a</span> <h1>b</h1></div>', 'a b'];
        yield 'obrazek z onerror' => ['x<img src=x onerror=alert(1)>y', 'xy'];
        yield 'script i style z treścią' => ['a<script>alert(1)</script><style>b{}</style>c', 'ac'];
        yield 'script na początku' => ['<script>alert(1)</script>a', 'a'];
        yield 'svg i iframe' => ['<svg onload=alert(1)><circle r="1"/>s</svg><iframe src="//x"></iframe>k', 'sk'];
        yield 'link http(s)' => [
            "<a href='https://forum.supla.org/viewforum.php?f=130&x=1' onclick='x()'>forum</a>",
            '<a href="https://forum.supla.org/viewforum.php?f=130&amp;x=1" target="_blank" rel="noopener noreferrer">forum</a>',
        ];
        yield 'link javascript' => ['<a href="javascript:alert(1)">x</a>', 'x'];
        yield 'link javascript z odstępami' => ["<a href=\" java\tscript:alert(1)\">x</a>", 'x'];
        yield 'link data i względny' => ['<a href="data:text/html,x">a</a><a href="/set-panel">b</a><a>c</a>', 'abc'];
        yield 'znak mniejszości i ampersand w tekście' => ['temp < 5 & wilg > 60', 'temp &lt; 5 &amp; wilg &gt; 60'];
        yield 'encje' => ['a &lt;b&gt; &amp; c', 'a &lt;b&gt; &amp; c'];
        yield 'niedomknięty znacznik' => ['<b>a', '<b>a</b>'];
        yield 'komentarz' => ['a<!-- <script>x</script> -->b', 'ab'];
        yield 'frameset' => ['<frameset><frame src="x"></frameset>', ''];
        yield 'zamknięcie body' => ['a</body></html><img src=x onerror=alert(1)><b>c</b>', 'a<b>c</b>'];
    }
}
