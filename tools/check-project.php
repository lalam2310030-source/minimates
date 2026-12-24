<?php

/*
 * Feature: Project quality checks.
 * How it works: Checks PHP syntax, feature asset paths and configured images before tests and compilation.
 */
// Project quality gate: Step 1 checks PHP syntax; Step 2 checks feature assets and configured images.
$root = dirname(__DIR__);
$failures = [];
$count = 0;
foreach (['app', 'bootstrap', 'config', 'database', 'routes', 'tests', 'tools'] as $directory) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), 'bootstrap'.DIRECTORY_SEPARATOR.'cache')) {
            continue;
        }
        exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($file->getPathname()).' 2>&1', $output, $status);
        if ($status !== 0) {
            $failures[] = implode("\n", $output);
        }
        $output = [];
        $count++;
    }
}

$frontend = require $root.'/config/frontend.php';
foreach ($frontend['features'] as $feature => $options) {
    $assets = ['css/features/'.$feature.'/'.($options['style_file'] ?? $feature).'.css'];
    if ($options['script']) {
        $assets[] = 'js/features/'.$feature.'/'.($options['script_file'] ?? $feature).'.js';
    }
    foreach ($assets as $asset) {
        if (! is_file($root.'/public/assets/'.$asset)) {
            $failures[] = 'Missing feature asset: '.$asset;
        }
    }
}

$checkImages = function (array $data) use (&$checkImages, &$failures, $root): void {
    foreach ($data as $key => $value) {
        if (is_array($value)) {
            $checkImages($value);
        } elseif ($key === 'image' && ! is_file($root.'/public/assets/images/'.$value)) {
            $failures[] = 'Missing configured image: '.$value;
        }
    }
};
foreach (['catalog', 'home'] as $configuration) {
    $checkImages(require $root.'/config/'.$configuration.'.php');
}

if ($failures) {
    fwrite(STDERR, implode("\n", $failures)."\n");
    exit(1);
}
echo "Project checks passed: {$count} PHP files, feature assets, and configured images.\n";
