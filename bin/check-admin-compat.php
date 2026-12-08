<?php declare(strict_types=1);

/*
 * Static compatibility check for the plugin's Administration code.
 *
 * Verifies that the core admin blocks, components, mixins and services the
 * plugin relies on (declared in tests/admin-compat.json) still exist in the
 * installed Shopware administration sources.
 *
 * Usage (inside the Shopware container, from the plugin directory):
 *   php bin/check-admin-compat.php [--admin-src=<path>] [--config=<path>]
 *
 * Exit code: 0 = all checks passed (warnings allowed), 1 = at least one check failed.
 */

const DEPRECATION_LOOKAHEAD = 6;

$pluginDir = dirname(__DIR__);
$options = getopt('', ['admin-src:', 'config:']);

$adminSrc = $options['admin-src']
    ?? $pluginDir . '/../../../vendor/shopware/administration/Resources/app/administration/src';
$configFile = $options['config'] ?? $pluginDir . '/tests/admin-compat.json';

if (!is_dir($adminSrc)) {
    fwrite(STDERR, "Administration sources not found: {$adminSrc}\n");
    exit(1);
}
$adminSrc = (string) realpath($adminSrc);

$config = json_decode((string) file_get_contents($configFile), true, 512, JSON_THROW_ON_ERROR);

$failures = 0;
$warnings = 0;

foreach ($config['checks'] as $check) {
    $errors = [];
    $notes = [];

    $files = glob($adminSrc . '/' . $check['path']) ?: [];
    $files = array_values(array_filter($files, 'is_file'));

    if ($files === []) {
        $errors[] = sprintf('file not found: %s', $check['path']);
    } else {
        $content = implode("\n", array_map('file_get_contents', $files));

        foreach ($check['contains'] ?? [] as $needle) {
            if (!str_contains($content, $needle)) {
                $errors[] = sprintf('missing "%s" in %s', $needle, $check['path']);
            }
        }

        foreach ($check['regex'] ?? [] as $pattern) {
            if (preg_match($pattern, $content) !== 1) {
                $errors[] = sprintf('no match for %s in %s', $pattern, $check['path']);
            }
        }

        // warnOnDeprecated: symbols the plugin uses. A deprecation is reported only when
        // one of them appears within the lines following an "@deprecated" annotation.
        $symbols = $check['warnOnDeprecated'] ?? [];
        if ($symbols !== []) {
            foreach ($files as $file) {
                $lines = file($file) ?: [];
                foreach ($lines as $no => $line) {
                    if (!str_contains($line, '@deprecated')) {
                        continue;
                    }

                    $following = implode('', array_slice($lines, $no + 1, DEPRECATION_LOOKAHEAD));
                    foreach ($symbols as $symbol) {
                        if (str_contains($following, $symbol)) {
                            $notes[] = sprintf('%s:%d %s', substr($file, strlen($adminSrc) + 1), $no + 1, trim($line));
                            break;
                        }
                    }
                }
            }
        }
    }

    if ($errors !== []) {
        ++$failures;
        echo "[FAIL] {$check['name']}\n";
        foreach ($errors as $error) {
            echo "       - {$error}\n";
        }
        echo "       used by: {$check['usedBy']}\n";
        continue;
    }

    if ($notes !== []) {
        ++$warnings;
        echo "[WARN] {$check['name']} (deprecated)\n";
        foreach ($notes as $note) {
            echo "       - {$note}\n";
        }
        echo "       used by: {$check['usedBy']}\n";
        continue;
    }

    echo "[ OK ] {$check['name']}\n";
}

printf("\n%d checks, %d failed, %d with deprecation warnings\n", count($config['checks']), $failures, $warnings);

exit($failures > 0 ? 1 : 0);
