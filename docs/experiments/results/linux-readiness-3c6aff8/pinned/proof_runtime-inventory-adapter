<?php

$extensions = get_loaded_extensions();
sort($extensions);
$files = array_merge([PHP_BINARY], glob(ini_get('extension_dir').'/*.so'));
if ($loaded = php_ini_loaded_file()) {
    $files[] = $loaded;
}
if ($scanned = php_ini_scanned_files()) {
    foreach (explode(',', $scanned) as $file) {
        if (trim($file) !== '') {
            $files[] = trim($file);
        }
    }
}
$inventory = [];
foreach (array_unique($files) as $file) {
    $path = realpath($file);
    if ($path === false || ! is_file($path)) {
        throw new RuntimeException('Runtime input missing');
    }
    $inventory[$path] = hash_file('sha256', $path);
}
ksort($inventory);
echo json_encode(['extensions' => $extensions, 'runtime_files' => $inventory, 'php_uname' => php_uname(), 'php_version' => PHP_VERSION], JSON_THROW_ON_ERROR);
