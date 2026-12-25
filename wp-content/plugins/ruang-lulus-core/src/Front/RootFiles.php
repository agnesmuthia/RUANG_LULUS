<?php

declare(strict_types=1);

namespace RuangLulus\Core\Front;

use RuangLulus\Core\Ads\AdSettings;
use RuangLulus\Core\Growth\DailyRun;
use RuangLulus\Core\Growth\IndexNow;

/** /ads.txt untuk AdSense dan file kunci IndexNow. Dibuat dari pengaturan, jadi tidak perlu mengunggah file ke hosting. */
final class RootFiles
{
    public static function register(): void
    {
        add_action('init', self::serve(...), 0);
    }

    private static function serve(): void
    {
        $path = (string) wp_parse_url((string) wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);

        if (! str_ends_with($path, '.txt')) {
            return;
        }

        $file = substr($path, strlen((string) wp_parse_url(home_url('/'), PHP_URL_PATH)));
        $content = match (true) {
            $file === 'ads.txt' => AdSettings::adsTxt(),
            DailyRun::isEnabled() && $file === IndexNow::key() . '.txt' => IndexNow::key(),
            default => '',
        };

        if ($content !== '') {
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Robots-Tag: noindex');
            echo $content;
            exit;
        }
    }
}
