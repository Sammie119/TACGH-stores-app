<?php

namespace Tests\Unit;

use App\Support\QuantityExpression;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QuantityExpressionTest extends TestCase
{
    public static function valid(): array
    {
        return [
            'plain number'        => ['25', 25],
            'decimal'             => ['12.5', 12.5],
            'spec example'        => ['=20+15-5', 30],
            'precedence'          => ['=2+3*4', 14],
            'brackets'            => ['=(2+3)*4', 20],
            'division'            => ['=10/4', 2.5],
            'spaces'              => [' = 2 * ( 3 + 4 ) ', 14],
            'leading minus'       => ['=-5+10', 5],
            'rounded to 2 places' => ['=10/3', 3.33],
        ];
    }

    #[DataProvider('valid')]
    public function test_evaluates_valid_entries(string $input, float $expected): void
    {
        $this->assertSame($expected, QuantityExpression::evaluate($input));
    }

    public static function invalid(): array
    {
        return [
            'empty'             => [''],
            'letters'           => ['abc'],
            'negative plain'    => ['-5'],
            'only equals'       => ['='],
            'trailing operator' => ['=2+'],
            'divide by zero'    => ['=1/0'],
            'unbalanced'        => ['=(2+3'],
            'garbage'           => ['=2)('],
            'code injection'    => ['=system(1)'],
            'formula w/o equals'=> ['20+15'],
        ];
    }

    #[DataProvider('invalid')]
    public function test_rejects_invalid_entries(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        QuantityExpression::evaluate($input);
    }
}
