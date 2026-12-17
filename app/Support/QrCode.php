<?php

namespace App\Support;

/**
 * Minimal pure-PHP QR code encoder (byte mode, error correction level M,
 * versions 1-4) used for printable library copy labels.
 */
class QrCode
{
    /**
     * @var array<int, array{size: int, data: int, ecc: int, blocks: array<int, array{0: int, 1: int}>}>
     */
    private const VERSIONS = [
        1 => ['size' => 21, 'data' => 16, 'ecc' => 10, 'blocks' => [[16, 10]]],
        2 => ['size' => 25, 'data' => 28, 'ecc' => 16, 'blocks' => [[28, 16]]],
        3 => ['size' => 29, 'data' => 44, 'ecc' => 26, 'blocks' => [[44, 26]]],
        4 => ['size' => 33, 'data' => 64, 'ecc' => 36, 'blocks' => [[32, 18], [32, 18]]],
    ];

    private const MASK = 0;

    /**
     * Build the module matrix (row-major booleans, true = dark) for the text.
     *
     * @return array<int, array<int, bool>>
     */
    public static function matrix(string $text): array
    {
        $length = strlen($text);

        if ($length === 0) {
            throw new \InvalidArgumentException('QR payload cannot be empty.');
        }

        $version = null;

        foreach (self::VERSIONS as $candidate => $spec) {
            // Versions 1-9 use an 8-bit character count; mode + count = 12 bits.
            if ($length <= $spec['data'] - 2) {
                $version = $candidate;

                break;
            }
        }

        if ($version === null) {
            throw new \InvalidArgumentException('QR payload is too long for the library label encoder.');
        }

        $spec = self::VERSIONS[$version];
        $dataCodewords = self::buildDataCodewords($text, $spec['data']);
        $interleaved = self::interleave($dataCodewords, $spec['blocks']);

        $size = $spec['size'];
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        self::placeFunctionPatterns($modules, $isFunction, $size, $version);

        $bitString = '';

        foreach ($interleaved as $codeword) {
            $bitString .= str_pad(decbin($codeword), 8, '0', STR_PAD_LEFT);
        }

        $bitLength = strlen($bitString);
        $bitIndex = 0;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }

            for ($vertical = 0; $vertical < $size; $vertical++) {
                for ($offset = 0; $offset < 2; $offset++) {
                    $col = $right - $offset;
                    $upward = (($right + 1) & 2) === 0;
                    $row = $upward ? $size - 1 - $vertical : $vertical;

                    if ($isFunction[$row][$col]) {
                        continue;
                    }

                    $dark = $bitIndex < $bitLength && $bitString[$bitIndex] === '1';
                    $bitIndex++;

                    if ((($row + $col) % 2) === 0) {
                        $dark = ! $dark;
                    }

                    $modules[$row][$col] = $dark;
                }
            }
        }

        return $modules;
    }

    /**
     * Render the QR code as inline SVG with a 4-module quiet zone.
     */
    public static function svg(string $text, int $moduleSize = 4): string
    {
        $modules = self::matrix($text);
        $size = count($modules);
        $quiet = 4;
        $dimension = $size + ($quiet * 2);

        $paths = [];

        for ($row = 0; $row < $size; $row++) {
            $col = 0;

            while ($col < $size) {
                if (! $modules[$row][$col]) {
                    $col++;

                    continue;
                }

                $start = $col;

                while ($col < $size && $modules[$row][$col]) {
                    $col++;
                }

                $paths[] = sprintf(
                    'M%d,%dh%dv1h-%dz',
                    $start + $quiet,
                    $row + $quiet,
                    $col - $start,
                    $col - $start,
                );
            }
        }

        $pixelSize = $dimension * $moduleSize;
        $label = htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" role="img" aria-label="QR code %s" shape-rendering="crispEdges"><rect width="%d" height="%d" fill="#fff"/><path d="%s" fill="#000"/></svg>',
            $dimension,
            $dimension,
            $pixelSize,
            $pixelSize,
            $label,
            $dimension,
            $dimension,
            implode('', $paths),
        );
    }

    /**
     * @return array<int, int>
     */
    private static function buildDataCodewords(string $text, int $dataCodewords): array
    {
        $bits = '0100';
        $bits .= str_pad(decbin(strlen($text)), 8, '0', STR_PAD_LEFT);

        foreach (str_split($text) as $character) {
            $bits .= str_pad(decbin(ord($character)), 8, '0', STR_PAD_LEFT);
        }

        $capacityBits = $dataCodewords * 8;
        $terminator = min(4, $capacityBits - strlen($bits));
        $bits .= str_repeat('0', max(0, $terminator));

        while (strlen($bits) % 8 !== 0) {
            $bits .= '0';
        }

        $codewords = [];

        for ($i = 0; $i < strlen($bits); $i += 8) {
            $codewords[] = bindec(substr($bits, $i, 8));
        }

        $padBytes = [0xEC, 0x11];
        $padIndex = 0;

        while (count($codewords) < $dataCodewords) {
            $codewords[] = $padBytes[$padIndex % 2];
            $padIndex++;
        }

        return $codewords;
    }

    /**
     * Split data into RS blocks, compute ECC and interleave codewords.
     *
     * @param  array<int, int>  $dataCodewords
     * @param  array<int, array{0: int, 1: int}>  $blocks
     * @return array<int, int>
     */
    private static function interleave(array $dataCodewords, array $blocks): array
    {
        $dataBlocks = [];
        $eccBlocks = [];
        $offset = 0;

        foreach ($blocks as [$dataCount, $eccCount]) {
            $block = array_slice($dataCodewords, $offset, $dataCount);
            $offset += $dataCount;
            $dataBlocks[] = $block;
            $eccBlocks[] = self::reedSolomon($block, $eccCount);
        }

        $result = [];
        $maxData = max(array_map('count', $dataBlocks));

        for ($i = 0; $i < $maxData; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        $maxEcc = max(array_map('count', $eccBlocks));

        for ($i = 0; $i < $maxEcc; $i++) {
            foreach ($eccBlocks as $block) {
                if (isset($block[$i])) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    /**
     * @param  array<int, int>  $data
     * @return array<int, int>
     */
    private static function reedSolomon(array $data, int $degree): array
    {
        $divisor = array_fill(0, $degree, 0);
        $divisor[$degree - 1] = 1;
        $root = 1;

        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $divisor[$j] = self::gfMultiply($divisor[$j], $root);

                if ($j + 1 < $degree) {
                    $divisor[$j] ^= $divisor[$j + 1];
                }
            }

            $root = self::gfMultiply($root, 0x02);
        }

        $remainder = array_fill(0, $degree, 0);

        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($remainder);
            $remainder[] = 0;

            for ($i = 0; $i < $degree; $i++) {
                $remainder[$i] ^= self::gfMultiply($divisor[$i], $factor);
            }
        }

        return $remainder;
    }

    private static function gfMultiply(int $x, int $y): int
    {
        $result = 0;

        for ($i = 7; $i >= 0; $i--) {
            $result = (($result << 1) ^ (($result >> 7) * 0x11D)) & 0xFF;

            if ((($y >> $i) & 1) !== 0) {
                $result ^= $x;
            }
        }

        return $result;
    }

    /**
     * @param  array<int, array<int, bool>>  $modules
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private static function placeFunctionPatterns(array &$modules, array &$isFunction, int $size, int $version): void
    {
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$centerCol, $centerRow]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $col = $centerCol + $dx;
                    $row = $centerRow + $dy;

                    if ($col < 0 || $col >= $size || $row < 0 || $row >= $size) {
                        continue;
                    }

                    $distance = max(abs($dx), abs($dy));
                    self::setFunction($modules, $isFunction, $row, $col, $distance !== 2 && $distance !== 4);
                }
            }
        }

        for ($i = 0; $i < $size; $i++) {
            if (! $isFunction[6][$i]) {
                self::setFunction($modules, $isFunction, 6, $i, $i % 2 === 0);
            }

            if (! $isFunction[$i][6]) {
                self::setFunction($modules, $isFunction, $i, 6, $i % 2 === 0);
            }
        }

        if ($version >= 2) {
            $center = $size - 7;

            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $distance = max(abs($dx), abs($dy));
                    self::setFunction($modules, $isFunction, $center + $dy, $center + $dx, $distance !== 1);
                }
            }
        }

        self::placeFormatBits($modules, $isFunction, $size, self::MASK);
    }

    /**
     * @param  array<int, array<int, bool>>  $modules
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private static function placeFormatBits(array &$modules, array &$isFunction, int $size, int $mask): void
    {
        // Error correction level M has format bits 00; mask pattern completes 5 data bits.
        $data = $mask;
        $remainder = $data;

        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }

        $bits = (($data << 10) | $remainder) ^ 0x5412;
        $bit = fn (int $index): bool => (($bits >> $index) & 1) !== 0;

        for ($i = 0; $i <= 5; $i++) {
            self::setFunction($modules, $isFunction, $i, 8, $bit($i));
        }

        self::setFunction($modules, $isFunction, 7, 8, $bit(6));
        self::setFunction($modules, $isFunction, 8, 8, $bit(7));
        self::setFunction($modules, $isFunction, 8, 7, $bit(8));

        for ($i = 9; $i < 15; $i++) {
            self::setFunction($modules, $isFunction, 8, 14 - $i, $bit($i));
        }

        for ($i = 0; $i < 8; $i++) {
            self::setFunction($modules, $isFunction, 8, $size - 1 - $i, $bit($i));
        }

        for ($i = 8; $i < 15; $i++) {
            self::setFunction($modules, $isFunction, $size - 15 + $i, 8, $bit($i));
        }

        self::setFunction($modules, $isFunction, $size - 8, 8, true);
    }

    /**
     * @param  array<int, array<int, bool>>  $modules
     * @param  array<int, array<int, bool>>  $isFunction
     */
    private static function setFunction(array &$modules, array &$isFunction, int $row, int $col, bool $dark): void
    {
        $modules[$row][$col] = $dark;
        $isFunction[$row][$col] = true;
    }
}
