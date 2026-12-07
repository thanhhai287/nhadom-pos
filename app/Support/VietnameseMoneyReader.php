<?php

namespace App\Support;

class VietnameseMoneyReader
{
    private const DIGITS = [
        0 => 'không',
        1 => 'một',
        2 => 'hai',
        3 => 'ba',
        4 => 'bốn',
        5 => 'năm',
        6 => 'sáu',
        7 => 'bảy',
        8 => 'tám',
        9 => 'chín',
    ];

    private const SUB_UNITS = [
        0 => '',
        1 => 'nghìn',
        2 => 'triệu',
    ];

    /**
     * Convert an integer VND amount into standard Vietnamese words ending with "đồng".
     */
    public static function read(int $vnd): string
    {
        if ($vnd === 0) {
            return 'Không đồng';
        }

        $isNegative = $vnd < 0;
        $absValue = abs($vnd);

        // Split into 9-digit blocks (each block = 10^9 = "tỷ")
        $billionBlocks = [];
        $remaining = $absValue;
        while ($remaining > 0) {
            $billionBlocks[] = $remaining % 1000000000;
            $remaining = intdiv($remaining, 1000000000);
        }

        $totalBlocks = count($billionBlocks);
        $parts = [];
        $hasHigherNonZeroGroup = false;

        for ($blockIdx = $totalBlocks - 1; $blockIdx >= 0; $blockIdx--) {
            $blockValue = $billionBlocks[$blockIdx];

            if ($blockValue > 0) {
                $blockWords = self::readNineDigitBlock($blockValue, $hasHigherNonZeroGroup);
                $hasHigherNonZeroGroup = true;

                if ($blockIdx > 0) {
                    $tySuffix = implode(' ', array_fill(0, $blockIdx, 'tỷ'));
                    $blockWords .= ' ' . $tySuffix;
                }

                $parts[] = $blockWords;
            } elseif ($blockIdx > 0 && $hasHigherNonZeroGroup) {
                // e.g., 10^18 where an intermediate billion block is 0
                // Not needed for < 10^18, handled cleanly if encountered
            }
        }

        $sentence = trim(preg_replace('/\s+/', ' ', implode(' ', $parts)) ?? '');
        if ($isNegative) {
            $sentence = 'âm ' . $sentence;
        }

        $capitalized = mb_strtoupper(mb_substr($sentence, 0, 1, 'UTF-8'), 'UTF-8')
            . mb_substr($sentence, 1, null, 'UTF-8');

        return $capitalized . ' đồng';
    }

    private static function readNineDigitBlock(int $blockValue, bool $hasHigherNonZeroBeforeBlock): string
    {
        $groups = [
            0 => $blockValue % 1000,
            1 => intdiv($blockValue, 1000) % 1000,
            2 => intdiv($blockValue, 1000000) % 1000,
        ];

        $hasHigher = $hasHigherNonZeroBeforeBlock;
        $words = [];

        for ($g = 2; $g >= 0; $g--) {
            $val = $groups[$g];
            if ($val === 0) {
                continue;
            }

            $groupWords = self::readThreeDigits($val, !$hasHigher);
            $hasHigher = true;

            $unit = self::SUB_UNITS[$g];
            $words[] = $unit !== '' ? ($groupWords . ' ' . $unit) : $groupWords;
        }

        return implode(' ', $words);
    }

    private static function readThreeDigits(int $number, bool $isLeadingGroup): string
    {
        $hundreds = intdiv($number, 100);
        $tens = intdiv($number % 100, 10);
        $ones = $number % 10;

        $tokens = [];
        $hasHundreds = !$isLeadingGroup || $hundreds > 0;

        if ($hasHundreds) {
            $tokens[] = self::DIGITS[$hundreds] . ' trăm';
        }

        if ($tens === 0) {
            if ($ones > 0) {
                if ($hasHundreds) {
                    $tokens[] = 'lẻ';
                }
                $tokens[] = self::DIGITS[$ones];
            }
        } elseif ($tens === 1) {
            $tokens[] = 'mười';
            if ($ones === 5) {
                $tokens[] = 'lăm';
            } elseif ($ones > 0) {
                $tokens[] = self::DIGITS[$ones];
            }
        } else {
            $tokens[] = self::DIGITS[$tens] . ' mươi';
            if ($ones === 1) {
                $tokens[] = 'mốt';
            } elseif ($ones === 4) {
                $tokens[] = 'tư';
            } elseif ($ones === 5) {
                $tokens[] = 'lăm';
            } elseif ($ones > 0) {
                $tokens[] = self::DIGITS[$ones];
            }
        }

        return implode(' ', $tokens);
    }
}
