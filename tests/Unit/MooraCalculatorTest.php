<?php

namespace Tests\Unit;

use App\Services\MooraCalculator;
use PHPUnit\Framework\TestCase;

class MooraCalculatorTest extends TestCase
{
    public function test_cost_normalization_and_competition_ranking(): void
    {
        $result = (new MooraCalculator)->calculate([1 => [0, 150, 150, 150, 150, 150], 2 => [1, 300, 300, 300, 300, 300]]);
        $this->assertEqualsWithDelta(0.4024922359, $result['rows'][1]['yi'], 1e-8);
        $this->assertEqualsWithDelta(0.7049844719, $result['rows'][2]['yi'], 1e-8);
        $this->assertSame(1, $result['rows'][2]['rank']);
        $row = $result['rows'][2];
        $this->assertEqualsWithDelta(array_sum(array_slice($row['weighted'], 1)), $row['benefit_total'], 1e-12);
        $this->assertEqualsWithDelta($row['weighted'][0], $row['cost_total'], 1e-12);
        $this->assertEqualsWithDelta($row['benefit_total'] - $row['cost_total'], $row['yi'], 1e-12);
        $ties = (new MooraCalculator)->calculate([1 => [0, 300, 300, 300, 300, 300], 2 => [0, 300, 300, 300, 300, 300], 3 => [0, 150, 150, 150, 150, 150]]);
        $this->assertSame([1, 1, 3], array_column($ties['rows'], 'rank'));
        $this->assertSame(0.0, $ties['divisors'][0]);
    }

    public function test_argmax_returns_highest_value_and_first_key_on_ties(): void
    {
        $calculator = new MooraCalculator;

        $this->assertSame(2, $calculator->argmax([1 => 0.10, 2 => 0.30, 3 => 0.20]));
        $this->assertSame(1, $calculator->argmax([1 => 0.30, 2 => 0.30]));
        $this->assertNull($calculator->argmax([]));
    }

    public function test_zero_benefit_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new MooraCalculator)->calculate([[0, 0, 150, 150, 150, 150]]);
    }
}
