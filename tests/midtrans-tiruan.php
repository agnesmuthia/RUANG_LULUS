<?php

/**
 * Midtrans tiruan untuk pengujian browser. Salin ke wp-content/mu-plugins situs UJI, jangan ke situs asli.
 */

add_filter('pre_http_request', static function (mixed $pre, array $args, string $url): mixed {
    if (! str_contains($url, 'midtrans.com')) {
        return $pre;
    }

    $body = str_contains($url, '/snap/')
        ? '{"redirect_url":"https://app.sandbox.midtrans.com/snap/v4/redirection/uji"}'
        : '{"transaction_status":"pending"}';

    return ['headers' => [], 'body' => $body, 'response' => ['code' => 200, 'message' => ''], 'cookies' => [], 'filename' => null];
}, 20, 3);
