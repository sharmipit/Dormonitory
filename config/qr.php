<?php
/**
 * One place that builds every QR image URL, so all QR codes in the system
 * look the same: brand blue (#3030b6) on white, same quiet zone.
 */
function qr_url(string $data, int $size = 250): string
{
    return 'https://api.qrserver.com/v1/create-qr-code/?' . http_build_query([
        'size'    => $size . 'x' . $size,
        'data'    => $data,
        'color'   => '3030b6',
        'bgcolor' => 'ffffff',
        'margin'  => 0,
        'qzone'   => 1,
        'ecc'     => 'M',
        'format'  => 'png',
    ]);
}
