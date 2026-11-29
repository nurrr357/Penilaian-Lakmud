<?php

namespace App\Services\Spearman;

use InvalidArgumentException;

/**
 * Menghitung korelasi Spearman peringkat, signifikansi, dan interval kepercayaan
 * tanpa dependency statistik tambahan.
 */
class SpearmanCalculator
{
    private const CI_Z = 1.96;

    private const BETA_EPSILON = 3e-14;

    private const BETA_MAX_ITERATIONS = 200;

    private const BETA_MINIMUM = 1e-300;

    /**
     * @param  array<int, int|float>  $values
     * @return array<int, float> Peringkat 1 untuk nilai tertinggi, urutan mengikuti input.
     */
    public function rankDescending(array $values): array
    {
        $values = array_values(array_map('floatval', $values));
        $order = array_keys($values);

        usort($order, fn (int $left, int $right): int => $values[$right] <=> $values[$left]);

        $ranks = array_fill(0, count($values), 0.0);
        $position = 0;

        while ($position < count($order)) {
            $end = $position;

            while ($end + 1 < count($order) && $values[$order[$end + 1]] === $values[$order[$position]]) {
                $end++;
            }

            $averageRank = (($position + 1) + ($end + 1)) / 2;

            for ($index = $position; $index <= $end; $index++) {
                $ranks[$order[$index]] = (float) $averageRank;
            }

            $position = $end + 1;
        }

        return $ranks;
    }

    /**
     * x_ties dan y_ties menghitung observasi yang nilainya sama dengan observasi lain.
     *
     * @param  array<int, int|float>  $x
     * @param  array<int, int|float>  $y
     * @return array{
     *     n: int,
     *     rho: float,
     *     p_value: float,
     *     ci_low: float,
     *     ci_high: float,
     *     rho_squared: float,
     *     sum_d2: float,
     *     t_value: float,
     *     x_ranks: array<int, float>,
     *     y_ranks: array<int, float>,
     *     x_ties: int,
     *     y_ties: int
     * }
     */
    public function analyze(array $x, array $y): array
    {
        $x = array_values(array_map('floatval', $x));
        $y = array_values(array_map('floatval', $y));

        if (count($x) !== count($y)) {
            throw new InvalidArgumentException('Jumlah data x dan y harus sama.');
        }

        $n = count($x);

        if ($n < 3) {
            throw new InvalidArgumentException('Minimal tiga pasangan data diperlukan.');
        }

        $xRanks = $this->rankDescending($x);
        $yRanks = $this->rankDescending($y);

        $sumD2 = 0.0;

        for ($index = 0; $index < $n; $index++) {
            $sumD2 += ($xRanks[$index] - $yRanks[$index]) ** 2;
        }

        $xTies = $this->countTiedObservations($x);
        $yTies = $this->countTiedObservations($y);

        if ($this->hasZeroVariance($xRanks) || $this->hasZeroVariance($yRanks)) {
            return [
                'n' => $n,
                'rho' => 0.0,
                'p_value' => 1.0,
                'ci_low' => -1.0,
                'ci_high' => 1.0,
                'rho_squared' => 0.0,
                'sum_d2' => $sumD2,
                't_value' => 0.0,
                'x_ranks' => $xRanks,
                'y_ranks' => $yRanks,
                'x_ties' => $xTies,
                'y_ties' => $yTies,
            ];
        }

        $rho = $this->pearsonCorrelation($xRanks, $yRanks);
        $rhoSquared = $rho ** 2;
        $degreesOfFreedom = $n - 2;

        if (abs($rho) >= 1.0) {
            $tValue = $rho > 0 ? INF : -INF;
            $pValue = 0.0;
            $ciLow = $n <= 3 ? -1.0 : $rho;
            $ciHigh = $n <= 3 ? 1.0 : $rho;
        } else {
            $tValue = $rho * sqrt($degreesOfFreedom / (1 - $rhoSquared));
            $pValue = $this->twoSidedPValue($tValue, $degreesOfFreedom);

            if ($n <= 3) {
                $ciLow = -1.0;
                $ciHigh = 1.0;
            } else {
                $center = atanh($rho);
                $margin = self::CI_Z / sqrt($n - 3);
                $ciLow = max(-1.0, tanh($center - $margin));
                $ciHigh = min(1.0, tanh($center + $margin));
            }
        }

        return [
            'n' => $n,
            'rho' => $rho,
            'p_value' => $pValue,
            'ci_low' => $ciLow,
            'ci_high' => $ciHigh,
            'rho_squared' => $rhoSquared,
            'sum_d2' => $sumD2,
            't_value' => $tValue,
            'x_ranks' => $xRanks,
            'y_ranks' => $yRanks,
            'x_ties' => $xTies,
            'y_ties' => $yTies,
        ];
    }

    /**
     * @param  array<int, float>  $left
     * @param  array<int, float>  $right
     */
    private function pearsonCorrelation(array $left, array $right): float
    {
        $count = count($left);
        $leftMean = array_sum($left) / $count;
        $rightMean = array_sum($right) / $count;
        $covariance = 0.0;
        $leftVariance = 0.0;
        $rightVariance = 0.0;

        for ($index = 0; $index < $count; $index++) {
            $leftDelta = $left[$index] - $leftMean;
            $rightDelta = $right[$index] - $rightMean;
            $covariance += $leftDelta * $rightDelta;
            $leftVariance += $leftDelta ** 2;
            $rightVariance += $rightDelta ** 2;
        }

        if ($leftVariance === 0.0 || $rightVariance === 0.0) {
            return 0.0;
        }

        $rho = $covariance / sqrt($leftVariance * $rightVariance);

        return max(-1.0, min(1.0, $rho));
    }

    /**
     * @param  array<int, float>  $ranks
     */
    private function hasZeroVariance(array $ranks): bool
    {
        return count(array_unique($ranks, SORT_REGULAR)) === 1;
    }

    /**
     * @param  array<int, int|float>  $values
     */
    private function countTiedObservations(array $values): int
    {
        $counts = array_count_values(array_map('strval', $values));
        $tied = 0;

        foreach ($counts as $count) {
            if ($count > 1) {
                $tied += $count;
            }
        }

        return $tied;
    }

    private function twoSidedPValue(float $tValue, int $degreesOfFreedom): float
    {
        if (is_infinite($tValue)) {
            return 0.0;
        }

        $x = $degreesOfFreedom / ($degreesOfFreedom + $tValue ** 2);
        $pValue = $this->regularizedIncompleteBeta($degreesOfFreedom / 2, 0.5, $x);

        return max(0.0, min(1.0, $pValue));
    }

    private function regularizedIncompleteBeta(float $a, float $b, float $x): float
    {
        if ($x <= 0.0) {
            return 0.0;
        }

        if ($x >= 1.0) {
            return 1.0;
        }

        $logBeta = $this->logGamma($a + $b) - $this->logGamma($a) - $this->logGamma($b)
            + $a * log($x) + $b * log(1 - $x);
        $front = exp($logBeta);

        if ($x < ($a + 1) / ($a + $b + 2)) {
            return $front * $this->betaContinuedFraction($a, $b, $x) / $a;
        }

        return 1.0 - $front * $this->betaContinuedFraction($b, $a, 1 - $x) / $b;
    }

    private function betaContinuedFraction(float $a, float $b, float $x): float
    {
        $qab = $a + $b;
        $qap = $a + 1;
        $qam = $a - 1;
        $c = 1.0;
        $d = 1.0 - $qab * $x / $qap;

        if (abs($d) < self::BETA_MINIMUM) {
            $d = self::BETA_MINIMUM;
        }

        $d = 1.0 / $d;
        $h = $d;

        for ($iteration = 1; $iteration <= self::BETA_MAX_ITERATIONS; $iteration++) {
            $m2 = 2 * $iteration;
            $coefficient = $iteration * ($b - $iteration) * $x / (($qam + $m2) * ($a + $m2));
            $d = 1.0 + $coefficient * $d;

            if (abs($d) < self::BETA_MINIMUM) {
                $d = self::BETA_MINIMUM;
            }

            $c = 1.0 + $coefficient / $c;

            if (abs($c) < self::BETA_MINIMUM) {
                $c = self::BETA_MINIMUM;
            }

            $d = 1.0 / $d;
            $h *= $d * $c;
            $coefficient = -($a + $iteration) * ($qab + $iteration) * $x / (($a + $m2) * ($qap + $m2));
            $d = 1.0 + $coefficient * $d;

            if (abs($d) < self::BETA_MINIMUM) {
                $d = self::BETA_MINIMUM;
            }

            $c = 1.0 + $coefficient / $c;

            if (abs($c) < self::BETA_MINIMUM) {
                $c = self::BETA_MINIMUM;
            }

            $d = 1.0 / $d;
            $delta = $d * $c;
            $h *= $delta;

            if (abs($delta - 1.0) < self::BETA_EPSILON) {
                break;
            }
        }

        return $h;
    }

    private function logGamma(float $value): float
    {
        $coefficients = [
            76.18009172947146,
            -86.50532032941677,
            24.01409824083091,
            -1.231739572450155,
            0.1208650973866179e-2,
            -0.5395239384953e-5,
        ];

        $x = $value;
        $y = $value;
        $tmp = $x + 5.5;
        $tmp -= ($x + 0.5) * log($tmp);
        $series = 1.000000000190015;

        foreach ($coefficients as $coefficient) {
            $y += 1.0;
            $series += $coefficient / $y;
        }

        return -$tmp + log(2.5066282746310005 * $series / $x);
    }
}
