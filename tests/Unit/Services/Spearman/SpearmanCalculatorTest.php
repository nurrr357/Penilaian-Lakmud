<?php

namespace Tests\Unit\Services\Spearman;

use App\Services\Spearman\SpearmanCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SpearmanCalculatorTest extends TestCase
{
    public function test_ranks_values_descending_with_average_ranks_for_ties(): void
    {
        $ranks = (new SpearmanCalculator)->rankDescending([70, 80, 80, 90, 60]);

        $this->assertSame([4.0, 2.5, 2.5, 1.0, 5.0], $ranks);
    }

    public function test_matches_reference_values_without_ties(): void
    {
        $result = (new SpearmanCalculator)->analyze(
            [1, 2, 3, 4, 5, 6, 7, 8, 9, 10],
            [2, 1, 4, 3, 6, 5, 8, 7, 10, 9]
        );

        $this->assertSame(10, $result['n']);
        $this->assertEqualsWithDelta(0.9393939393939393, $result['rho'], 1e-12);
        $this->assertEqualsWithDelta(5.484052998513666e-05, $result['p_value'], 1e-12);
        $this->assertEqualsWithDelta(0.7582383165881401, $result['ci_low'], 1e-12);
        $this->assertEqualsWithDelta(0.9858958544280062, $result['ci_high'], 1e-12);
        $this->assertEqualsWithDelta(0.8824609733700643, $result['rho_squared'], 1e-12);
        $this->assertEqualsWithDelta(10.0, $result['sum_d2'], 1e-12);
        $this->assertSame([10.0, 9.0, 8.0, 7.0, 6.0, 5.0, 4.0, 3.0, 2.0, 1.0], $result['x_ranks']);
        $this->assertSame([9.0, 10.0, 7.0, 8.0, 5.0, 6.0, 3.0, 4.0, 1.0, 2.0], $result['y_ranks']);
        $this->assertSame(0, $result['x_ties']);
        $this->assertSame(0, $result['y_ties']);
    }

    public function test_matches_reference_values_with_ties(): void
    {
        $result = (new SpearmanCalculator)->analyze(
            [1, 2, 2, 3, 4, 5, 6, 7, 8, 9],
            [2, 1, 3, 3, 5, 4, 7, 6, 9, 8]
        );

        $this->assertEqualsWithDelta(0.9359756097560975, $result['rho'], 1e-12);
        $this->assertEqualsWithDelta(6.801367028457038e-05, $result['p_value'], 1e-12);
        $this->assertEqualsWithDelta(10.5, $result['sum_d2'], 1e-12);
        $this->assertSame([10.0, 8.5, 8.5, 7.0, 6.0, 5.0, 4.0, 3.0, 2.0, 1.0], $result['x_ranks']);
        $this->assertSame([9.0, 10.0, 7.5, 7.5, 5.0, 6.0, 3.0, 4.0, 1.0, 2.0], $result['y_ranks']);
        $this->assertSame(2, $result['x_ties']);
        $this->assertSame(2, $result['y_ties']);
    }

    public function test_rejects_fewer_than_three_pairs(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SpearmanCalculator)->analyze([1, 2], [2, 1]);
    }

    public function test_rejects_unequal_input_lengths(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SpearmanCalculator)->analyze([1, 2, 3], [1, 2]);
    }

    public function test_zero_variance_returns_zero_rho_and_full_interval(): void
    {
        $result = (new SpearmanCalculator)->analyze([5, 5, 5, 5], [1, 2, 3, 4]);

        $this->assertSame(0.0, $result['rho']);
        $this->assertSame(1.0, $result['p_value']);
        $this->assertSame(-1.0, $result['ci_low']);
        $this->assertSame(1.0, $result['ci_high']);
        $this->assertSame(0.0, $result['rho_squared']);
        $this->assertSame(0.0, $result['t_value']);
        $this->assertSame(4, $result['x_ties']);
    }

    public function test_perfect_positive_correlation_has_zero_p_value(): void
    {
        $result = (new SpearmanCalculator)->analyze([1, 2, 3, 4, 5], [10, 20, 30, 40, 50]);

        $this->assertSame(1.0, $result['rho']);
        $this->assertSame(0.0, $result['p_value']);
        $this->assertSame(1.0, $result['rho_squared']);
        $this->assertSame(1.0, $result['ci_low']);
        $this->assertSame(1.0, $result['ci_high']);
        $this->assertSame(0.0, $result['sum_d2']);
    }

    public function test_perfect_negative_correlation_has_zero_p_value(): void
    {
        $result = (new SpearmanCalculator)->analyze([1, 2, 3, 4, 5], [50, 40, 30, 20, 10]);

        $this->assertSame(-1.0, $result['rho']);
        $this->assertSame(0.0, $result['p_value']);
        $this->assertSame(-1.0, $result['ci_low']);
        $this->assertSame(-1.0, $result['ci_high']);
    }

    public function test_three_pairs_use_full_confidence_interval(): void
    {
        $result = (new SpearmanCalculator)->analyze([1, 2, 3], [1, 3, 2]);

        $this->assertSame(3, $result['n']);
        $this->assertEqualsWithDelta(0.5, $result['rho'], 1e-12);
        $this->assertEqualsWithDelta(2 / 3, $result['p_value'], 1e-10);
        $this->assertSame(-1.0, $result['ci_low']);
        $this->assertSame(1.0, $result['ci_high']);
    }

    public function test_three_pairs_keep_full_interval_for_perfect_correlation(): void
    {
        $result = (new SpearmanCalculator)->analyze([1, 2, 3], [30, 20, 10]);

        $this->assertSame(-1.0, $result['rho']);
        $this->assertSame(0.0, $result['p_value']);
        $this->assertSame(-1.0, $result['ci_low']);
        $this->assertSame(1.0, $result['ci_high']);
    }
}
