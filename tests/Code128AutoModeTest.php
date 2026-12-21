<?php

namespace Milon\Barcode\Tests;

use Milon\Barcode\DNS1D;
use PHPUnit\Framework\TestCase;

/**
 * Code 128 automatic mode must produce a symbol that decodes back to its input (#218).
 */
class Code128AutoModeTest extends TestCase
{
    /** Code 128 bar/space patterns, indexed by codeword value (0-107). */
    private const PATTERNS = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 '
        . '221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 '
        . '221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 '
        . '212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 '
        . '231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 '
        . '231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 '
        . '314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 '
        . '112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 '
        . '111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 '
        . '214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 '
        . '114131 311141 411131 211412 211214 211232 233111 200000';

    public function testRunOfControlCharactersRoundTrips(): void
    {
        $input = hex2bin('414203040442'); // "AB", 0x03, 0x04, 0x04, "B" (issue #218)

        $this->assertSame(bin2hex($input), bin2hex($this->decode($this->encode($input))));
    }

    public function testControlCharactersUpTo0x1FRoundTrip(): void
    {
        $input = "A\x1Ab\x1Bc\x1C\x1D\x1E\x1F";

        $this->assertSame(bin2hex($input), bin2hex($this->decode($this->encode($input))));
    }

    public function testMixedInputsRoundTrip(): void
    {
        $inputs = array(
            'Code128Demo',
            "AB\x03B",
            "\x01\x02ab",
            "ab\x01\x02",
            "\x01a\x02\x03",
            "\x04\x0512345678\x06\x07",
        );

        foreach ($inputs as $input) {
            $this->assertSame(bin2hex($input), bin2hex($this->decode($this->encode($input))), bin2hex($input));
        }
    }

    /**
     * @return int[] codeword values, from the start code to the stop pattern
     */
    private function encode(string $input): array
    {
        $method = new \ReflectionMethod(DNS1D::class, 'barcode_c128');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $bars = $method->invoke(new DNS1D(), $input, '');
        $this->assertIsArray($bars);

        $values = array_flip(explode(' ', self::PATTERNS));
        $widths = '';
        foreach ($bars['bcode'] as $bar) {
            $widths .= $bar['w'];
        }
        $codewords = array();
        foreach (str_split($widths, 6) as $pattern) {
            $this->assertArrayHasKey($pattern, $values);
            $codewords[] = $values[$pattern];
        }

        return $codewords;
    }

    /**
     * Minimal Code 128 decoder: code sets A, B and C, CODE A/B/C latches and SHIFT.
     *
     * @param int[] $codewords
     */
    private function decode(array $codewords): string
    {
        $this->assertSame(array(106, 107), array_slice($codewords, -2));
        $data = array_slice($codewords, 0, -3);
        $start = array_shift($data);
        $sum = $start;
        foreach ($data as $position => $value) {
            $sum += $value * ($position + 1);
        }
        $this->assertSame($sum % 103, $codewords[count($codewords) - 3], 'check character');

        $sets = array(103 => 'A', 104 => 'B', 105 => 'C');
        $this->assertArrayHasKey($start, $sets);
        $set = $sets[$start];
        $shift = false;
        $output = '';
        foreach ($data as $value) {
            $current = $set;
            if ($shift) {
                $current = ($set === 'A') ? 'B' : 'A';
                $shift = false;
            }
            if ($current === 'C') {
                if ($value < 100) {
                    $output .= sprintf('%02d', $value);
                } elseif ($value === 100) {
                    $set = 'B';
                } elseif ($value === 101) {
                    $set = 'A';
                } else {
                    $this->fail('Unexpected codeword ' . $value . ' in code set C');
                }
                continue;
            }
            if ($value === 98) {
                $shift = true;
            } elseif ($value === 99) {
                $set = 'C';
            } elseif ($value === 100 && $current === 'A') {
                $set = 'B';
            } elseif ($value === 101 && $current === 'B') {
                $set = 'A';
            } elseif ($value < 96) {
                if ($current === 'A' && $value >= 64) {
                    $output .= chr($value - 64);
                } else {
                    $output .= chr($value + 32);
                }
            } else {
                $this->fail('Unexpected codeword ' . $value . ' in code set ' . $current);
            }
        }

        return $output;
    }
}
