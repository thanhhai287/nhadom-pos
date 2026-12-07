<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SoTienBangChuTest extends TestCase
{
    /**
     * @dataProvider vietnameseMoneyCasesProvider
     */
    #[DataProvider('vietnameseMoneyCasesProvider')]
    public function test_so_tien_bang_chu_reads_vietnamese_currency_accurately(int $amount, string $expected): void
    {
        $this->assertSame($expected, so_tien_bang_chu($amount));
    }

    public static function vietnameseMoneyCasesProvider(): array
    {
        return [
            'zero' => [0, 'Không đồng'],
            'one' => [1, 'Một đồng'],
            'four_standalone' => [4, 'Bốn đồng'],
            'five_standalone' => [5, 'Năm đồng'],
            'ten' => [10, 'Mười đồng'],
            'eleven_not_mot' => [11, 'Mười một đồng'],
            'fourteen_not_tu' => [14, 'Mười bốn đồng'],
            'fifteen_lam' => [15, 'Mười lăm đồng'],
            'twenty' => [20, 'Hai mươi đồng'],
            'twenty_one_mot' => [21, 'Hai mươi mốt đồng'],
            'twenty_four_tu' => [24, 'Hai mươi tư đồng'],
            'twenty_five_lam' => [25, 'Hai mươi lăm đồng'],
            'thirty_one_mot' => [31, 'Ba mươi mốt đồng'],
            'fifty_five_lam' => [55, 'Năm mươi lăm đồng'],
            'one_hundred' => [100, 'Một trăm đồng'],
            'hundred_le_one' => [101, 'Một trăm lẻ một đồng'],
            'hundred_le_four_not_tu' => [104, 'Một trăm lẻ bốn đồng'],
            'hundred_le_five_not_lam' => [105, 'Một trăm lẻ năm đồng'],
            'hundred_eleven' => [111, 'Một trăm mười một đồng'],
            'hundred_fifteen' => [115, 'Một trăm mười lăm đồng'],
            'hundred_twenty_one' => [121, 'Một trăm hai mươi mốt đồng'],
            'hundred_twenty_four' => [124, 'Một trăm hai mươi tư đồng'],
            'hundred_twenty_five' => [125, 'Một trăm hai mươi lăm đồng'],
            'one_thousand' => [1000, 'Một nghìn đồng'],
            'thousand_zero_hundred_le_five' => [1005, 'Một nghìn không trăm lẻ năm đồng'],
            'thousand_zero_hundred_fifteen' => [1015, 'Một nghìn không trăm mười lăm đồng'],
            'thousand_zero_hundred_fifty' => [1050, 'Một nghìn không trăm năm mươi đồng'],
            'typical_pos_85k' => [85000, 'Tám mươi lăm nghìn đồng'],
            'typical_pos_95400' => [95400, 'Chín mươi lăm nghìn bốn trăm đồng'],
            'one_million' => [1000000, 'Một triệu đồng'],
            'million_le_five_dong' => [1000005, 'Một triệu không trăm lẻ năm đồng'],
            'million_le_five_thousand' => [1005000, 'Một triệu không trăm lẻ năm nghìn đồng'],
            'one_billion' => [1000000000, 'Một tỷ đồng'],
            'billion_with_million_gap' => [2050000000, 'Hai tỷ không trăm năm mươi triệu đồng'],
            'billion_with_five_dong' => [1000000005, 'Một tỷ không trăm lẻ năm đồng'],
            'one_trillion_nghin_ty' => [1000000000000, 'Một nghìn tỷ đồng'],
            'trillion_with_le_two_billion' => [1002000000000, 'Một nghìn không trăm lẻ hai tỷ đồng'],
            'complex_trillion' => [
                1234567890000,
                'Một nghìn hai trăm ba mươi tư tỷ năm trăm sáu mươi bảy triệu tám trăm chín mươi nghìn đồng',
            ],
            'negative_amount' => [-5000, 'Âm năm nghìn đồng'],
        ];
    }
}
