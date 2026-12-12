<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Generator QR Code SVG standar ISO/IEC 18004 (Version 1–4, Byte Mode, ECC Level M).
 * Berjalan murni di PHP sisi server tanpa dependensi eksternal agar andal
 * di lingkungan lokal/offline dan menghasilkan SVG tajam yang dapat dipindai kamera.
 */
class QrCodeGenerator
{
    /**
     * Spesifikasi Version 1..4 Error Correction Level M:
     * [version => [size, dataBytes, ecPerBlock, blocks, alignCoord]]
     */
    private const VERSI_M = [
        1 => ['size' => 21, 'data' => 16, 'ec' => 10, 'blocks' => 1, 'align' => [],      'rem' => 0],
        2 => ['size' => 25, 'data' => 28, 'ec' => 16, 'blocks' => 1, 'align' => [6, 18], 'rem' => 7],
        3 => ['size' => 29, 'data' => 44, 'ec' => 26, 'blocks' => 1, 'align' => [6, 22], 'rem' => 7],
        4 => ['size' => 33, 'data' => 64, 'ec' => 18, 'blocks' => 2, 'align' => [6, 26], 'rem' => 7],
    ];

    /**
     * Hasilkan markup SVG QR Code untuk string teks (maks 62 byte untuk V4-M).
     */
    public function toSvg(string $teks, int $ukuranPx = 120, int $margin = 2): string
    {
        $matrix = $this->buatMatrix($teks);
        $n = count($matrix);
        $totalModul = $n + ($margin * 2);

        $paths = [];
        for ($r = 0; $r < $n; $r++) {
            for ($c = 0; $c < $n; $c++) {
                if ($matrix[$r][$c] === 1) {
                    $x = $c + $margin;
                    $y = $r + $margin;
                    $paths[] = "M{$x},{$y}h1v1h-1z";
                }
            }
        }

        $d = implode('', $paths);

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $ukuranPx . '" height="' . $ukuranPx . '" '
            . 'viewBox="0 0 ' . $totalModul . ' ' . $totalModul . '" shape-rendering="crispEdges" role="img" '
            . 'aria-label="QR Code ' . htmlspecialchars($teks, ENT_QUOTES, 'UTF-8') . '">'
            . '<rect width="100%" height="100%" fill="#ffffff"/>'
            . '<path d="' . $d . '" fill="#0f172a"/>'
            . '</svg>';
    }

    /**
     * Bangun matriks biner QR Code (0 = putih, 1 = hitam).
     *
     * @return array<int, array<int, int>>
     */
    public function buatMatrix(string $teks): array
    {
        $panjang = strlen($teks);
        $versi = $this->pilihVersi($panjang);
        $spec = self::VERSI_M[$versi];
        $size = $spec['size'];

        // 1. Encode data byte-mode & hitung Reed-Solomon ECC
        $codewords = $this->encodeData($teks, $spec);
        $bitStream = $this->bangunBitStream($codewords, $spec['rem']);

        // 2. Siapkan template pola fungsi (finder, separator, timing, alignment, dark module)
        $base = array_fill(0, $size, array_fill(0, $size, null));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        $this->pasangFinder($base, $reserved, 0, 0, $size);
        $this->pasangFinder($base, $reserved, 0, $size - 7, $size);
        $this->pasangFinder($base, $reserved, $size - 7, 0, $size);
        $this->pasangAlignment($base, $reserved, $spec['align'], $size);
        $this->pasangTiming($base, $reserved, $size);
        $this->tandaiAreaFormatInfo($reserved, $size);

        // Dark module selalu hitam pada (4 * versi + 9, 8)
        $base[4 * $versi + 9][8] = 1;
        $reserved[4 * $versi + 9][8] = true;

        // 3. Isi data bit dalam pola zig-zag
        $dataMatrix = $this->isiDataBit($base, $reserved, $bitStream, $size);

        // 4. Evaluasi 8 mask dan pilih yang memiliki skor penalti terendah
        $terbaik = null;
        $skorTerbaik = PHP_INT_MAX;

        for ($mask = 0; $mask < 8; $mask++) {
            $kandidat = $this->terapkanMask($dataMatrix, $reserved, $mask, $size);
            $this->tulisFormatInfo($kandidat, $mask, $size);
            $skor = $this->hitungPenalti($kandidat, $size);

            if ($skor < $skorTerbaik) {
                $skorTerbaik = $skor;
                $terbaik = $kandidat;
            }
        }

        return $terbaik;
    }

    private function pilihVersi(int $panjangByte): int
    {
        foreach (self::VERSI_M as $versi => $spec) {
            // 4 bit mode + 8 bit length + 8*N bit payload <= dataBytes*8 (butuh min 2 byte header)
            $kapasitasMaxByte = intdiv(($spec['data'] * 8) - 12, 8);
            if ($panjangByte <= $kapasitasMaxByte) {
                return $versi;
            }
        }

        throw new InvalidArgumentException('Teks terlalu panjang untuk QR Code (maksimal 62 karakter).');
    }

    /**
     * @param array<string, mixed> $spec
     * @return array<int, int>
     */
    private function encodeData(string $teks, array $spec): array
    {
        $bits = [];

        // Mode indicator Byte = 0100
        $this->tambahBit($bits, 0b0100, 4);
        // Character count (8 bit untuk V1..V9)
        $this->tambahBit($bits, strlen($teks), 8);

        // Payload bytes
        $len = strlen($teks);
        for ($i = 0; $i < $len; $i++) {
            $this->tambahBit($bits, ord($teks[$i]), 8);
        }

        // Terminator (maks 4 bit 0)
        $totalBitData = $spec['data'] * 8;
        $sisa = $totalBitData - count($bits);
        $terminator = min(4, $sisa);
        $this->tambahBit($bits, 0, $terminator);

        // Pad ke kelipatan 8
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        // Konversi bit ke bytes & tambahkan pad bytes bergantian 0xEC, 0x11
        $dataBytes = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $byte = 0;
            for ($j = 0; $j < 8; $j++) {
                $byte = ($byte << 1) | $bits[$i + $j];
            }
            $dataBytes[] = $byte;
        }

        $pad = [0xEC, 0x11];
        $padIdx = 0;
        while (count($dataBytes) < $spec['data']) {
            $dataBytes[] = $pad[$padIdx % 2];
            $padIdx++;
        }

        // Pecah menjadi block & hitung Reed-Solomon EC codewords
        $jumlahBlock = $spec['blocks'];
        $ukuranBlock = intdiv($spec['data'], $jumlahBlock);
        $dataBlocks = [];
        $ecBlocks = [];

        for ($b = 0; $b < $jumlahBlock; $b++) {
            $blok = array_slice($dataBytes, $b * $ukuranBlock, $ukuranBlock);
            $dataBlocks[] = $blok;
            $ecBlocks[] = $this->hitungReedSolomon($blok, $spec['ec']);
        }

        // Interleave data codewords lalu EC codewords
        $hasil = [];
        for ($i = 0; $i < $ukuranBlock; $i++) {
            for ($b = 0; $b < $jumlahBlock; $b++) {
                $hasil[] = $dataBlocks[$b][$i];
            }
        }
        for ($i = 0; $i < $spec['ec']; $i++) {
            for ($b = 0; $b < $jumlahBlock; $b++) {
                $hasil[] = $ecBlocks[$b][$i];
            }
        }

        return $hasil;
    }

    /**
     * @param array<int, int> $bits
     */
    private function tambahBit(array &$bits, int $nilai, int $jumlahBit): void
    {
        for ($i = $jumlahBit - 1; $i >= 0; $i--) {
            $bits[] = ($nilai >> $i) & 1;
        }
    }

    /**
     * @param array<int, int> $codewords
     * @return array<int, int>
     */
    private function bangunBitStream(array $codewords, int $remainderBits): array
    {
        $bits = [];
        foreach ($codewords as $byte) {
            $this->tambahBit($bits, $byte, 8);
        }
        for ($i = 0; $i < $remainderBits; $i++) {
            $bits[] = 0;
        }

        return $bits;
    }

    /**
     * Hitung EC codewords dengan polinomial GF(256) primitif 0x11D.
     *
     * @param array<int, int> $data
     * @return array<int, int>
     */
    private function hitungReedSolomon(array $data, int $jumlahEc): array
    {
        // Bangun tabel exp dan log GF(256)
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }

        // Generator polynomial derajat $jumlahEc
        $gen = [1];
        for ($i = 0; $i < $jumlahEc; $i++) {
            $baru = array_fill(0, count($gen) + 1, 0);
            $faktor = $exp[$i];
            for ($j = 0; $j < count($gen); $j++) {
                $baru[$j] ^= $gen[$j];
                $baru[$j + 1] ^= $gen[$j] === 0 ? 0 : $exp[$log[$gen[$j]] + $log[$faktor]];
            }
            $gen = $baru;
        }

        // Pembagian polinomial
        $rem = array_merge($data, array_fill(0, $jumlahEc, 0));
        $dataLen = count($data);

        for ($i = 0; $i < $dataLen; $i++) {
            $koef = $rem[$i];
            if ($koef !== 0) {
                $logKoef = $log[$koef];
                for ($j = 0; $j <= $jumlahEc; $j++) {
                    if ($gen[$j] !== 0) {
                        $rem[$i + $j] ^= $exp[$log[$gen[$j]] + $logKoef];
                    }
                }
            }
        }

        return array_slice($rem, $dataLen);
    }

    private function pasangFinder(array &$grid, array &$reserved, int $rowStart, int $colStart, int $size): void
    {
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                $rr = $rowStart + $r;
                $cc = $colStart + $c;
                if ($rr < 0 || $rr >= $size || $cc < 0 || $cc >= $size) {
                    continue;
                }
                if ($r === -1 || $r === 7 || $c === -1 || $c === 7) {
                    $grid[$rr][$cc] = 0; // white separator
                } elseif ($r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4)) {
                    $grid[$rr][$cc] = 1;
                } else {
                    $grid[$rr][$cc] = 0;
                }
                $reserved[$rr][$cc] = true;
            }
        }
    }

    private function pasangAlignment(array &$grid, array &$reserved, array $coords, int $size): void
    {
        if (empty($coords)) {
            return;
        }

        foreach ($coords as $cr) {
            foreach ($coords as $cc) {
                // Lewati area yang tumpang tindih dengan 3 finder pattern
                if (($cr <= 8 && $cc <= 8) || ($cr <= 8 && $cc >= $size - 9) || ($cr >= $size - 9 && $cc <= 8)) {
                    continue;
                }
                for ($r = -2; $r <= 2; $r++) {
                    for ($c = -2; $c <= 2; $c++) {
                        $hitam = ($r === -2 || $r === 2 || $c === -2 || $c === 2 || ($r === 0 && $c === 0)) ? 1 : 0;
                        $grid[$cr + $r][$cc + $c] = $hitam;
                        $reserved[$cr + $r][$cc + $c] = true;
                    }
                }
            }
        }
    }

    private function pasangTiming(array &$grid, array &$reserved, int $size): void
    {
        for ($i = 8; $i < $size - 8; $i++) {
            $nilai = ($i % 2 === 0) ? 1 : 0;
            if (!$reserved[6][$i]) {
                $grid[6][$i] = $nilai;
                $reserved[6][$i] = true;
            }
            if (!$reserved[$i][6]) {
                $grid[$i][6] = $nilai;
                $reserved[$i][6] = true;
            }
        }
    }

    private function tandaiAreaFormatInfo(array &$reserved, int $size): void
    {
        for ($i = 0; $i <= 8; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
        }
        for ($i = $size - 7; $i < $size; $i++) {
            $reserved[$i][8] = true;
        }
    }

    private function isiDataBit(array $base, array $reserved, array $bits, int $size): array
    {
        $matrix = $base;
        $bitIdx = 0;
        $totalBits = count($bits);
        $arahKeAtas = true;

        for ($col = $size - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col--; // Lewati timing pattern vertikal
            }

            for ($step = 0; $step < $size; $step++) {
                $row = $arahKeAtas ? ($size - 1 - $step) : $step;

                for ($offset = 0; $offset <= 1; $offset++) {
                    $c = $col - $offset;
                    if (!$reserved[$row][$c]) {
                        $matrix[$row][$c] = $bitIdx < $totalBits ? $bits[$bitIdx] : 0;
                        $bitIdx++;
                    }
                }
            }

            $arahKeAtas = !$arahKeAtas;
        }

        return $matrix;
    }

    private function terapkanMask(array $matrix, array $reserved, int $mask, int $size): array
    {
        $hasil = $matrix;

        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($reserved[$r][$c]) {
                    continue;
                }

                $flip = match ($mask) {
                    0 => ($r + $c) % 2 === 0,
                    1 => $r % 2 === 0,
                    2 => $c % 3 === 0,
                    3 => ($r + $c) % 3 === 0,
                    4 => (intdiv($r, 2) + intdiv($c, 3)) % 2 === 0,
                    5 => (($r * $c) % 2) + (($r * $c) % 3) === 0,
                    6 => ((($r * $c) % 2) + (($r * $c) % 3)) % 2 === 0,
                    7 => ((($r + $c) % 2) + (($r * $c) % 3)) % 2 === 0,
                };

                if ($flip) {
                    $hasil[$r][$c] ^= 1;
                }
            }
        }

        return $hasil;
    }

    private function tulisFormatInfo(array &$matrix, int $mask, int $size): void
    {
        // EC Level M = 0b00
        $data = (0b00 << 3) | $mask;
        $rem = $data << 10;
        for ($i = 14; $i >= 10; $i--) {
            if (($rem >> $i) & 1) {
                $rem ^= (0x537 << ($i - 10));
            }
        }
        $format = (($data << 10) | $rem) ^ 0x5412;

        // Salinan 1 (sekitar finder kiri-atas)
        for ($i = 14; $i >= 9; $i--) {
            $matrix[8][14 - $i] = ($format >> $i) & 1;
        }
        $matrix[8][7] = ($format >> 8) & 1;
        $matrix[8][8] = ($format >> 7) & 1;
        $matrix[7][8] = ($format >> 6) & 1;
        for ($i = 5; $i >= 0; $i--) {
            $matrix[$i][8] = ($format >> $i) & 1;
        }

        // Salinan 2 (finder kiri-bawah & kanan-atas)
        for ($i = 14; $i >= 8; $i--) {
            $matrix[$size - 1 - (14 - $i)][8] = ($format >> $i) & 1;
        }
        for ($i = 7; $i >= 0; $i--) {
            $matrix[8][$size - 1 - $i] = ($format >> $i) & 1;
        }
    }

    private function hitungPenalti(array $m, int $size): int
    {
        $skor = 0;

        // Kondisi 1: >= 5 modul berurutan berwarna sama (baris & kolom)
        for ($r = 0; $r < $size; $r++) {
            $run = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($m[$r][$c] === $m[$r][$c - 1]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $skor += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $skor += 3 + ($run - 5);
            }
        }

        for ($c = 0; $c < $size; $c++) {
            $run = 1;
            for ($r = 1; $r < $size; $r++) {
                if ($m[$r][$c] === $m[$r - 1][$c]) {
                    $run++;
                } else {
                    if ($run >= 5) {
                        $skor += 3 + ($run - 5);
                    }
                    $run = 1;
                }
            }
            if ($run >= 5) {
                $skor += 3 + ($run - 5);
            }
        }

        // Kondisi 2: Blok 2x2 berwarna sama
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $m[$r][$c];
                if ($m[$r][$c + 1] === $v && $m[$r + 1][$c] === $v && $m[$r + 1][$c + 1] === $v) {
                    $skor += 3;
                }
            }
        }

        // Kondisi 3: Pola 1:1:3:1:1 mirip finder disertai 4 modul putih
        $polaA = [1, 0, 1, 1, 1, 0, 1, 0, 0, 0, 0];
        $polaB = [0, 0, 0, 0, 1, 0, 1, 1, 1, 0, 1];
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c <= $size - 11; $c++) {
                $cocokRowA = true;
                $cocokRowB = true;
                $cocokColA = true;
                $cocokColB = true;
                for ($k = 0; $k < 11; $k++) {
                    if ($m[$r][$c + $k] !== $polaA[$k]) $cocokRowA = false;
                    if ($m[$r][$c + $k] !== $polaB[$k]) $cocokRowB = false;
                    if ($m[$c + $k][$r] !== $polaA[$k]) $cocokColA = false;
                    if ($m[$c + $k][$r] !== $polaB[$k]) $cocokColB = false;
                }
                if ($cocokRowA || $cocokRowB) $skor += 40;
                if ($cocokColA || $cocokColB) $skor += 40;
            }
        }

        // Kondisi 4: Proporsi modul gelap terhadap total
        $gelap = 0;
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                $gelap += $m[$r][$c];
            }
        }
        $persen = ($gelap * 100) / ($size * $size);
        $prevKelipatan5 = intdiv((int) $persen, 5) * 5;
        $nextKelipatan5 = $prevKelipatan5 + 5;
        $skor += min(abs($prevKelipatan5 - 50), abs($nextKelipatan5 - 50)) * 2;

        return $skor;
    }
}
