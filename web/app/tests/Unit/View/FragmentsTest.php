<?php

/**
 * Fragmenty HTML okna komunikatu: wartości z zamówienia (nazwa płytki, dziennik kompilacji) są escapowane,
 * a znaczniki pochodzą wyłącznie z szablonów.
 */

namespace Tests\Unit\View;

use App\View\Fragments;
use PHPUnit\Framework\TestCase;

final class FragmentsTest extends TestCase
{
    public function testMessageEscapesTitleAndLines(): void
    {
        $html = Fragments::message(Fragments::ERROR, 'Błąd <b>', ['<script>alert(1)</script>']);

        self::assertStringContainsString('<span class="msg-error">Błąd &lt;b&gt;', $html);
        self::assertStringContainsString('<br><br>&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
    }

    public function testOkMessageHasOwnClass(): void
    {
        self::assertStringContainsString('<span class="msg-ok">Gotowe</span>', Fragments::message(Fragments::OK, 'Gotowe'));
    }

    public function testTextKeepsLineBreaksAndEscapes(): void
    {
        $html = Fragments::text("GUID: 1\nJSON definition: {\"NAME\":\"<img src=x onerror=alert(1)>\"}");

        self::assertStringContainsString('<span class="msg-details">GUID: 1<br />', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function testFieldAndStrongItems(): void
    {
        $html = Fragments::details([
            ['type' => 'field', 'label' => 'Nazwa', 'value' => 'A & <b>B</b>'],
            ['type' => 'strong', 'text' => '599b1630'],
        ]);

        self::assertStringContainsString('Nazwa: <strong>A &amp; &lt;b&gt;B&lt;/b&gt;</strong><br>', $html);
        self::assertStringContainsString('<strong>599b1630</strong><br>', $html);
    }

    public function testGpioTableWithNoteAndEmptyCell(): void
    {
        $html = Fragments::details([[
            'type' => 'gpio',
            'columns' => 2,
            'rows' => [
                [['pin' => '00', 'function' => 'Relay 1', 'note' => null], ['pin' => '16', 'function' => '999', 'note' => 'brak obsługi!']],
                [['pin' => '01', 'function' => '<i>x</i>', 'note' => null], null],
            ],
        ]]);

        self::assertStringContainsString('<table class="json-board"><tr><th colspan="4">GPIO:</th></tr>', $html);
        self::assertStringContainsString('<td class="pin">#00</td><td>Relay 1</td>', $html);
        self::assertStringContainsString('<td>999 <em class="msg-unsupported">(brak obsługi!)</em></td>', $html);
        self::assertStringContainsString('<td>&lt;i&gt;x&lt;/i&gt;</td><td class="pin"></td><td></td></tr>', $html);
    }

    public function testSectionsTableAndCode(): void
    {
        $html = Fragments::details([
            ['type' => 'table', 'sections' => [
                ['title' => 'Przyciski analogowe', 'rows' => [['key' => '#Button 1:', 'value' => '250', 'note' => 'on']]],
                ['title' => 'MCP23017', 'rows' => [['key' => 'I2C:', 'value' => ' 0x20', 'note' => null]]],
            ]],
            ['type' => 'code', 'label' => 'Format JSON', 'suffix' => 'NEW (GUI Generic):', 'text' => '{"NAME":"x"}'],
        ]);

        self::assertStringContainsString('<tr><td colspan="2"><b>Przyciski analogowe:</b></td></tr><tr><td>#Button 1:</td><td>250 <em>(on)</em></td></tr>', $html);
        self::assertStringContainsString('<tr><td>I2C:</td><td> 0x20</td></tr>', $html);
        self::assertStringContainsString('<b>Format JSON</b> NEW (GUI Generic):<br>{&quot;NAME&quot;:&quot;x&quot;}<br>', $html);
    }

    public function testLogIsPlainText(): void
    {
        $html = Fragments::log("error: <b>x</b>\nexit status 1");

        self::assertSame("<pre class=\"msg-log\">error: &lt;b&gt;x&lt;/b&gt;\nexit status 1</pre>", trim($html));
    }

    public function testNoticePage(): void
    {
        $html = Fragments::render('notice', ['lang' => 'pl', 'title' => 'Przerwa techniczna', 'message' => 'Zapraszamy później.']);

        self::assertStringContainsString('<html lang="pl">', $html);
        self::assertStringContainsString('<h1>Przerwa techniczna</h1>', $html);
        self::assertStringContainsString('<p>Zapraszamy później.</p>', $html);
    }
}
