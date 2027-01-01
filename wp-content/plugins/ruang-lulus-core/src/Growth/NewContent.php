<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use RuangLulus\Core\Knowledge\Article;
use RuangLulus\Core\Store\EbookType;
use RuangLulus\Core\Support\Time;
use WP_Post;

/** Mengabari mesin pencari begitu ada artikel atau materi baru, tanpa menunggu pemeriksaan pagi. */
final class NewContent
{
    public const string LAST = 'rl_last_announce';

    private const string HOOK = 'rl_announce_new';

    public static function register(): void
    {
        add_action('transition_post_status', static function (string $new, string $old, WP_Post $post): void {
            if ($new === 'publish' && $old !== 'publish' && in_array($post->post_type, ['post', Article::NAME, EbookType::NAME], true) && ! wp_next_scheduled(self::HOOK)) {
                // Ditunda sebentar supaya judul, kategori, dan ringkasannya sudah tersimpan.
                wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK);
            }
        }, 10, 3);
        add_action(self::HOOK, self::run(...));
    }

    public static function run(): void
    {
        update_option(self::LAST, ['at' => Time::now(), ...IndexNow::submit(SitePages::all())], false);
    }

    /** @return array{at: string, sent: int, note: string}|null */
    public static function last(): ?array
    {
        return get_option(self::LAST) ?: null;
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }
}
