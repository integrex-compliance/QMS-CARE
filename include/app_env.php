<?php
/**
 * A small reader for the .env file.
 *
 * The project has no composer packages, so the .env file is read here instead
 * of through a library. A value the server already knows (getenv) always wins
 * over the file, so the hosting panel can change anything here without the
 * file being touched.
 *
 * The file lives in the root of the project and is kept out of the repository
 * by .gitignore.
 */
if (!function_exists('appEnvFile')) {
    /** The .env file this project reads. */
    function appEnvFile(): string {
        // The hosting panel may point the project at another file.
        $path = getenv('AITF_ENV_FILE');
        if ($path && is_file($path)) return $path;
        return dirname(__DIR__) . '/.env';
    }

    /** Every value of the .env file, read once. */
    function appEnvAll(): array {
        static $values = null;
        static $stamp = null;
        $file = appEnvFile();
        // The file is read again when it changes, so a change to it is
        // picked up without restarting anything.
        $now = $file . '|' . (is_file($file) ? (string)filemtime($file) : '');
        if ($values !== null && $stamp === $now) return $values;
        $values = [];
        $stamp = $now;
        if (!is_file($file) || !is_readable($file)) return $values;
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            // A line may begin with "export ".
            if (strpos($line, 'export ') === 0) $line = trim(substr($line, 7));
            $equals = strpos($line, '=');
            if ($equals === false) continue;
            $key = trim(substr($line, 0, $equals));
            if ($key === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $key)) continue;
            $value = trim(substr($line, $equals + 1));
            $last = strlen($value) - 1;
            if ($last >= 1 && ($value[0] === '"' || $value[0] === "'") && $value[$last] === $value[0]) {
                // A quoted value keeps everything inside it.
                $value = substr($value, 1, -1);
                if ($value[0] === '"') $value = str_replace(['\\n', '\\t', '\\"', '\\\\'], ["\n", "\t", '"', '\\'], $value);
            } else {
                // A bare value ends at a comment.
                $hash = strpos($value, ' #');
                if ($hash !== false) $value = trim(substr($value, 0, $hash));
            }
            $values[$key] = $value;
        }
        return $values;
    }

    /** One value: the one the server knows, or the one of the .env file. */
    function appEnv(string $key, $default = null) {
        $value = getenv($key);
        if ($value !== false && $value !== '') return $value;
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') return $_ENV[$key];
        $all = appEnvAll();
        if (isset($all[$key]) && $all[$key] !== '') return $all[$key];
        return $default;
    }

    /** One value, read as true or false. */
    function appEnvBool(string $key, bool $default = false): bool {
        $value = appEnv($key, null);
        if ($value === null) return $default;
        $value = strtolower(trim((string)$value));
        if ($value === '') return $default;
        if (in_array($value, ['1', 'true', 'yes', 'on', 'enabled'], true)) return true;
        if (in_array($value, ['0', 'false', 'no', 'off', 'disabled'], true)) return false;
        return $default;
    }
}
