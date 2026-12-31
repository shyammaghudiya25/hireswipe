<?php
// Small building blocks shared by every page. No database or session needed here.

/** True only when the site is opened on the same computer it runs on (never through a proxy). */
function is_this_computer(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && !isset($_SERVER['HTTP_X_FORWARDED_FOR'])
        && !isset($_SERVER['HTTP_FORWARDED'])
        && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '') === 1;
}

/** Opens the document. $body is an optional class for <body>. */
function ui_head(string $title, string $body = ''): void
{
    $v = (string) @filemtime(__DIR__ . '/assets/app.css');
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#eaf0ff">
<title><?= htmlspecialchars($title) ?> | Hireswipe</title>
<link rel="stylesheet" href="assets/app.css?v=<?= $v ?>">
</head>
<body<?= $body !== '' ? ' class="' . htmlspecialchars($body) . '"' : '' ?>>
<?php
}

/** Closes the document. Pass extra script file names from /assets. */
function ui_foot(array $scripts = []): void
{
    echo '<div class="toasts" id="toasts" role="status" aria-live="polite"></div>' . "\n";
    foreach (array_merge(['art.js', 'app.js'], $scripts) as $file) {
        $v = (string) @filemtime(__DIR__ . '/assets/' . $file);
        echo '<script src="assets/' . htmlspecialchars($file) . '?v=' . $v . '"></script>' . "\n";
    }
    echo "</body>\n</html>\n";
}

function ui_brand(string $href): void
{
    echo '<a class="brand" href="' . htmlspecialchars($href) . '"><svg viewBox="0 0 200 200" aria-hidden="true"><path fill="#2b44f0" d="M0 0h100v100H0z"/><path fill="#ffb5dc" d="M100 0h100v100H100z"/><path fill="#ffc93c" d="M0 100h100v100H0z"/><path fill="#121a4b" d="M100 100h100v100H100z"/><path fill="#ffc93c" d="M0 0h100A100 100 0 0 1 0 100z"/><path fill="#ff5f3d" d="M200 0v100H100A100 100 0 0 1 200 0z"/><path fill="#2b44f0" d="M0 200V100a100 100 0 0 1 100 100z"/><path fill="#2fc99a" d="M100 100a100 100 0 0 1 100 100A100 100 0 0 1 100 100z"/></svg>Hireswipe</a>';
}

function ui_icon(string $name, int $size = 22): string
{
    $paths = [
        'cards'    => '<rect x="8" y="3" width="13" height="16" rx="2.5"/><path d="M4.5 6.5 3 18.6a2 2 0 0 0 1.8 2.2l7.7.7"/>',
        'jobs'     => '<rect x="3" y="7" width="18" height="13" rx="2.5"/><path d="M16 7V5.5A2.5 2.5 0 0 0 13.500 3h-3A2.500 2.500 0 0 0 8 5.500V7M3 12.500h18"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2.500"/><path d="M3 10h18M8 2.500V6M16 2.500V6"/>',
        'building' => '<path d="M5 21V5a2 2 0 0 1 2-2h7a2 2 0 0 1 2 2v16M16 10h2a2 2 0 0 1 2 2v9M3 21h18M9 7.500h3M9 11.500h3M9 15.500h3"/>',
        'bell'     => '<path d="M6 8.500a6 6 0 0 1 12 0c0 6 2.500 8 2.500 8h-17s2.500-2 2.500-8M10 20.500a2.200 2.200 0 0 0 4 0"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20.500 20.500-4.500-4.500"/>',
        'more'     => '<path d="m7 15 5 5 5-5M7 9l5-5 5 5"/>',
        'yes'      => '<path d="m5 12.500 4.800 4.800L19.500 7.500"/>',
        'no'       => '<path d="M6.500 6.500l11 11M17.500 6.500l-11 11"/>',
        'filter'   => '<path d="M4 7h16M7 12h10M10 17h4"/>',
    ];
    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

/**
 * Geometric artwork made from a name: the same name always gives the same picture.
 * assets/art.js draws the identical picture in the browser. Change both together.
 */
function ui_art(string $seed, int $cols = 4, int $rows = 4): string
{
    $colors   = ['b' => '#2b44f0', 'c' => '#ff5f3d', 's' => '#ffc93c', 'm' => '#2fc99a', 'p' => '#ffb5dc', 'y' => '#c9dbff', 'i' => '#121a4b'];
    $palettes = ['bp pc sb cs', 'mi sm is ym', 'cp ic pi sc', 'yb bm mb iy', 'si bs cb yc', 'pb mp bs im'];
    $shapes   = [
        'M0 0H100A100 100 0 0 1 0 100Z', 'M0 0A100 100 0 0 1 100 100A100 100 0 0 1 0 0Z', 'M0 0H100A100 100 0 0 1 0 100Z',
        'M0 0H100A50 50 0 0 1 0 0ZM0 50H100A50 50 0 0 1 0 50Z', 'M50 0A50 50 0 0 1 50 100A50 50 0 0 1 50 0Z', 'M0 0H100L0 100Z',
        'M0 0A100 100 0 0 1 100 100A100 100 0 0 1 0 0Z', 'M50 24A26 26 0 0 1 50 76A26 26 0 0 1 50 24Z',
    ];
    $h = 7;
    foreach (unpack('C*', trim($seed)) ?: [] as $byte) {
        $h = ($h * 31 + $byte) & 0x7fffffff;
    }
    $next = function (int $n) use (&$h): int {
        $h = ($h * 1103515245 + 12345) & 0x7fffffff;
        return ($h >> 16) % $n;
    };
    $next(2);
    $pairs = explode(' ', $palettes[$next(6)]);
    $out   = '';
    $prev  = -1;
    for ($y = 0; $y < $rows; $y++) {
        for ($x = 0; $x < $cols; $x++) {
            $p = $next(4);
            if ($p === $prev) {
                $p = ($p + 1) % 4;
            }
            $prev  = $p;
            $shape = $shapes[$next(8)];
            $turn  = $next(4) * 90;
            $out  .= '<svg x="' . $x * 100 . '" y="' . $y * 100 . '" width="100.5" height="100.5"><rect width="101" height="101" fill="' . $colors[$pairs[$p][0]]
                   . '"/><path class="t" style="--r:' . $turn . 'deg;--d:' . (($x + $y) % 2 ? -1 : 1) . '" fill="' . $colors[$pairs[$p][1]] . '" d="' . $shape . '"/></svg>';
        }
    }
    return '<svg class="art" viewBox="0 0 ' . $cols * 100 . ' ' . $rows * 100 . '" preserveAspectRatio="xMidYMid slice" aria-hidden="true">' . $out . '</svg>';
}

/**
 * The candidate card. Used on the deck, the job seeker's page and the sign-up page.
 * $c: name, qual, exp, pay, location, industry, skills[], photo (already checked)
 */
function ui_card(array $c, string $class = '', string $attrs = '', bool $deck = false): void
{
    $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    ?>
<article class="card <?= $h($class) ?>" <?= $attrs ?>>
  <div class="card-art">
    <?= ui_art($c['name']) ?>
    <?php if (!empty($c['photo'])): ?><img class="face" src="<?= $h($c['photo']) ?>" alt="" draggable="false" onerror="this.remove()"><?php endif; ?>
    <?php if ($deck): ?>
      <span class="verdict yes" aria-hidden="true">Accept</span>
      <span class="verdict no" aria-hidden="true">Reject</span>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <h2 data-b="name"><?= $h($c['name']) ?></h2>
    <p class="qual" data-b="qual"><?= $h($c['qual']) ?></p>
    <dl class="facts">
      <div><dt>Experience</dt><dd data-b="exp"><?= $h($c['exp']) ?></dd></div>
      <div><dt>Expects</dt><dd data-b="pay"><?= $h($c['pay']) ?></dd></div>
      <div><dt>Location</dt><dd data-b="location" title="<?= $h($c['location']) ?>"><?= $h($c['location']) ?></dd></div>
      <div><dt>Industry</dt><dd data-b="industry" title="<?= $h($c['industry']) ?>"><?= $h($c['industry']) ?></dd></div>
    </dl>
    <ul class="chips"><?php foreach (array_slice($c['skills'], 0, 7) as $skill): ?><li><?= $h($skill) ?></li><?php endforeach; ?></ul>
  </div>
</article>
<?php
}

/** Example shown to employers on the sign-up page. */
function ui_sample_card(): array
{
    return [
        'name' => 'Sample candidate', 'qual' => 'B.Des Interaction Design', 'exp' => '4 years', 'pay' => '₹9,00,000',
        'location' => 'Ahmedabad', 'industry' => 'Design', 'skills' => ['Figma', 'User research', 'Prototyping'],
    ];
}
