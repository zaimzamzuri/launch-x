<?php
// Checks the language files in lang/ against the text the code asks to translate: every literal
// string passed to t(), te(), th() or tn() in the app (views, controllers, services, payments,
// helpers).
//
//   php scripts/lang.php            how complete each language is
//   php scripts/lang.php ms         the lines lang/ms.php is missing (ready to paste into its
//                                   'strings'), and the lines no page uses any more
//   php scripts/lang.php --check    exits with 1 when any language is missing a line
//
// To add a language: copy lang/ms.php to lang/<code>.php (fr, de, pt-BR...), change its name and
// month names, translate each line, then tick it in Admin > Settings.

$root = dirname(__DIR__);
$args = array_slice($argv, 1);
$check = in_array('--check', $args, true);
$only = array_values(array_filter($args, fn($a) => $a[0] !== '-'))[0] ?? null;

// ---- The text the code uses ----
$used = [];   // English text => first place it's used
$dynamic = 0; // t($variable): can't be listed
$files = [];
foreach (['views', 'controllers', 'services', 'payments', 'models'] as $dir) {
    if (!is_dir("$root/$dir")) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() === 'php') {
            $files[] = $f->getPathname();
        }
    }
}
foreach (['helpers.php', 'middleware.php', 'core.php'] as $f) {
    if (is_file("$root/$f")) {
        $files[] = "$root/$f";
    }
}
sort($files);

function lang_literal(array $tok): ?string
{
    if ($tok[0] !== T_CONSTANT_ENCAPSED_STRING) {
        return null;
    }
    $s = $tok[1];
    $body = substr($s, 1, -1);
    return $s[0] === "'" ? strtr($body, ["\\'" => "'", '\\\\' => '\\']) : stripcslashes($body);
}

foreach ($files as $file) {
    $tokens = array_values(array_filter(token_get_all(file_get_contents($file)), fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    $rel = str_replace('\\', '/', substr($file, strlen($root) + 1));
    foreach ($tokens as $i => $tok) {
        if (!is_array($tok) || $tok[0] !== T_STRING || !in_array($tok[1], ['t', 'te', 'th', 'tn'], true)) {
            continue;
        }
        $prev = $tokens[$i - 1] ?? null;
        if (is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NULLSAFE_OBJECT_OPERATOR], true)) {
            continue;
        }
        if (($tokens[$i + 1] ?? null) !== '(') {
            continue;
        }
        $first = is_array($tokens[$i + 2] ?? null) ? lang_literal($tokens[$i + 2]) : null;
        $nextIsEnd = in_array($tokens[$i + 3] ?? null, [',', ')'], true);
        if ($first === null || !$nextIsEnd) {
            $dynamic++;
            continue;
        }
        $used[$first] ??= $rel . ':' . $tok[2];
        if ($tok[1] === 'tn' && ($tokens[$i + 3] ?? null) === ',' && is_array($tokens[$i + 4] ?? null)) {
            $second = lang_literal($tokens[$i + 4]);
            if ($second !== null) {
                $used[$second] ??= $rel . ':' . $tok[2];
            }
        }
    }
}

// ---- Each language ----
$langs = [];
foreach (glob("$root/lang/*.php") as $f) {
    $code = basename($f, '.php');
    if ($code === 'en' || ($only !== null && $code !== $only)) {
        continue;
    }
    $data = include $f;
    $langs[$code] = is_array($data) ? $data : [];
}
if ($only !== null && !isset($langs[$only])) {
    fwrite(STDERR, "There's no lang/$only.php.\n");
    exit(1);
}

$out = count($used) . " lines of text in the code" . ($dynamic ? " (and $dynamic calls with text made at run time, not counted)" : '') . ".\n";
$anyMissing = false;
foreach ($langs as $code => $data) {
    $strings = (array) ($data['strings'] ?? []);
    $missing = array_diff_key($used, array_filter($strings, fn($v) => (string) $v !== ''));
    $unused = array_diff_key($strings, $used);
    $anyMissing = $anyMissing || $missing;
    $done = count($used) ? floor(100 * (count($used) - count($missing)) / count($used)) : 100;
    $out .= sprintf("%-6s %-22s %3d%%  %d missing, %d not used\n", $code, (string) ($data['name'] ?? $code), $done, count($missing), count($unused));
    if ($only !== null) {
        if ($missing) {
            $out .= "\nMissing (add to 'strings' in lang/$code.php):\n";
            foreach ($missing as $text => $where) {
                $out .= '        ' . var_export($text, true) . " => '', // $where\n";
            }
        }
        if ($unused) {
            $out .= "\nNot used by any page now (safe to delete):\n";
            foreach ($unused as $text => $tr) {
                $out .= '        ' . var_export($text, true) . "\n";
            }
        }
    }
}
fwrite(STDOUT, $out);
exit($check && $anyMissing ? 1 : 0);
