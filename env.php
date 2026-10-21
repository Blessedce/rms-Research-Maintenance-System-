<?php
/**
 * Minimal .env loader (no external dependency required).
 *
 * SECURITY: db.php and email.php used to have real production credentials
 * (the DB password and the SMTP account password) hardcoded directly in
 * source. Anyone who saw the source — a contributor, a leaked backup, a
 * public repo — had the live credentials. This loader reads them instead
 * from a `.env` file that stays out of version control (see .gitignore),
 * so the secrets live only on the server that actually needs them.
 *
 * Values already present in the real process environment (e.g. set by the
 * web server, a hosting platform, or a container orchestrator) are never
 * overwritten by .env —.env is a local-development / single-box fallback.
 *
 * WHERE THE FILE LIVES: on the live server this now reads from an absolute
 * path OUTSIDE the web root (see RMS_ENV_FILE below) instead of a path
 * relative to this file. Previously it always read __DIR__ . '/.env', i.e.
 * the same folder every deployment (a fresh unzip/upload of the codebase)
 * overwrites — that's exactly how this file ended up missing/blank more
 * than once. A path outside the deployed folder never gets touched by a
 * deploy, no matter how the deploy is done (unzip-over-the-top, rsync,
 * git pull, etc). Local/dev setups (e.g. XAMPP) that don't have that
 * external file just fall back to the old __DIR__ . '/.env' location
 * below, so this is backward compatible.
 */

if (!function_exists('loadEnvFile')) {
    function loadEnvFile($path) {
        if (!is_readable($path)) {
            return;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);
            if (strlen($value) >= 2) {
                $first = $value[0];
                $last = substr($value, -1);
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                }
            }
            if (getenv($name) === false) {
                putenv("$name=$value");
                $_ENV[$name] = $value;
            }
        }
    }
}

// Prefer an external path outside the web root (override with the real
// RMS_ENV_FILE process/server environment variable if you ever need a
// different location). Falls back to the old alongside-the-code path if
// the external file isn't present, so local/dev environments are unaffected.
$externalEnvPath = getenv('RMS_ENV_FILE') ?: '/etc/rms/.env';
if (is_readable($externalEnvPath)) {
    loadEnvFile($externalEnvPath);
} else {
    loadEnvFile(__DIR__ . '/.env');
}

if (!function_exists('env')) {
    /**
     * Fetch a config/secret value from the environment.
     *
     * @param string $key
     * @param string|null $default Used only if provided; if omitted and the
     *                              key is missing, this throws rather than
     *                              silently returning an empty/null secret.
     * @return string
     */
    function env($key, $default = null) {
        $value = getenv($key);
        if ($value === false) {
            $value = $_ENV[$key] ?? null;
        }
        if ($value === null) {
            if (func_num_args() >= 2) {
                return $default;
            }
            throw new RuntimeException(
                "Missing required environment variable '$key'. " .
                "Copy .env.example to .env and fill in real values."
            );
        }
        return $value;
    }
}
