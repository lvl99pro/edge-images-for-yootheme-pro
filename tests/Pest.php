<?php

declare(strict_types=1);

/** PNG with only a signature + IHDR: enough for getimagesize, any declared size, a few bytes. */
function edgePngHeader(int $w, int $h): string
{
    $ihdr = 'IHDR' . pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0);

    return "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr));
}

function edgeTmpFile(string $name, string $bytes): string
{
    $dir = sys_get_temp_dir() . '/edge-images-test-' . getmypid();
    is_dir($dir) || mkdir($dir);
    file_put_contents("$dir/$name", $bytes);

    return "$dir/$name";
}
