<?php
declare(strict_types=1);

// Server-side QR code for the penalty PDF, which cannot run the browser's qr.js.
// A direct PHP port of the byte-mode, level-M path of public/assets/vendor/qrcode.mjs
// (QR Code Generator for JavaScript, Copyright (c) 2009 Kazuhiko Arase, MIT licence),
// so the PDF and the web page draw the same code for the same address.

// Returns the module grid: $grid[row][column] is true for a dark module.
function qr_matrix(string $text): array
{
    // [blocks, total codewords, data codewords] repeated per block group, level M, versions 1-10.
    $rsTable = [
        1 => [1, 26, 16], [1, 44, 28], [1, 70, 44], [2, 50, 32], [2, 67, 43],
        [4, 43, 27], [4, 49, 31], [2, 60, 38, 2, 61, 39], [3, 58, 36, 2, 59, 37], [4, 69, 43, 1, 70, 44],
    ];
    $alignment = [1 => [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50]];
    $bytes = array_values(unpack('C*', $text) ?: []);

    $blocksFor = function (int $version) use ($rsTable): array {
        $blocks = [];
        $row = $rsTable[$version];
        for ($i = 0; $i < count($row); $i += 3) {
            for ($j = 0; $j < $row[$i]; $j++) {
                $blocks[] = [$row[$i + 1], $row[$i + 2]];
            }
        }
        return $blocks;
    };
    // Smallest version that holds the data: 4-bit mode, 8-bit length (versions 1-9) or 16-bit (10), then the bytes.
    $version = 0;
    foreach (array_keys($rsTable) as $candidate) {
        $capacity = array_sum(array_column($blocksFor($candidate), 1)) * 8;
        if (4 + ($candidate < 10 ? 8 : 16) + 8 * count($bytes) <= $capacity) {
            $version = $candidate;
            break;
        }
    }
    if ($version === 0) {
        throw new RuntimeException('The QR text is too long.');
    }

    // Data codewords.
    $bits = [];
    $put = function (int $value, int $length) use (&$bits): void {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    };
    $blocks = $blocksFor($version);
    $dataCapacity = array_sum(array_column($blocks, 1)) * 8;
    $put(4, 4);
    $put(count($bytes), $version < 10 ? 8 : 16);
    foreach ($bytes as $byte) {
        $put($byte, 8);
    }
    if (count($bits) + 4 <= $dataCapacity) {
        $put(0, 4);
    }
    while (count($bits) % 8 !== 0) {
        $bits[] = 0;
    }
    for ($pad = 0; count($bits) < $dataCapacity; $pad++) {
        $put($pad % 2 === 0 ? 0xEC : 0x11, 8);
    }
    $codewords = array_map(fn (array $byte): int => bindec(implode('', $byte)), array_chunk($bits, 8));

    // Reed-Solomon error correction over GF(256).
    $exp = array_fill(0, 256, 0);
    $log = array_fill(0, 256, 0);
    for ($i = 0; $i < 8; $i++) {
        $exp[$i] = 1 << $i;
    }
    for ($i = 8; $i < 256; $i++) {
        $exp[$i] = $exp[$i - 4] ^ $exp[$i - 5] ^ $exp[$i - 6] ^ $exp[$i - 8];
    }
    for ($i = 0; $i < 255; $i++) {
        $log[$exp[$i]] = $i;
    }
    $gexp = fn (int $n): int => $exp[(($n % 255) + 255) % 255];
    $multiply = function (array $a, array $b) use ($log, $gexp): array {
        $out = array_fill(0, count($a) + count($b) - 1, 0);
        foreach ($a as $i => $x) {
            foreach ($b as $j => $y) {
                if ($x && $y) {
                    $out[$i + $j] ^= $gexp($log[$x] + $log[$y]);
                }
            }
        }
        return $out;
    };
    $dataBlocks = [];
    $ecBlocks = [];
    $offset = 0;
    foreach ($blocks as [$total, $dataCount]) {
        $data = array_slice($codewords, $offset, $dataCount);
        $offset += $dataCount;
        $ecCount = $total - $dataCount;
        $generator = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $generator = $multiply($generator, [1, $gexp($i)]);
        }
        $remainder = array_merge($data, array_fill(0, $ecCount, 0));
        for ($i = 0; $i < $dataCount; $i++) {
            $factor = $remainder[$i];
            if ($factor !== 0) {
                foreach ($generator as $j => $g) {
                    if ($g) {
                        $remainder[$i + $j] ^= $gexp($log[$g] + $log[$factor]);
                    }
                }
            }
        }
        $dataBlocks[] = $data;
        $ecBlocks[] = array_slice($remainder, $dataCount);
    }
    $stream = [];
    foreach ([$dataBlocks, $ecBlocks] as $group) {
        $longest = max(array_map('count', $group));
        for ($i = 0; $i < $longest; $i++) {
            foreach ($group as $block) {
                if (isset($block[$i])) {
                    $stream[] = $block[$i];
                }
            }
        }
    }

    // BCH codes for format (type) and version information.
    $digits = fn (int $n): int => $n === 0 ? 0 : (int) floor(log($n, 2)) + 1;
    $bch = function (int $data, int $generator, int $shift) use ($digits): int {
        $d = $data << $shift;
        while ($digits($d) - $digits($generator) >= 0) {
            $d ^= $generator << ($digits($d) - $digits($generator));
        }
        return ($data << $shift) | $d;
    };
    $masks = [
        fn ($i, $j) => ($i + $j) % 2 === 0,
        fn ($i, $j) => $i % 2 === 0,
        fn ($i, $j) => $j % 3 === 0,
        fn ($i, $j) => ($i + $j) % 3 === 0,
        fn ($i, $j) => (intdiv($i, 2) + intdiv($j, 3)) % 2 === 0,
        fn ($i, $j) => ($i * $j) % 2 + ($i * $j) % 3 === 0,
        fn ($i, $j) => (($i * $j) % 2 + ($i * $j) % 3) % 2 === 0,
        fn ($i, $j) => (($i * $j) % 3 + ($i + $j) % 2) % 2 === 0,
    ];
    $size = $version * 4 + 17;

    $build = function (bool $test, int $mask) use ($size, $version, $alignment, $stream, $bch, $masks): array {
        $m = array_fill(0, $size, array_fill(0, $size, null));
        foreach ([[0, 0], [$size - 7, 0], [0, $size - 7]] as [$row, $col]) {
            for ($r = -1; $r <= 7; $r++) {
                for ($c = -1; $c <= 7; $c++) {
                    if ($row + $r < 0 || $row + $r >= $size || $col + $c < 0 || $col + $c >= $size) {
                        continue;
                    }
                    $m[$row + $r][$col + $c] = (0 <= $r && $r <= 6 && ($c === 0 || $c === 6))
                        || (0 <= $c && $c <= 6 && ($r === 0 || $r === 6))
                        || (2 <= $r && $r <= 4 && 2 <= $c && $c <= 4);
                }
            }
        }
        foreach ($alignment[$version] as $row) {
            foreach ($alignment[$version] as $col) {
                if ($m[$row][$col] !== null) {
                    continue;
                }
                for ($r = -2; $r <= 2; $r++) {
                    for ($c = -2; $c <= 2; $c++) {
                        $m[$row + $r][$col + $c] = $r === -2 || $r === 2 || $c === -2 || $c === 2 || ($r === 0 && $c === 0);
                    }
                }
            }
        }
        for ($i = 8; $i < $size - 8; $i++) {
            $m[$i][6] ??= $i % 2 === 0;
            $m[6][$i] ??= $i % 2 === 0;
        }
        // Format information: level M is 0b00 in the format bits.
        $format = $bch((0 << 3) | $mask, 0b10100110111, 10) ^ 0b101010000010010;
        for ($i = 0; $i < 15; $i++) {
            $bit = !$test && (($format >> $i) & 1) === 1;
            $m[$i < 6 ? $i : ($i < 8 ? $i + 1 : $size - 15 + $i)][8] = $bit;
            $m[8][$i < 8 ? $size - $i - 1 : ($i < 9 ? 15 - $i : 14 - $i)] = $bit;
        }
        $m[$size - 8][8] = !$test;
        if ($version >= 7) {
            $info = $bch($version, 0b1111100100101, 12);
            for ($i = 0; $i < 18; $i++) {
                $bit = !$test && (($info >> $i) & 1) === 1;
                $m[intdiv($i, 3)][$i % 3 + $size - 11] = $bit;
                $m[$i % 3 + $size - 11][intdiv($i, 3)] = $bit;
            }
        }
        // Data, in two-column zigzags from the bottom right, skipping the vertical timing column.
        $direction = -1;
        $row = $size - 1;
        $bitIndex = 7;
        $byteIndex = 0;
        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            while (true) {
                for ($c = 0; $c < 2; $c++) {
                    if ($m[$row][$col - $c] === null) {
                        $dark = $byteIndex < count($stream) && (($stream[$byteIndex] >> $bitIndex) & 1) === 1;
                        $m[$row][$col - $c] = $masks[$mask]($row, $col - $c) ? !$dark : $dark;
                        if (--$bitIndex === -1) {
                            $byteIndex++;
                            $bitIndex = 7;
                        }
                    }
                }
                $row += $direction;
                if ($row < 0 || $row >= $size) {
                    $row -= $direction;
                    $direction = -$direction;
                    break;
                }
            }
        }
        return $m;
    };

    // Mask choice by the library's penalty score, lowest wins (first on a tie).
    $lostPoint = function (array $m) use ($size): float {
        $points = 0.0;
        for ($row = 0; $row < $size; $row++) {
            for ($col = 0; $col < $size; $col++) {
                $same = 0;
                for ($r = -1; $r <= 1; $r++) {
                    for ($c = -1; $c <= 1; $c++) {
                        if (($r || $c) && isset($m[$row + $r][$col + $c]) && $m[$row + $r][$col + $c] === $m[$row][$col]) {
                            $same++;
                        }
                    }
                }
                if ($same > 5) {
                    $points += 3 + $same - 5;
                }
            }
        }
        for ($row = 0; $row < $size - 1; $row++) {
            for ($col = 0; $col < $size - 1; $col++) {
                $count = (int) $m[$row][$col] + (int) $m[$row + 1][$col] + (int) $m[$row][$col + 1] + (int) $m[$row + 1][$col + 1];
                if ($count === 0 || $count === 4) {
                    $points += 3;
                }
            }
        }
        $finder = [true, false, true, true, true, false, true];
        for ($a = 0; $a < $size; $a++) {
            for ($b = 0; $b < $size - 6; $b++) {
                $across = $down = true;
                foreach ($finder as $k => $dark) {
                    $across = $across && $m[$a][$b + $k] === $dark;
                    $down = $down && $m[$b + $k][$a] === $dark;
                }
                $points += ($across ? 40 : 0) + ($down ? 40 : 0);
            }
        }
        $darkCount = 0;
        foreach ($m as $line) {
            $darkCount += count(array_filter($line));
        }
        return $points + abs(100 * $darkCount / $size / $size - 50) / 5 * 10;
    };
    $best = 0;
    $bestPoints = 0.0;
    for ($mask = 0; $mask < 8; $mask++) {
        $points = $lostPoint($build(true, $mask));
        if ($mask === 0 || $points < $bestPoints) {
            $best = $mask;
            $bestPoints = $points;
        }
    }
    return $build(false, $best);
}

// The grid as a small SVG with a four-module quiet zone, one path of horizontal runs.
function qr_svg(string $text): string
{
    $grid = qr_matrix($text);
    $size = count($grid) + 8;
    $path = '';
    foreach ($grid as $row => $line) {
        for ($col = 0; $col < count($line); $col++) {
            if (!$line[$col]) {
                continue;
            }
            $start = $col;
            while ($col + 1 < count($line) && $line[$col + 1]) {
                $col++;
            }
            $path .= 'M' . ($start + 4) . ' ' . ($row + 4) . 'h' . ($col - $start + 1) . 'v1h-' . ($col - $start + 1) . 'z';
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $size . ' ' . $size . '" width="' . $size . '" height="' . $size
        . '" shape-rendering="crispEdges"><rect width="' . $size . '" height="' . $size . '" fill="#fff"/><path fill="#000" d="' . $path . '"/></svg>';
}
