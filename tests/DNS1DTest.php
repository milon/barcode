<?php

namespace Milon\Barcode\Tests;

use Milon\Barcode\DNS1D;
use PHPUnit\Framework\TestCase;

class DNS1DTest extends TestCase
{
    /** @var DNS1D */
    private $dns1d;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dns1d = new DNS1D();
        $this->dns1d->setStorPath(sys_get_temp_dir());
    }

    public function testGetBarcodeSVGReturnsValidSvgForCode39(): void
    {
        $svg = $this->dns1d->getBarcodeSVG('TEST123', 'C39', 2, 30, 'black', true, false);

        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('</svg>', $svg);
        $this->assertStringContainsString('xml version', $svg);
        $this->assertStringContainsString('TEST123', $svg);
        $this->assertStringContainsString('<rect', $svg);
    }

    public function testGetBarcodeSVGInlineOmitsXmlDeclaration(): void
    {
        $svg = $this->dns1d->getBarcodeSVG('ABC', 'C39', 2, 30, 'black', true, true);

        $this->assertStringNotContainsString('<?xml', $svg);
        $this->assertStringContainsString('<svg', $svg);
    }

    public function testGetBarcodeHTMLReturnsValidHtmlForCode39(): void
    {
        $html = $this->dns1d->getBarcodeHTML('TEST', 'C39', 2, 30, 'black', 0);

        $this->assertStringContainsString('<div', $html);
        $this->assertStringContainsString('position:relative', $html);
        $this->assertStringContainsString('style="', $html);
    }

    public function testGetBarcodeSVGForEAN13(): void
    {
        $svg = $this->dns1d->getBarcodeSVG('5901234123457', 'EAN13', 2, 30, 'black', true, false);

        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('>5<', $svg);
        $this->assertStringContainsString('>901234<', $svg);
        $this->assertStringContainsString('>123457<', $svg);
        // Guard bars taller than digit bars
        $this->assertStringContainsString('height="30"', $svg);
        $this->assertMatchesRegularExpression('/height="19\.0/', $svg);
    }

    public function testGetBarcodeSVGForC128(): void
    {
        $svg = $this->dns1d->getBarcodeSVG('Code128', 'C128', 2, 30, 'black', true, false);

        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('Code128', $svg);
    }

    public function testSetStorPathReturnsThis(): void
    {
        $dns = new DNS1D();
        $result = $dns->setStorPath('/tmp');

        $this->assertSame($dns, $result);
    }

    public function testStandard25DigitEightIsNotEncodedAsZero(): void
    {
        $zero = $this->standard25Widths('00');
        $eight = $this->standard25Widths('80');

        $this->assertNotSame($zero, $eight);
        $this->assertSame(array(1, 1, 1, 1, 3, 1, 3, 1, 1, 1), array_slice($zero, 6, 10));
        $this->assertSame(array(3, 1, 1, 1, 1, 1, 3, 1, 1, 1), array_slice($eight, 6, 10));
    }

    public function testCode11KCheckDigitTenIsADash(): void
    {
        $this->assertSame('S0000000000113S', $this->code11Symbols('00000000001'));
        $this->assertSame('S000000000077-S', $this->code11Symbols('00000000007'));
    }

    /**
     * @return int[]
     */
    private function standard25Widths(string $code): array
    {
        $method = new \ReflectionMethod(DNS1D::class, 'barcode_s25');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $bars = $method->invoke($this->dns1d, $code, false);
        $widths = array();
        foreach ($bars['bcode'] as $element) {
            $widths[] = $element['w'];
        }

        return $widths;
    }

    private function code11Symbols(string $code): string
    {
        $method = new \ReflectionMethod(DNS1D::class, 'barcode_code11');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $bars = $method->invoke($this->dns1d, $code);
        $map = array(
            '111121' => '0',
            '211121' => '1',
            '121121' => '2',
            '221111' => '3',
            '112121' => '4',
            '212111' => '5',
            '122111' => '6',
            '111221' => '7',
            '211211' => '8',
            '211111' => '9',
            '112111' => '-',
            '112211' => 'S',
        );
        $widths = array();
        foreach ($bars['bcode'] as $element) {
            $widths[] = (string) $element['w'];
        }
        $symbols = '';
        $count = count($widths);
        for ($i = 0; $i < $count; $i += 6) {
            $key = implode('', array_slice($widths, $i, 6));
            $symbols .= isset($map[$key]) ? $map[$key] : '?';
        }

        return $symbols;
    }

    public function testSvgTextEscapesMarkup(): void
    {
        $svg = $this->dns1d->getBarcodeSVG('<b>&', 'C128', 2, 30, 'black', true, true);

        $this->assertStringContainsString('&lt;b&gt;&amp;</text>', $svg);
        $this->assertStringNotContainsString('<b>', $svg);
        $this->assertStringNotContainsString('<script', $svg);
    }

    public function testSvgTextEscapesScriptPayload(): void
    {
        $payload = "<script>document.title='XSS-FIRED'</script>";
        $svg = $this->dns1d->getBarcodeSVG($payload, 'C128', 2, 30, 'black', true, true);

        $this->assertStringContainsString('&lt;script&gt;document.title=\'XSS-FIRED\'&lt;/script&gt;</text>', $svg);
        $this->assertStringNotContainsString('<script>', $svg);
    }

    public function testHtmlLabelEscapesMarkup(): void
    {
        $html = $this->dns1d->getBarcodeHTML('<b>&', 'C128', 2, 30, 'black', 12);

        $this->assertStringContainsString('&lt;b&gt;&amp;</div>', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }

    public function testExtendedCode39KeepsLowercase(): void
    {
        $this->assertSame($this->barWidths('C39', 'A+B+C$K'), $this->barWidths('C39E', 'Abc' . chr(11)));
        $this->assertSame($this->barWidths('C39', 'ABC'), $this->barWidths('C39', 'Abc'));
    }

    public function testCode93KeepsLowercase(): void
    {
        $a = array(2, 1, 1, 1, 1, 3);
        $k = array(1, 3, 2, 1, 1, 1);
        $plus = array(1, 2, 2, 2, 1, 1);
        $dollar = array(1, 2, 1, 2, 2, 1);

        $this->assertSame($a, array_slice($this->barWidths('C93', 'A'), 6, 6));
        $this->assertSame(array_merge($plus, $a), array_slice($this->barWidths('C93', 'a'), 6, 12));
        $this->assertSame(array_merge($dollar, $k), array_slice($this->barWidths('C93', chr(11)), 6, 12));
    }

    /**
     * @return int[]
     */
    private function barWidths(string $type, string $code): array
    {
        $method = new \ReflectionMethod(DNS1D::class, 'setBarcode');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $method->invoke($this->dns1d, $code, $type);
        $method = new \ReflectionMethod(DNS1D::class, 'getBarcodeArray');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }

        return array_map('intval', array_column($method->invoke($this->dns1d)['bcode'], 'w'));
    }
}
