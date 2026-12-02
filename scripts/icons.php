<?php
// Builds public/assets/icons.css: only the icons LaunchX uses, from Font Awesome Free (CC BY 4.0),
// each drawn as a CSS mask in the text's colour. Pages keep writing <i class="fas fa-rocket"></i>;
// nothing is loaded from another server and no icon font is downloaded.
//
// After using an icon that isn't there yet, run:  php scripts/icons.php
// It looks through the code for fa-* names, fetches Font Awesome's icon list once (about 5 MB, kept
// in tmp/), and writes the file again. Names Font Awesome doesn't have are listed so you can fix them.

const FA_VERSION = '6.4.0';
$root = dirname(__DIR__);
$cache = $root . '/tmp/fa-icon-families-' . FA_VERSION . '.json';

if (!is_file($cache)) {
    $src = 'https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@' . FA_VERSION . '/metadata/icon-families.json';
    fwrite(STDOUT, "Fetching Font Awesome's icon list from $src\n");
    $json = @file_get_contents($src);
    if ($json === false || json_decode($json) === null) {
        fwrite(STDERR, "Couldn't fetch it. Download it by hand to $cache and run this again.\n");
        exit(1);
    }
    @mkdir(dirname($cache), 0775, true);
    file_put_contents($cache, $json);
}
$families = json_decode(file_get_contents($cache), true);

// Every name, aliases included, to its icon
$byName = [];
foreach ($families as $name => $icon) {
    $byName[$name] = $name;
    foreach ($icon['aliases']['names'] ?? [] as $alias) {
        $byName[$alias] = $name;
    }
}

// The names the code uses
$skip = ['fw', 'spin', 'pulse', 'lg', 'xs', 'sm', 'xl', 'li', 'ul', 'border', 'inverse', 'beat', 'fade', 'bounce', 'shake',
    'solid', 'regular', 'brands', 'light', 'thin', 'duotone', 'flip', 'stack', 'pull-left', 'pull-right'];
$used = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));
    if (!preg_match('#\.(php|html|js)$#', $path) || preg_match('#^/(tmp|backups|vendor|node_modules|\.git|scripts/icons\.php)#', $path)) {
        continue;
    }
    preg_match_all('/(?<![\w-])fa-([a-z0-9]+(?:-[a-z0-9]+)*)/', file_get_contents($file->getPathname()), $m);
    foreach ($m[1] as $n) {
        if (!in_array($n, $skip, true) && !preg_match('/^(\d+x|rotate-\d+|flip-\w+|stack-\w+)$/', $n)) {
            $used[$n] = true;
        }
    }
}
ksort($used);

$svgUrl = function (array $svg): string {
    // The SVG as a data: address, with the few characters that must be escaped
    $raw = preg_replace('/<!--.*?-->/s', '', $svg['raw']);
    $raw = str_replace(['"', '%', '#', '<', '>'], ["'", '%25', '%23', '%3C', '%3E'], $raw);
    return 'url("data:image/svg+xml,' . $raw . '")';
};
$width = fn(array $svg): string => rtrim(rtrim(number_format($svg['width'] / $svg['height'], 4, '.', ''), '0'), '.');

$rules = [];   // css body => selectors
$unknown = [];
foreach (array_keys($used) as $n) {
    if (!isset($byName[$n])) {
        $unknown[] = $n;
        continue;
    }
    $svgs = $families[$byName[$n]]['svgs']['classic'] ?? [];
    $main = $svgs['solid'] ?? $svgs['brands'] ?? $svgs['regular'] ?? null;
    if (!$main) {
        $unknown[] = $n;
        continue;
    }
    $rules['--fa:' . $svgUrl($main) . ';--w:' . $width($main)][] = ".fa-$n";
    if (isset($svgs['regular'], $svgs['solid'])) {
        $rules['--fa:' . $svgUrl($svgs['regular']) . ';--w:' . $width($svgs['regular'])][] = ".far.fa-$n,.fa-regular.fa-$n";
    }
}

$css = "/* LaunchX icons: Font Awesome Free " . FA_VERSION . " by Fonticons, Inc., CC BY 4.0 (https://fontawesome.com/license/free).\n"
    . "   Only the icons LaunchX uses, made by scripts/icons.php: run it again after using a new one. */\n"
    . ".fa,.fas,.far,.fab,.fa-solid,.fa-regular,.fa-brands{display:inline-block;flex:none;width:calc(var(--w,1)*1em);height:1em;"
    . "vertical-align:-.125em;font-style:normal;background-color:currentColor;-webkit-mask:var(--fa) center/contain no-repeat;mask:var(--fa) center/contain no-repeat}\n"
    . ".fa-fw{width:1.25em}.fa-lg{font-size:1.25em;vertical-align:-.2em}.fa-2x{font-size:2em}.fa-3x{font-size:3em}\n"
    . ".fa-spin{animation:fa-spin 2s linear infinite}@keyframes fa-spin{to{transform:rotate(360deg)}}\n"
    . "@media (prefers-reduced-motion:reduce){.fa-spin{animation-duration:6s}}\n"
    . "@media (forced-colors:active){.fa,.fas,.far,.fab,.fa-solid,.fa-regular,.fa-brands{forced-color-adjust:none;background-color:CanvasText}}\n";
foreach ($rules as $body => $selectors) {
    $css .= implode(',', $selectors) . '{' . $body . "}\n";
}
file_put_contents($root . '/public/assets/icons.css', $css);

printf("public/assets/icons.css: %d icons, %.1f KB\n", count($used) - count($unknown), strlen($css) / 1024);
if ($unknown) {
    echo "Not in Font Awesome Free " . FA_VERSION . ": " . implode(', ', $unknown) . "\n";
}
