<?php
/**
 * SIS delegated authentication configuration.
 * Public defaults can live here, but the shared client secret must come from
 * the server environment or a private include stored outside the web root.
 */

$configuredPrivateSisConfigPath = getenv('RMS_SIS_PRIVATE_CONFIG');
// Fixed location first: with versioned release folders
// (/var/www/rms/releases/<id>/, /var/www/html -> current release),
// dirname(__DIR__) no longer resolves to /var/www.
$fixedPrivateSisConfigPath = '/var/www/rms-private/sis_auth_secret.php';
$defaultPrivateSisConfigPath = dirname(__DIR__) . '/rms-private/sis_auth_secret.php';
$ownerHomePrivateSisConfigPath = '';

if (function_exists('posix_getpwuid')) {
    $ownerInfo = posix_getpwuid(fileowner(__FILE__));
    if (!empty($ownerInfo['dir'])) {
        // Fall back to a file-owner-owned private path when /var/www cannot be provisioned without root.
        $ownerHomePrivateSisConfigPath = rtrim($ownerInfo['dir'], '/') . '/rms-private/sis_auth_secret.php';
    }
}

$privateSisConfigCandidates = $configuredPrivateSisConfigPath
    ? [$configuredPrivateSisConfigPath]
    : array_values(array_unique(array_filter([
        $fixedPrivateSisConfigPath,
        $defaultPrivateSisConfigPath,
        $ownerHomePrivateSisConfigPath
    ])));

$privateSisConfigPath = $privateSisConfigCandidates[0] ?? $defaultPrivateSisConfigPath;
$privateSisConfig = [];
$privateSisConfigError = '';

// Load the first usable private config file from outside /var/www/html when present.
foreach ($privateSisConfigCandidates as $candidatePath) {
    if (!is_file($candidatePath)) {
        continue;
    }

    $privateSisConfigPath = $candidatePath;

    if (!is_readable($candidatePath)) {
        $privateSisConfigError = "SIS private config file is not readable: {$candidatePath}";
    } else {
        $loadedPrivateSisConfig = require $candidatePath;

        if (is_array($loadedPrivateSisConfig)) {
            $privateSisConfig = $loadedPrivateSisConfig;
        } else {
            $privateSisConfigError = "SIS private config file must return an array: {$candidatePath}";
        }
    }

    break;
}

if (!defined('RMS_SIS_PRIVATE_CONFIG_PATH')) {
    define('RMS_SIS_PRIVATE_CONFIG_PATH', $privateSisConfigPath);
}

if (!defined('RMS_SIS_AUTH_URL')) {
    define(
        'RMS_SIS_AUTH_URL',
        getenv('RMS_SIS_AUTH_URL') ?: ($privateSisConfig['auth_url'] ?? 'https://esis.zcasu.edu.zm/api/delegateauth')
    );
}

if (!defined('RMS_SIS_CLIENT_ID')) {
    define('RMS_SIS_CLIENT_ID', getenv('RMS_SIS_CLIENT_ID') ?: ($privateSisConfig['client_id'] ?? 'rms'));
}

if (!defined('RMS_SIS_CLIENT_SECRET')) {
    $clientSecret = getenv('RMS_SIS_CLIENT_SECRET');
    if ($clientSecret === false || trim($clientSecret) === '') {
        $clientSecret = $privateSisConfig['client_secret'] ?? '';
    }

    define('RMS_SIS_CLIENT_SECRET', trim((string)$clientSecret));
}

if (!defined('RMS_SIS_AUTH_TIMEOUT')) {
    define(
        'RMS_SIS_AUTH_TIMEOUT',
        (int)(getenv('RMS_SIS_AUTH_TIMEOUT') ?: ($privateSisConfig['timeout'] ?? 15))
    );
}

if (!defined('RMS_SIS_CONFIG_ERROR')) {
    $configError = '';

    if ($privateSisConfigError !== '') {
        $configError = $privateSisConfigError;
    } elseif (RMS_SIS_CLIENT_SECRET === '') {
        $configError = 'SIS client secret is not configured. Set RMS_SIS_CLIENT_SECRET or create ' . RMS_SIS_PRIVATE_CONFIG_PATH;
    }

    define('RMS_SIS_CONFIG_ERROR', $configError);
}
?>
