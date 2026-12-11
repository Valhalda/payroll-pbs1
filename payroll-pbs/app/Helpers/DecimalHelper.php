<?php

declare(strict_types=1);

namespace App\Helpers;

use InvalidArgumentException;
use RuntimeException;

/**
 * DecimalHelper (Phase 6)
 *
 * Aritmetika desimal presisi tetap berbasis string digit base-10 (tanpa float PHP).
 * Menggunakan ekstensi bcmath jika tersedia dan menyediakan implementasi string murni
 * sebagai fallback sehingga tidak pernah jatuh ke operasi floating-point.
 */
final class DecimalHelper
{
    public static function parse(int|string|null $value): array
    {
        if ($value === null) {
            return ['neg' => false, 'int' => '0', 'frac' => ''];
        }

        if (is_int($value)) {
            $str = (string)$value;
        } else {
            $str = trim($value);
        }

        if ($str === '') {
            return ['neg' => false, 'int' => '0', 'frac' => ''];
        }

        $neg = false;
        if ($str[0] === '-') {
            $neg = true;
            $str = substr($str, 1);
        } elseif ($str[0] === '+') {
            $str = substr($str, 1);
        }

        $str = trim($str);
        if (!preg_match('/^\d+(?:\.\d+)?$/', $str)) {
            throw new InvalidArgumentException('Nilai desimal tidak valid: ' . (string)$value);
        }

        $parts = explode('.', $str, 2);
        $intPart = ltrim($parts[0], '0');
        if ($intPart === '') {
            $intPart = '0';
        }
        $fracPart = $parts[1] ?? '';

        if ($intPart === '0' && trim($fracPart, '0') === '') {
            $neg = false;
        }

        return ['neg' => $neg, 'int' => $intPart, 'frac' => $fracPart];
    }

    public static function normalize(int|string|null $value, int $scale = 2): string
    {
        $scale = max(0, $scale);
        $parsed = self::parse($value);
        $rounded = self::roundDigitsHalfUp($parsed['int'], $parsed['frac'], $scale);

        $intPart = ltrim($rounded['int'], '0');
        if ($intPart === '') {
            $intPart = '0';
        }
        $fracPart = $rounded['frac'];
        $isZero = ($intPart === '0' && trim($fracPart, '0') === '');

        $prefix = ($parsed['neg'] && !$isZero) ? '-' : '';
        if ($scale === 0) {
            return $prefix . $intPart;
        }
        return $prefix . $intPart . '.' . str_pad($fracPart, $scale, '0', STR_PAD_RIGHT);
    }

    public static function abs(int|string|null $value, int $scale = 2): string
    {
        $norm = self::normalize($value, $scale);
        return str_starts_with($norm, '-') ? substr($norm, 1) : $norm;
    }

    public static function negate(int|string|null $value, int $scale = 2): string
    {
        $norm = self::normalize($value, $scale);
        if (self::isZero($norm, $scale)) {
            return self::normalize('0', $scale);
        }
        return str_starts_with($norm, '-') ? substr($norm, 1) : '-' . $norm;
    }

    public static function add(int|string|null $a, int|string|null $b, int $scale = 2): string
    {
        $scale = max(0, $scale);
        $pa = self::parse($a);
        $pb = self::parse($b);
        $workScale = max($scale, strlen($pa['frac']), strlen($pb['frac']));

        $da = self::toScaledDigits($pa['int'], $pa['frac'], $workScale);
        $db = self::toScaledDigits($pb['int'], $pb['frac'], $workScale);

        if ($pa['neg'] === $pb['neg']) {
            $sum = self::addUnsignedDigits($da, $db);
            $neg = $pa['neg'];
        } else {
            $cmp = self::compareUnsignedDigits($da, $db);
            if ($cmp === 0) {
                return self::normalize('0', $scale);
            }
            if ($cmp > 0) {
                $sum = self::subUnsignedDigits($da, $db);
                $neg = $pa['neg'];
            } else {
                $sum = self::subUnsignedDigits($db, $da);
                $neg = $pb['neg'];
            }
        }

        return self::fromScaledDigits($sum, $workScale, $neg, $scale);
    }

    public static function sub(int|string|null $a, int|string|null $b, int $scale = 2): string
    {
        $pb = self::parse($b);
        $negB = ($pb['int'] === '0' && trim($pb['frac'], '0') === '')
            ? '0'
            : (($pb['neg'] ? '' : '-') . $pb['int'] . ($pb['frac'] !== '' ? '.' . $pb['frac'] : ''));
        return self::add($a, $negB, $scale);
    }

    public static function mul(int|string|null $a, int|string|null $b, int $scale = 2): string
    {
        $scale = max(0, $scale);
        $pa = self::parse($a);
        $pb = self::parse($b);

        $scaleA = strlen($pa['frac']);
        $scaleB = strlen($pb['frac']);
        $totalScale = $scaleA + $scaleB;

        $da = ltrim($pa['int'] . $pa['frac'], '0');
        $db = ltrim($pb['int'] . $pb['frac'], '0');
        if ($da === '' || $db === '') {
            return self::normalize('0', $scale);
        }

        $neg = ($pa['neg'] !== $pb['neg']);
        if (function_exists('bcmul')) {
            $prod = bcmul($da, $db, 0);
        } else {
            $prod = self::mulUnsignedDigits($da, $db);
        }

        return self::fromScaledDigits($prod, $totalScale, $neg, $scale);
    }

    public static function div(int|string|null $a, int|string|null $b, int $scale = 8): string
    {
        $scale = max(0, $scale);
        $pa = self::parse($a);
        $pb = self::parse($b);

        $daRaw = ltrim($pa['int'] . $pa['frac'], '0');
        $dbRaw = ltrim($pb['int'] . $pb['frac'], '0');
        if ($dbRaw === '') {
            throw new RuntimeException('Pembagian dengan nol tidak diizinkan.');
        }
        if ($daRaw === '') {
            return self::normalize('0', $scale);
        }

        $neg = ($pa['neg'] !== $pb['neg']);
        $diffScale = strlen($pb['frac']) - strlen($pa['frac']);
        $calcScale = $scale + 2;

        if ($diffScale >= 0) {
            $numerator = $daRaw . str_repeat('0', $diffScale + $calcScale);
            $denominator = $dbRaw;
        } else {
            $numerator = $daRaw . str_repeat('0', $calcScale);
            $denominator = $dbRaw . str_repeat('0', -$diffScale);
        }

        if (function_exists('bcdiv')) {
            $quotient = bcdiv($numerator, $denominator, 0);
        } else {
            $quotient = self::divFloorUnsignedDigits($numerator, $denominator);
        }

        return self::fromScaledDigits($quotient, $calcScale, $neg, $scale);
    }

    public static function percentage(int|string|null $amount, int|string|null $percent, int $scale = 2): string
    {
        $prod = self::mul($amount, $percent, $scale + 4);
        return self::div($prod, '100', $scale);
    }

    public static function sum(array $values, int $scale = 2): string
    {
        $total = self::normalize('0', $scale);
        foreach ($values as $value) {
            $total = self::add($total, $value, $scale);
        }
        return $total;
    }

    public static function compare(int|string|null $a, int|string|null $b, int $scale = 8): int
    {
        $pa = self::parse($a);
        $pb = self::parse($b);
        $workScale = max($scale, strlen($pa['frac']), strlen($pb['frac']));

        $da = self::toScaledDigits($pa['int'], $pa['frac'], $workScale);
        $db = self::toScaledDigits($pb['int'], $pb['frac'], $workScale);

        $zeroA = ($da === '0');
        $zeroB = ($db === '0');
        if ($zeroA && $zeroB) {
            return 0;
        }
        $negA = $pa['neg'] && !$zeroA;
        $negB = $pb['neg'] && !$zeroB;

        if ($negA !== $negB) {
            return $negA ? -1 : 1;
        }

        $cmp = self::compareUnsignedDigits($da, $db);
        return $negA ? -$cmp : $cmp;
    }

    public static function isZero(int|string|null $a, int $scale = 8): bool
    {
        return self::compare($a, '0', $scale) === 0;
    }

    public static function isPositive(int|string|null $a, int $scale = 8): bool
    {
        return self::compare($a, '0', $scale) > 0;
    }

    public static function isNegative(int|string|null $a, int $scale = 8): bool
    {
        return self::compare($a, '0', $scale) < 0;
    }

    public static function min(int|string|null $a, int|string|null $b, int $scale = 2): string
    {
        return self::compare($a, $b, max($scale, 8)) <= 0
            ? self::normalize($a, $scale)
            : self::normalize($b, $scale);
    }

    public static function max(int|string|null $a, int|string|null $b, int $scale = 2): string
    {
        return self::compare($a, $b, max($scale, 8)) >= 0
            ? self::normalize($a, $scale)
            : self::normalize($b, $scale);
    }

    public static function floorUnit(int|string|null $value, int $unit): string
    {
        if ($unit <= 1) {
            $parsed = self::parse($value);
            if (!$parsed['neg']) {
                return self::normalize($parsed['int'], 2);
            }
            $hasFrac = (trim($parsed['frac'], '0') !== '');
            $intVal = $hasFrac ? self::addUnsignedDigits($parsed['int'], '1') : $parsed['int'];
            return self::normalize(($intVal === '0' ? '0' : '-' . $intVal), 2);
        }

        $unitStr = (string)$unit;
        $quot = self::div($value, $unitStr, 8);
        $qParsed = self::parse($quot);
        if (!$qParsed['neg']) {
            $floorInt = $qParsed['int'];
        } else {
            $hasFrac = (trim($qParsed['frac'], '0') !== '');
            $floorInt = $hasFrac ? self::addUnsignedDigits($qParsed['int'], '1') : $qParsed['int'];
            $floorInt = ($floorInt === '0') ? '0' : '-' . $floorInt;
        }
        return self::mul($floorInt, $unitStr, 2);
    }

    public static function ceilUnit(int|string|null $value, int $unit): string
    {
        if ($unit <= 1) {
            $parsed = self::parse($value);
            $hasFrac = (trim($parsed['frac'], '0') !== '');
            if (!$parsed['neg']) {
                $intVal = $hasFrac ? self::addUnsignedDigits($parsed['int'], '1') : $parsed['int'];
                return self::normalize($intVal, 2);
            }
            return self::normalize(($parsed['int'] === '0' ? '0' : '-' . $parsed['int']), 2);
        }

        $unitStr = (string)$unit;
        $quot = self::div($value, $unitStr, 8);
        $qParsed = self::parse($quot);
        $hasFrac = (trim($qParsed['frac'], '0') !== '');
        if (!$qParsed['neg']) {
            $ceilInt = $hasFrac ? self::addUnsignedDigits($qParsed['int'], '1') : $qParsed['int'];
        } else {
            $ceilInt = ($qParsed['int'] === '0') ? '0' : '-' . $qParsed['int'];
        }
        return self::mul($ceilInt, $unitStr, 2);
    }

    public static function roundUnitHalfUp(int|string|null $value, int $unit): string
    {
        if ($unit <= 1) {
            return self::normalize(self::normalize($value, 0), 2);
        }
        $unitStr = (string)$unit;
        $quot = self::div($value, $unitStr, 6);
        $roundedQuot = self::normalize($quot, 0);
        return self::mul($roundedQuot, $unitStr, 2);
    }

    public static function applyPolicyRounding(int|string|null $value, string $mode): string
    {
        return match (strtoupper(trim($mode))) {
            'ROUND_1' => self::roundUnitHalfUp($value, 1),
            'ROUND_100' => self::roundUnitHalfUp($value, 100),
            'ROUND_1000' => self::roundUnitHalfUp($value, 1000),
            'FLOOR_100' => self::floorUnit($value, 100),
            'CEIL_100' => self::ceilUnit($value, 100),
            default => self::normalize($value, 2),
        };
    }

    public static function formatRupiah(int|string|null $value, int $decimals = 2): string
    {
        $decimals = max(0, $decimals);
        $norm = self::normalize($value, $decimals);
        $neg = str_starts_with($norm, '-');
        if ($neg) {
            $norm = substr($norm, 1);
        }

        $parts = explode('.', $norm, 2);
        $intPart = $parts[0];
        $fracPart = $parts[1] ?? '';

        $len = strlen($intPart);
        $grouped = '';
        for ($i = 0; $i < $len; $i++) {
            if ($i > 0 && (($len - $i) % 3 === 0)) {
                $grouped .= '.';
            }
            $grouped .= $intPart[$i];
        }

        $formatted = $decimals > 0 ? ($grouped . ',' . $fracPart) : $grouped;
        return ($neg ? '-Rp ' : 'Rp ') . $formatted;
    }

    private static function toScaledDigits(string $intPart, string $fracPart, int $scale): string
    {
        $paddedFrac = str_pad($fracPart, $scale, '0', STR_PAD_RIGHT);
        $digits = ltrim($intPart . $paddedFrac, '0');
        return $digits === '' ? '0' : $digits;
    }

    private static function fromScaledDigits(string $digits, int $currentScale, bool $neg, int $targetScale): string
    {
        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return self::normalize('0', $targetScale);
        }

        if ($currentScale === 0) {
            $intPart = $digits;
            $fracPart = '';
        } else {
            if (strlen($digits) <= $currentScale) {
                $digits = str_pad($digits, $currentScale + 1, '0', STR_PAD_LEFT);
            }
            $splitAt = strlen($digits) - $currentScale;
            $intPart = substr($digits, 0, $splitAt);
            $fracPart = substr($digits, $splitAt);
        }

        $rounded = self::roundDigitsHalfUp($intPart, $fracPart, $targetScale);
        $finalInt = ltrim($rounded['int'], '0');
        if ($finalInt === '') {
            $finalInt = '0';
        }
        $finalFrac = $rounded['frac'];
        $isZero = ($finalInt === '0' && trim($finalFrac, '0') === '');

        $prefix = ($neg && !$isZero) ? '-' : '';
        if ($targetScale === 0) {
            return $prefix . $finalInt;
        }
        return $prefix . $finalInt . '.' . str_pad($finalFrac, $targetScale, '0', STR_PAD_RIGHT);
    }

    private static function roundDigitsHalfUp(string $intPart, string $fracPart, int $targetScale): array
    {
        if (strlen($fracPart) <= $targetScale) {
            return [
                'int' => $intPart === '' ? '0' : $intPart,
                'frac' => str_pad($fracPart, $targetScale, '0', STR_PAD_RIGHT),
            ];
        }

        $keepFrac = $targetScale > 0 ? substr($fracPart, 0, $targetScale) : '';
        $nextDigit = (int)$fracPart[$targetScale];
        if ($nextDigit < 5) {
            return [
                'int' => $intPart === '' ? '0' : $intPart,
                'frac' => $keepFrac,
            ];
        }

        if ($targetScale === 0) {
            return [
                'int' => self::addUnsignedDigits($intPart === '' ? '0' : $intPart, '1'),
                'frac' => '',
            ];
        }

        $combined = ($intPart === '' ? '0' : $intPart) . $keepFrac;
        $incremented = self::addUnsignedDigits($combined, '1');
        if (strlen($incremented) <= $targetScale) {
            $incremented = str_pad($incremented, $targetScale + 1, '0', STR_PAD_LEFT);
        }
        $splitAt = strlen($incremented) - $targetScale;

        return [
            'int' => substr($incremented, 0, $splitAt),
            'frac' => substr($incremented, $splitAt),
        ];
    }

    private static function compareUnsignedDigits(string $a, string $b): int
    {
        $a = ltrim($a, '0');
        $b = ltrim($b, '0');
        $la = strlen($a);
        $lb = strlen($b);
        if ($la !== $lb) {
            return $la <=> $lb;
        }
        return $a <=> $b;
    }

    private static function addUnsignedDigits(string $a, string $b): string
    {
        if (function_exists('bcadd')) {
            return bcadd($a, $b, 0);
        }

        $i = strlen($a) - 1;
        $j = strlen($b) - 1;
        $carry = 0;
        $res = '';

        while ($i >= 0 || $j >= 0 || $carry > 0) {
            $da = $i >= 0 ? (int)$a[$i] : 0;
            $db = $j >= 0 ? (int)$b[$j] : 0;
            $sum = $da + $db + $carry;
            $res = (string)($sum % 10) . $res;
            $carry = intdiv($sum, 10);
            $i--;
            $j--;
        }

        $res = ltrim($res, '0');
        return $res === '' ? '0' : $res;
    }

    private static function subUnsignedDigits(string $a, string $b): string
    {
        if (function_exists('bcsub')) {
            return bcsub($a, $b, 0);
        }

        $i = strlen($a) - 1;
        $j = strlen($b) - 1;
        $borrow = 0;
        $res = '';

        while ($i >= 0) {
            $da = (int)$a[$i] - $borrow;
            $db = $j >= 0 ? (int)$b[$j] : 0;
            if ($da < $db) {
                $da += 10;
                $borrow = 1;
            } else {
                $borrow = 0;
            }
            $res = (string)($da - $db) . $res;
            $i--;
            $j--;
        }

        $res = ltrim($res, '0');
        return $res === '' ? '0' : $res;
    }

    private static function mulUnsignedDigits(string $a, string $b): string
    {
        $a = ltrim($a, '0');
        $b = ltrim($b, '0');
        if ($a === '' || $b === '') {
            return '0';
        }

        $lenA = strlen($a);
        $lenB = strlen($b);
        $pos = array_fill(0, $lenA + $lenB, 0);

        for ($i = $lenA - 1; $i >= 0; $i--) {
            $da = (int)$a[$i];
            for ($j = $lenB - 1; $j >= 0; $j--) {
                $mul = $da * (int)$b[$j];
                $p1 = $i + $j;
                $p2 = $i + $j + 1;
                $sum = $mul + $pos[$p2];
                $pos[$p2] = $sum % 10;
                $pos[$p1] += intdiv($sum, 10);
            }
        }

        $res = ltrim(implode('', $pos), '0');
        return $res === '' ? '0' : $res;
    }

    private static function divFloorUnsignedDigits(string $numerator, string $denominator): string
    {
        $numerator = ltrim($numerator, '0');
        $denominator = ltrim($denominator, '0');
        if ($denominator === '') {
            throw new RuntimeException('Pembagian dengan nol tidak diizinkan.');
        }
        if ($numerator === '' || self::compareUnsignedDigits($numerator, $denominator) < 0) {
            return '0';
        }

        $quotient = '';
        $remainder = '0';
        $len = strlen($numerator);

        for ($i = 0; $i < $len; $i++) {
            $remainder = ltrim($remainder . $numerator[$i], '0');
            if ($remainder === '') {
                $remainder = '0';
            }

            if (self::compareUnsignedDigits($remainder, $denominator) < 0) {
                $quotient .= '0';
                continue;
            }

            $qDigit = 0;
            for ($d = 9; $d >= 1; $d--) {
                $prod = self::mulUnsignedDigits($denominator, (string)$d);
                if (self::compareUnsignedDigits($prod, $remainder) <= 0) {
                    $qDigit = $d;
                    $remainder = self::subUnsignedDigits($remainder, $prod);
                    break;
                }
            }
            $quotient .= (string)$qDigit;
        }

        $quotient = ltrim($quotient, '0');
        return $quotient === '' ? '0' : $quotient;
    }
}
