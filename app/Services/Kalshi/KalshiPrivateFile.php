<?php

namespace App\Services\Kalshi;

use RuntimeException;

final class KalshiPrivateFile
{
    public function read(mixed $path): string
    {
        if (! is_string($path) || ! str_starts_with($path, '/') || is_link($path) || ! is_file($path) || ! is_readable($path)
            || filesize($path) > 16384 || (fileperms($path) & 0077) !== 0
            || ! function_exists('posix_geteuid') || fileowner($path) !== posix_geteuid()) {
            throw new RuntimeException('Private operator-provided regular file required.');
        }
        $data = file_get_contents($path);
        if ($data === false || $data === '') {
            throw new RuntimeException('Empty credential file.');
        }

        return $data;
    }
}
