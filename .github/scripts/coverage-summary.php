<?php
// Renders a Markdown coverage table from a Clover report for the GitHub job summary.
// Usage: php coverage-summary.php coverage/clover.xml [threshold] [label]

[$script, $file] = $argv + [null, 'coverage/clover.xml'];
$threshold = (float) ($argv[2] ?? 80);
$label = $argv[3] ?? '';

if (!is_file($file)) {
    fwrite(STDERR, "Clover report not found: {$file}\n");
    exit(1);
}

$xml = simplexml_load_file($file);
$bar = static function (float $pct): string {
    $filled = (int) round($pct / 10);
    return str_repeat('█', $filled) . str_repeat('░', 10 - $filled);
};
$icon = static fn (float $pct): string => $pct >= $threshold ? '🟢' : ($pct >= $threshold - 20 ? '🟡' : '🔴');
$pct = static fn (int $covered, int $total): float => $total === 0 ? 100.0 : round($covered / $total * 100, 2);

$rows = [];
foreach ($xml->xpath('//file') as $f) {
    $m = $f->metrics;
    $rows[] = [
        str_replace(chr(92), '/',(string) $f['name']),
        (int) $m['coveredstatements'], (int) $m['statements'],
        (int) $m['coveredmethods'], (int) $m['methods'],
    ];
}
usort($rows, static fn ($a, $b) => $pct($a[1], $a[2]) <=> $pct($b[1], $b[2]));

$m = $xml->project->metrics;
$total = $pct((int) $m['coveredstatements'], (int) $m['statements']);
$status = $total >= $threshold ? 'passing' : 'below threshold';

$out = "## " . $icon($total) . " Code coverage" . ($label !== '' ? " ({$label})" : '') . "\n\n";
$out .= sprintf("**%.2f%%** line coverage — %s (threshold %s%%)\n\n", $total, $status, sprintf('%g', $threshold));
$out .= "| File | Lines | Coverage | Methods |\n|---|---|---|---|\n";
foreach ($rows as [$name, $cs, $s, $cm, $mm]) {
    $p = $pct($cs, $s);
    $short = preg_match('#(src/.+)$#', $name, $mt) ? $mt[1] : basename($name);
    $out .= sprintf("| `%s` | %d / %d | %s %s **%.1f%%** | %d / %d |\n", $short, $cs, $s, $icon($p), $bar($p), $p, $cm, $mm);
}
$out .= sprintf("| **Total** | **%d / %d** | %s %s **%.2f%%** | **%d / %d** |\n",
    (int) $m['coveredstatements'], (int) $m['statements'], $icon($total), $bar($total), $total,
    (int) $m['coveredmethods'], (int) $m['methods']);

echo $out;
