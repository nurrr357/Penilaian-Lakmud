<?php

namespace App\Services\Spearman;

/**
 * Membuat diagram SVG sebar dan histogram tanpa pustaka grafik, supaya halaman
 * Spearman tetap ringan dan dapat diuji sebagai HTML biasa.
 */
class SpearmanChart
{
    private const WIDTH = 640;

    private const HEIGHT = 360;

    private const PLOT_TOP = 24;

    private const PLOT_RIGHT = 20;

    private const PLOT_BOTTOM = 48;

    private const PLOT_LEFT = 60;

    /**
     * @param  array<int, array{0: int|float, 1: int|float}>  $points
     */
    public function scatter(array $points, string $label = 'Diagram sebar peringkat', array $names = []): string
    {
        $maxRank = 1;

        foreach ($points as $point) {
            $maxRank = max($maxRank, (int) ceil((float) ($point[0] ?? 1)), (int) ceil((float) ($point[1] ?? 1)));
        }

        $plotWidth = self::WIDTH - self::PLOT_LEFT - self::PLOT_RIGHT;
        $plotHeight = self::HEIGHT - self::PLOT_TOP - self::PLOT_BOTTOM;
        $scaleX = fn (float $rank): float => self::PLOT_LEFT + (($rank - 1) / max(1, $maxRank - 1)) * $plotWidth;
        $scaleY = fn (float $rank): float => self::PLOT_TOP + $plotHeight - (($rank - 1) / max(1, $maxRank - 1)) * $plotHeight;
        $ticks = $this->ticks($maxRank);
        $pointRadius = count($points) > 200 ? 2 : (count($points) > 60 ? 2.5 : 3.5);

        $parts = [sprintf(
            '<svg class="spearman-chart" viewBox="0 0 %d %d" role="img" aria-label="%s" xmlns="http://www.w3.org/2000/svg">',
            self::WIDTH,
            self::HEIGHT,
            $this->escape($label),
        )];

        foreach ($ticks as $tick) {
            $x = $scaleX((float) $tick);
            $y = $scaleY((float) $tick);
            $parts[] = sprintf('<line class="spearman-chart__grid" x1="%.1f" y1="%d" x2="%.1f" y2="%d"/>', $x, self::PLOT_TOP, $x, self::PLOT_TOP + $plotHeight);
            $parts[] = sprintf('<line class="spearman-chart__grid" x1="%d" y1="%.1f" x2="%d" y2="%.1f"/>', self::PLOT_LEFT, $y, self::PLOT_LEFT + $plotWidth, $y);
            $parts[] = sprintf('<text class="spearman-chart__tick" x="%.1f" y="%d" text-anchor="middle">%d</text>', $x, self::PLOT_TOP + $plotHeight + 20, $tick);
            $parts[] = sprintf('<text class="spearman-chart__tick" x="%d" y="%.1f" text-anchor="end">%d</text>', self::PLOT_LEFT - 10, $y + 4, $tick);
        }

        $parts[] = sprintf('<line class="spearman-chart__axis" x1="%d" y1="%d" x2="%d" y2="%d"/>', self::PLOT_LEFT, self::PLOT_TOP, self::PLOT_LEFT, self::PLOT_TOP + $plotHeight);
        $parts[] = sprintf('<line class="spearman-chart__axis" x1="%d" y1="%d" x2="%d" y2="%d"/>', self::PLOT_LEFT, self::PLOT_TOP + $plotHeight, self::PLOT_LEFT + $plotWidth, self::PLOT_TOP + $plotHeight);
        $diagonalTip = 'Garis putus-putus: Rank 5 Aspek = Rank MOORA. Titik di garis berarti urutan sama; jarak dari garis menunjukkan selisih rank.';
        $parts[] = sprintf(
            '<line class="spearman-chart__diagonal-hit" x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" data-tip="%s"><title>%s</title></line>',
            $scaleX(1),
            $scaleY(1),
            $scaleX((float) $maxRank),
            $scaleY((float) $maxRank),
            $this->escape($diagonalTip),
            $this->escape($diagonalTip),
        );
        $parts[] = sprintf(
            '<line class="spearman-chart__diagonal" x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f"/>',
            $scaleX(1),
            $scaleY(1),
            $scaleX((float) $maxRank),
            $scaleY((float) $maxRank),
        );

        foreach ($points as $index => $point) {
            $rankX = (float) ($point[0] ?? 1);
            $rankY = (float) ($point[1] ?? 1);
            $name = $names[$index] ?? null;
            $tip = $name === null
                ? sprintf('Rank 5 Aspek %s, Rank MOORA %s', $this->formatTick($rankX), $this->formatTick($rankY))
                : sprintf('%s: Rank 5 Aspek %s, Rank MOORA %s, selisih %s', $name, $this->formatTick($rankX), $this->formatTick($rankY), $this->formatTick(abs($rankX - $rankY)));

            $parts[] = sprintf(
                '<circle class="spearman-chart__point" cx="%.1f" cy="%.1f" r="%s" data-tip="%s"><title>%s</title></circle>',
                $scaleX($rankX),
                $scaleY($rankY),
                $pointRadius,
                $this->escape($tip),
                $this->escape($tip),
            );
        }

        $parts[] = sprintf('<text class="spearman-chart__label" x="%d" y="%d" text-anchor="middle">Rank 5 Aspek</text>', self::PLOT_LEFT + (int) ($plotWidth / 2), self::HEIGHT - 10);
        $parts[] = sprintf('<text class="spearman-chart__label" x="%d" y="%d">Rank MOORA</text>', self::PLOT_LEFT, 14);
        $parts[] = '</svg>';

        return implode('', $parts);
    }

    /**
     * @param  array<int, int|float>  $values
     */
    public function histogram(array $values, int $bins = 10, string $label = 'Histogram selisih peringkat'): string
    {
        $values = array_values(array_map('floatval', $values));
        $bins = max(1, min($bins, 20));
        $counts = array_fill(0, $bins, 0);
        $minimum = $values === [] ? 0.0 : min($values);
        $maximum = $values === [] ? 0.0 : max($values);
        $range = 0.0;

        if ($values !== []) {
            $range = $maximum - $minimum;

            foreach ($values as $value) {
                $index = $range <= 0.0
                    ? 0
                    : min($bins - 1, max(0, (int) floor((($value - $minimum) / $range) * $bins)));
                $counts[$index]++;
            }
        }

        $plotWidth = self::WIDTH - self::PLOT_LEFT - self::PLOT_RIGHT;
        $plotHeight = self::HEIGHT - self::PLOT_TOP - self::PLOT_BOTTOM;
        $maxCount = max(1, max($counts));
        $barWidth = $plotWidth / $bins;
        $barGap = min(8.0, $barWidth * 0.18);

        $parts = [sprintf(
            '<svg class="spearman-chart" viewBox="0 0 %d %d" role="img" aria-label="%s" xmlns="http://www.w3.org/2000/svg">',
            self::WIDTH,
            self::HEIGHT,
            $this->escape($label),
        )];

        foreach ([0, $maxCount] as $tick) {
            $y = self::PLOT_TOP + $plotHeight - ($tick / $maxCount) * $plotHeight;
            $parts[] = sprintf('<line class="spearman-chart__grid" x1="%d" y1="%.1f" x2="%d" y2="%.1f"/>', self::PLOT_LEFT, $y, self::PLOT_LEFT + $plotWidth, $y);
            $parts[] = sprintf('<text class="spearman-chart__tick" x="%d" y="%.1f" text-anchor="end">%d</text>', self::PLOT_LEFT - 10, $y + 4, $tick);
        }

        foreach ($counts as $index => $count) {
            if ($count === 0) {
                continue;
            }

            $barHeight = ($count / $maxCount) * $plotHeight;
            $x = self::PLOT_LEFT + ($index * $barWidth) + ($barGap / 2);
            $y = self::PLOT_TOP + $plotHeight - $barHeight;
            $low = $range <= 0.0 ? $minimum : $minimum + ($index * ($range / $bins));
            $high = $range <= 0.0 ? $minimum : $minimum + (($index + 1) * ($range / $bins));
            $tip = sprintf('Selisih %s sampai %s: %d peserta', $this->formatTick($low), $this->formatTick($high), $count);
            $parts[] = sprintf(
                '<rect class="spearman-chart__bar" x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="3" data-tip="%s"><title>%s</title></rect>',
                $x,
                $y,
                $barWidth - $barGap,
                $barHeight,
                $this->escape($tip),
                $this->escape($tip),
            );
        }

        $parts[] = sprintf('<line class="spearman-chart__axis" x1="%d" y1="%d" x2="%d" y2="%d"/>', self::PLOT_LEFT, self::PLOT_TOP, self::PLOT_LEFT, self::PLOT_TOP + $plotHeight);
        $parts[] = sprintf('<line class="spearman-chart__axis" x1="%d" y1="%d" x2="%d" y2="%d"/>', self::PLOT_LEFT, self::PLOT_TOP + $plotHeight, self::PLOT_LEFT + $plotWidth, self::PLOT_TOP + $plotHeight);
        $parts[] = sprintf('<text class="spearman-chart__label" x="%d" y="%d" text-anchor="middle">Selisih peringkat absolut</text>', self::PLOT_LEFT + (int) ($plotWidth / 2), self::HEIGHT - 10);
        $parts[] = sprintf('<text class="spearman-chart__label" x="%d" y="%d">Jumlah peserta</text>', self::PLOT_LEFT, 14);
        $parts[] = sprintf('<text class="spearman-chart__tick" x="%d" y="%d" text-anchor="start">%s</text>', self::PLOT_LEFT, self::PLOT_TOP + $plotHeight + 20, $this->formatTick($minimum));

        if ($maximum > $minimum) {
            $parts[] = sprintf('<text class="spearman-chart__tick" x="%d" y="%d" text-anchor="end">%s</text>', self::PLOT_LEFT + $plotWidth, self::PLOT_TOP + $plotHeight + 20, $this->formatTick($maximum));
        }

        $parts[] = '</svg>';

        return implode('', $parts);
    }

    /**
     * Grafik batang untuk nilai per peserta atau ringkasan per kegiatan.
     *
     * @param  array<int, array{label: string, value: float|int}>  $items
     */
    public function bars(array $items, string $label, string $valueLabel, int $decimals = 2, string $modifier = 'primary'): string
    {
        $items = array_values($items);

        if ($items === []) {
            return '';
        }

        $count = count($items);
        $values = array_map(fn (array $item): float => max(0.0, (float) $item['value']), $items);
        $maximum = max(1.0, max($values));
        $width = max(self::WIDTH, min(6000, $count * 18 + self::PLOT_LEFT + self::PLOT_RIGHT));
        $plotWidth = $width - self::PLOT_LEFT - self::PLOT_RIGHT;
        $plotHeight = self::HEIGHT - self::PLOT_TOP - self::PLOT_BOTTOM;
        $slot = $plotWidth / $count;
        $gap = min(8.0, $slot * 0.2);
        $barWidth = max(1.0, $slot - $gap);
        $labelStep = max(1, (int) ceil($count / 12));
        $minWidth = $width > self::WIDTH ? $width : 0;

        $parts = [sprintf(
            '<svg class="spearman-chart" viewBox="0 0 %d %d" style="min-width:%dpx" role="img" aria-label="%s" xmlns="http://www.w3.org/2000/svg">',
            $width,
            self::HEIGHT,
            $minWidth,
            $this->escape($label),
        )];

        foreach ([0.0, $maximum / 2, $maximum] as $tick) {
            $y = self::PLOT_TOP + $plotHeight - ($tick / $maximum) * $plotHeight;
            $parts[] = sprintf('<line class="spearman-chart__grid" x1="%d" y1="%.1f" x2="%d" y2="%.1f"/>', self::PLOT_LEFT, $y, $width - self::PLOT_RIGHT, $y);
            $parts[] = sprintf('<text class="spearman-chart__tick" x="%d" y="%.1f" text-anchor="end">%s</text>', self::PLOT_LEFT - 10, $y + 4, $this->escape($this->formatTick($tick)));
        }

        foreach ($items as $index => $item) {
            $value = $values[$index];
            $barHeight = ($value / $maximum) * $plotHeight;
            $x = self::PLOT_LEFT + ($index * $slot) + ($gap / 2);
            $y = self::PLOT_TOP + $plotHeight - $barHeight;
            $tip = sprintf('%s: %s %s', $item['label'], $this->formatValue($value, $decimals), $valueLabel);

            $parts[] = sprintf(
                '<rect class="spearman-chart__bar spearman-chart__bar--%s" x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="2" data-tip="%s"><title>%s</title></rect>',
                $this->escape($modifier),
                $x,
                $y,
                $barWidth,
                $barHeight,
                $this->escape($tip),
                $this->escape($tip),
            );

            if ($index % $labelStep === 0) {
                $labelX = $x + ($barWidth / 2);
                $labelY = self::PLOT_TOP + $plotHeight + 18;
                $parts[] = sprintf(
                    '<text class="spearman-chart__xlabel" x="%.1f" y="%d" text-anchor="end" transform="rotate(-35 %.1f %d)">%s</text>',
                    $labelX,
                    $labelY,
                    $labelX,
                    $labelY,
                    $this->escape($item['label']),
                );
            }
        }

        $parts[] = sprintf('<line class="spearman-chart__axis" x1="%d" y1="%d" x2="%d" y2="%d"/>', self::PLOT_LEFT, self::PLOT_TOP, self::PLOT_LEFT, self::PLOT_TOP + $plotHeight);
        $parts[] = sprintf('<line class="spearman-chart__axis" x1="%d" y1="%d" x2="%d" y2="%d"/>', self::PLOT_LEFT, self::PLOT_TOP + $plotHeight, $width - self::PLOT_RIGHT, self::PLOT_TOP + $plotHeight);
        $parts[] = '</svg>';

        return implode('', $parts);
    }

    /**
     * @return list<int>
     */
    private function ticks(int $maximum): array
    {
        $ticks = [1, (int) round($maximum / 2), $maximum];
        $ticks = array_values(array_unique(array_filter($ticks, fn (int $tick): bool => $tick >= 1 && $tick <= $maximum)));
        sort($ticks);

        return $ticks;
    }

    private function formatTick(float $value): string
    {
        $text = number_format($value, 2, ',', '.');
        $text = rtrim(rtrim($text, '0'), ',');

        return $text === '-0' ? '0' : $text;
    }

    private function formatValue(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
