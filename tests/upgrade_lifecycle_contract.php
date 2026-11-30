<?php

/**
 * Upgrade lifecycle contract: compatibility checks are read-only and
 * migrations happen only inside the active site's explicit upgrade.
 */
$root = dirname(__DIR__);
$compat = file_get_contents($root . '/autoinstall.php');
$functions = file_get_contents($root . '/functions.inc');

if ($compat === false || $functions === false) {
    fwrite(STDERR, "Unable to read upgrade source files\n");
    exit(1);
}

$checkStart = strpos($compat, 'function plugin_compatible_with_this_version_menu(');
$checkEnd = strpos($compat, 'function plugin_postinstall_menu(', $checkStart);
$upgradeStart = strpos($functions, 'function plugin_upgrade_menu(');
$upgradeEnd = strpos($functions, 'function plugin_autouninstall_menu(', $upgradeStart);

if ($checkStart === false || $checkEnd === false
    || $upgradeStart === false || $upgradeEnd === false) {
    fwrite(STDERR, "Upgrade or compatibility callbacks missing\n");
    exit(1);
}

$check = substr($compat, $checkStart, $checkEnd - $checkStart);
$upgrade = substr($functions, $upgradeStart, $upgradeEnd - $upgradeStart);

foreach (array('DB_query(', 'DB_getItem(', 'menu_update_', 'MENU_migrateLegacyData(') as $mutation) {
    if (strpos($check, $mutation) !== false) {
        fwrite(STDERR, "Compatibility callback must not touch persistent data: {$mutation}\n");
        exit(1);
    }
}

$required = array(
    "version_compare(\$installed_version, '1.3.0', '<')",
    "version_compare(\$installed_version, '1.4.0', '<')",
    'menu_update_ConfValues_1_3_0()',
    'menu_update_ConfValues_1_4_0()',
    'MENU_migrateLegacyData()',
    'DB_query($sql, 1) === false',
    "DB_escapeString(\$code_version)",
    "DB_escapeString(\$pi_gl_version)",
);
foreach ($required as $snippet) {
    if (strpos($upgrade, $snippet) === false) {
        fwrite(STDERR, "Upgrade safety check missing: {$snippet}\n");
        exit(1);
    }
}

$versionWrite = strpos($upgrade, 'DB_query($sql, 1) === false');
$cacheCleanup = strpos($upgrade, "MENU_CACHE_cleanup_plugin('')");
if ($versionWrite === false || $cacheCleanup === false || $cacheCleanup < $versionWrite) {
    fwrite(STDERR, "Cache must be cleaned only after successful version write\n");
    exit(1);
}

echo "Menu upgrade lifecycle safety contract passed\n";
