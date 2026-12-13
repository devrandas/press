<?php
/** Grafik SVG ringan tanpa library eksternal */
function chart_area(array $labels, array $series, array $colors, int $h = 190): string {
    $w = 560; $padL = 34; $padB = 24; $padT = 10; $padR = 8; $n = count($labels);
    $max = 1; foreach ($series as $vals) $max = max($max, max($vals ?: [0]));
    $step = $max <= 4 ? 1 : (int)ceil($max / 4); $top = $step * (int)ceil($max / $step);
    $iw = $w - $padL - $padR; $ih = $h - $padT - $padB;
    $x = fn($i) => $padL + ($n > 1 ? $iw * $i / ($n - 1) : $iw / 2);
    $y = fn($v) => $padT + $ih - ($top ? $ih * $v / $top : 0);
    $o = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" class="chart" role="img">';
    for ($v = 0; $v <= $top; $v += $step) $o .= '<line x1="' . $padL . '" x2="' . ($w - $padR) . '" y1="' . $y($v) . '" y2="' . $y($v) . '" class="grid"/><text x="' . ($padL - 8) . '" y="' . ($y($v) + 4) . '" text-anchor="end" class="ax">' . $v . '</text>';
    foreach ($labels as $i => $l) $o .= '<text x="' . $x($i) . '" y="' . ($h - 6) . '" text-anchor="middle" class="ax">' . e($l) . '</text>';
    $k = 0;
    foreach ($series as $name => $vals) {
        $c = $colors[$k % count($colors)]; $pts = []; foreach (array_values($vals) as $i => $v) $pts[] = round($x($i), 1) . ',' . round($y($v), 1);
        if ($k === 0) { $o .= '<defs><linearGradient id="ga" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c . '" stop-opacity=".28"/><stop offset="1" stop-color="' . $c . '" stop-opacity="0"/></linearGradient></defs>';
            $o .= '<polygon points="' . $x(0) . ',' . $y(0) . ' ' . implode(' ', $pts) . ' ' . $x($n - 1) . ',' . $y(0) . '" fill="url(#ga)"/>'; }
        $o .= '<polyline points="' . implode(' ', $pts) . '" fill="none" stroke="' . $c . '" stroke-width="2.2" stroke-linejoin="round"/>';
        foreach (array_values($vals) as $i => $v) $o .= '<circle cx="' . $x($i) . '" cy="' . $y($v) . '" r="3.2" fill="#fff" stroke="' . $c . '" stroke-width="2"><title>' . e($name . ' · ' . $labels[$i] . ': ' . $v) . '</title></circle>';
        $k++;
    }
    return $o . '</svg>';
}
function chart_donut(array $items): string { // [label => [value, color]]
    $tot = array_sum(array_column($items, 0)); $r = 62; $c = 2 * M_PI * $r; $off = 0;
    $o = '<div class="donut"><svg viewBox="0 0 160 160" width="150" height="150"><g transform="rotate(-90 80 80)"><circle cx="80" cy="80" r="' . $r . '" fill="none" stroke="#eef2f1" stroke-width="22"/>';
    if ($tot > 0) foreach ($items as $l => [$v, $col]) { if (!$v) continue; $len = $c * $v / $tot;
        $o .= '<circle cx="80" cy="80" r="' . $r . '" fill="none" stroke="' . $col . '" stroke-width="22" stroke-dasharray="' . round($len, 2) . ' ' . round($c - $len, 2) . '" stroke-dashoffset="' . round(-$off, 2) . '"><title>' . e($l . ': ' . $v) . '</title></circle>'; $off += $len; }
    $o .= '</g><text x="80" y="80" text-anchor="middle" class="dn">' . $tot . '</text><text x="80" y="98" text-anchor="middle" class="ax">total</text></svg><ul class="legend">';
    foreach ($items as $l => [$v, $col]) $o .= '<li><i style="background:' . $col . '"></i>' . e($l) . '<b>' . $v . '</b></li>';
    return $o . '</ul></div>';
}
function chart_hbars(array $data, string $color = '#0f766e', string $suffix = ''): string { // [label => value]
    if (!$data) return '<p class="muted pad">Belum ada data.</p>';
    $max = max(1, max($data)); $o = '<div class="hbars">';
    foreach ($data as $l => $v) $o .= '<div class="hb"><span>' . e($l) . '</span><div><u style="width:' . round(100 * $v / $max) . '%;background:' . $color . '"></u></div><b>' . e($v . $suffix) . '</b></div>';
    return $o . '</div>';
}
function risk_matrix(array $cells): string { // [likelihood][severity] => count
    $o = '<div class="matrix"><div class="mx-lab">Kemungkinan</div><table>';
    for ($l = 5; $l >= 1; $l--) { $o .= '<tr><th>' . $l . '</th>';
        for ($s = 1; $s <= 5; $s++) { $sc = $l * $s; $cl = $sc <= 4 ? 'g' : ($sc <= 9 ? 'y' : ($sc <= 16 ? 'o' : 'r')); $n = $cells[$l][$s] ?? 0;
            $o .= '<td class="mx-' . $cl . '" title="Skor ' . $sc . '">' . ($n ? '<b>' . $n . '</b>' : '') . '</td>'; }
        $o .= '</tr>'; }
    $o .= '<tr><th></th>'; for ($s = 1; $s <= 5; $s++) $o .= '<th>' . $s . '</th>';
    return $o . '</tr></table><div class="mx-x">Keparahan</div></div>';
}
