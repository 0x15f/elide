<?php

declare(strict_types=1);

$upstream = getenv('ELIDE_UPSTREAM_ROOT');
$artifact = getenv('ELIDE_UPSTREAM_ARTIFACT');
$mode = getenv('ELIDE_UPSTREAM_MODE');
$evidence = getenv('ELIDE_UPSTREAM_EVIDENCE');
if (! $upstream || ! $artifact || ! $evidence || ! in_array($mode, ['native', 'elide'], true)) {
    throw new RuntimeException('Missing upstream runner environment.');
}
$upstream = realpath($upstream);
$artifact = realpath($artifact);
if ($upstream === false || $artifact === false) {
    throw new RuntimeException('Upstream and artifact directories must exist.');
}
require_once $upstream.'/vendor/autoload.php';
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Elide\\')) {
        require dirname(__DIR__, 2).'/src/'.str_replace('\\', '/', substr($class, 6)).'.php';
    }
}, true, true);
$manifest = json_decode(file_get_contents($artifact.'/.elide/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
$compileEvidence = json_decode(file_get_contents($artifact.'/compile-evidence.json'), true, flags: JSON_THROW_ON_ERROR);
$instrumentationMode = $compileEvidence['instrumentation_mode'] ?? 'test-only-generated-method-counters';
$activated = false;
$GLOBALS['__elide_upstream_hits'] = [];
register_shutdown_function(static function () use ($manifest, $upstream, $artifact, $mode, $evidence, $instrumentationMode, &$activated): void {
    $classes = [];
    foreach ($manifest['framework_overlays'] as $class => $entry) {
        $loaded = class_exists($class, false) || interface_exists($class, false) || trait_exists($class, false);
        $file = $loaded ? (new ReflectionClass($class))->getFileName() : null;
        $generated = $loaded && $file === $artifact.'/.elide/'.$entry['file'];
        $classes[$class] = ['loaded' => $loaded, 'file' => $file, 'generated_definition_loaded' => $generated,
            'native_fallback_loaded' => $loaded && ! $generated];
    }
    $generated = count(array_filter($classes, static fn (array $row): bool => $row['generated_definition_loaded']));
    $fallback = count(array_filter($classes, static fn (array $row): bool => $row['native_fallback_loaded']));
    $report = json_encode([
        'pid' => getmypid(),
        'mode' => $mode, 'php' => PHP_VERSION, 'upstream_root' => $upstream,
        'artifact_manifest_sha256' => hash_file('sha256', $artifact.'/.elide/manifest.json'),
        'artifact_activated' => $activated, 'generated_definition_count' => $generated,
        'native_definition_count' => $fallback, 'classes' => $classes,
        'instrumentation_mode' => $instrumentationMode,
        'method_invocations' => $GLOBALS['__elide_upstream_hits'],
        'validation_builtin_success_path_count' => $GLOBALS['__elide_upstream_hits']['Illuminate\\Validation\\Validator::__elide_builtinSuccess#return_true'] ?? 0,
        'validation_builtin_fallback_count' => $GLOBALS['__elide_upstream_hits']['Illuminate\\Validation\\Validator::__elide_builtinSuccess#return_false'] ?? 0,
        'instrumentation' => $instrumentationMode === 'none-production-overlay' ? 'Unmodified production overlays; method counters unavailable.' : 'Isolated generated overlays only: method entries and generated helper return sites; return_null is a potential fallback signal, not a universal fallback classification.',
        'last_error' => error_get_last(),
        'coverage_limit' => ($instrumentationMode === 'none-production-overlay' ? 'No method counters are installed in this production-overlay run. ' : '').'Reflection proves generated class declaration; method counters prove generated method execution. Helper return-site counters retain literal/null/dynamic distinctions but do not universally prove fast-path selection. Upstream tests do not substitute Elide Generated Container/Application subclasses; Illuminate Container callback overlays may execute; unsupported paths may fall back inside generated classes.',
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n";
    file_put_contents($evidence, $report);
    file_put_contents($evidence.'.pid-'.getmypid().'.json', $report);
});
if ($mode === 'elide') {
    require $artifact.'/.elide/autoload.php';
    $activated = true;
}
