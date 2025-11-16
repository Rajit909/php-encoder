<?php
// app-src/encoder.php
// Usage:
// php encoder.php encode <src_dir> <dest_dir> [--key=LICENSEKEY] [--host=host1,host2]

if ($argc < 4) {
    echo "Usage: php encoder.php encode <src_dir> <dest_dir> [--key=KEY] [--host=hosts]\n";
    exit(1);
}

$cmd = $argv[1];
$src = rtrim($argv[2], DIRECTORY_SEPARATOR);
$dest = rtrim($argv[3], DIRECTORY_SEPARATOR);
$key = '';
$hosts = [];

for ($i = 4; $i < $argc; $i++) {
    if (strpos($argv[$i], '--key=') === 0) $key = substr($argv[$i], 6);
    if (strpos($argv[$i], '--host=') === 0) $hosts = explode(',', substr($argv[$i], 7));
}

function makeRandomName($prefix = 'x') {
    static $n = 0;
    return $prefix . dechex(time()) . '_' . (++$n);
}

function obfuscate_code($code) {
    $tokens = token_get_all($code);
    $varMap = [];
    $nameMap = [];
    $out = '';
    foreach ($tokens as $t) {
        if (is_string($t)) {
            $out .= $t;
            continue;
        }
        list($id, $text) = $t;
        // remove comments/docblocks
        if ($id === T_COMMENT || $id === T_DOC_COMMENT) continue;
        if ($id === T_WHITESPACE) {
            $out .= ' ';
            continue;
        }
        if ($id === T_VARIABLE) {
            if (!isset($varMap[$text])) $varMap[$text] = '$' . makeRandomName('v');
            $out .= $varMap[$text];
            continue;
        }
        if ($id === T_STRING) {
            $kw = strtolower($text);
            $skip = in_array($kw, [
                'function','class','echo','print','if','else','elseif','while','for','foreach','switch','case','break','continue','return','new','use','namespace','extends','implements','public','protected','private','static','global','isset','empty','array'
            ]);
            if (!$skip) {
                if (!isset($nameMap[$text])) $nameMap[$text] = makeRandomName('f');
                $out .= $nameMap[$text];
            } else {
                $out .= $text;
            }
            continue;
        }
        $out .= $text;
    }
    return $out;
}

function encode_payload($payload) {
    return base64_encode(gzdeflate($payload, 9));
}

function wrap_loader($b64, $key, $hosts) {
    $hostCheck = '';
    if (!empty($hosts)) {
        $list = var_export($hosts, true);
        $hostCheck = <<<PHP
// Host lock check
\$__allowed_hosts = {$list};
\$__host = \$_SERVER['SERVER_NAME'] ?? \$_SERVER['HTTP_HOST'] ?? '';
if (\$__host && !in_array(\$__host, \$__allowed_hosts, true)) {
    http_response_code(403);
    die('Forbidden: host not allowed.');
}
PHP;
    }
    $keyCheck = '';
    if (!empty($key)) {
        $hash = hash_hmac('sha256', $b64, $key);
        $keyCheck = <<<PHP
// License key check (hash)
if (!isset(\$GLOBALS['APP_LICENSE_HASH']) || \$GLOBALS['APP_LICENSE_HASH'] !== '{$hash}') {
    http_response_code(403);
    die('Forbidden: invalid license.');
}
PHP;
    }
    $loader = <<<PHP
<?php
// AUTO-GENERATED encoded file
{$hostCheck}
{$keyCheck}
\$__p = base64_decode('{$b64}');
if (!\$__p) die('payload decode error');
\$__src = gzinflate(\$__p);
if (!\$__src) die('inflate error');
(function() use (\$__src) {
    eval('?>' . \$__src);
})();
PHP;
    return $loader;
}

function ensure_dir($p) {
    if (!is_dir($p)) mkdir($p, 0755, true);
}

function process_file($inPath, $outPath, $key, $hosts) {
    $code = file_get_contents($inPath);
    $code = preg_replace('#^\s*<\?(php)?#i', '', $code, 1);
    $obf = obfuscate_code($code);
    $b64 = encode_payload($obf);
    $loader = wrap_loader($b64, $key, $hosts);
    file_put_contents($outPath, $loader);
    @chmod($outPath, 0640);
}

function recurse_encode($src, $dest, $key, $hosts) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src));
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $path = $f->getPathname();
        $rel = substr($path, strlen($src));
        $destPath = rtrim($dest, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . ltrim($rel, DIRECTORY_SEPARATOR);
        ensure_dir(dirname($destPath));
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'php') {
            process_file($path, $destPath, $key, $hosts);
            echo "Encoded: {$rel}\n";
        } else {
            copy($path, $destPath);
            echo "Copied: {$rel}\n";
        }
    }
}

ensure_dir($dest);
recurse_encode($src, $dest, $key, $hosts);

echo "Encoding completed.\n";

// create zip of encoded files
$zipPath = rtrim($dest, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'encoded_project.zip';
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dest));
    foreach ($files as $file) {
        if (!$file->isFile()) continue;
        $p = $file->getPathname();
        if (basename($p) === basename($zipPath)) continue;
        $local = substr($p, strlen($dest) + 1);
        $zip->addFile($p, $local);
    }
    $zip->close();
    echo "ZIP created: $zipPath\n";
} else {
    echo "Could not create ZIP at $zipPath\n";
}
