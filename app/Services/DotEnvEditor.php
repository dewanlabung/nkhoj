<?php

namespace App\Services;

use Illuminate\Support\Str;

class DotEnvEditor
{
    private string $path;

    public function __construct()
    {
        $this->path = base_path('.env');
    }

    public function write(array $values): void
    {
        if (!file_exists($this->path)) {
            return;
        }

        $content = file_get_contents($this->path);

        foreach ($values as $key => $value) {
            $line = strtoupper($key) . '=' . $this->formatValue($value);
            $pattern = '/^[ \t]*' . preg_quote(strtoupper($key), '/') . '[ \t]*=[^\r\n]*/m';

            // A callback keeps "$1" or backslashes in a password from being read as references.
            $content = preg_replace_callback($pattern, fn () => $line, $content, -1, $found);

            if (!$found) {
                $content = rtrim($content, "\n") . "\n" . $line . "\n";
            }
        }

        file_put_contents($this->path, $content);
    }

    private function formatValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }
        if ($value === false || $value === 0) {
            return 'false';
        }
        if ($value === true || $value === 1) {
            return 'true';
        }

        $value = trim(str_replace(["\r", "\n"], '', (string) $value));

        if (!preg_match('/^[A-Za-z0-9_.:\/@+,=-]*$/', $value)) {
            $value = '"' . addcslashes($value, '\\"$') . '"';
        }

        return $value;
    }
}
