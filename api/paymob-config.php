<?php
declare(strict_types=1);

function paymobConfig(): array
{
    // cPanel places each account under /home or /homeN.
    if (!preg_match('~^(/home[0-9]*/[^/]+)/~', __DIR__, $matches)) {
        return [];
    }
    $path = $matches[1] . '/tawasul-private/paymob.php';
    if (!is_readable($path)) {
        return [];
    }
    $config = require $path;
    return is_array($config) ? $config : [];
}