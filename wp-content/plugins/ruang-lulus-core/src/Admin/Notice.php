<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

/** Pesan satu kali yang tampil setelah admin dialihkan kembali ke halamannya. */
final class Notice
{
    /**
     * @param list<string> $details
     * @param array<string, mixed> $input Isian formulir yang gagal, supaya tidak perlu diketik ulang.
     */
    public static function flash(string $message, bool $isError = false, array $details = [], array $input = []): void
    {
        set_transient(self::key(), compact('message', 'isError', 'details', 'input'), 10 * MINUTE_IN_SECONDS);
    }

    /** @return array<string, mixed> Isian formulir yang gagal disimpan, bila ada. */
    public static function show(): array
    {
        $notice = get_transient(self::key());

        if (! is_array($notice)) {
            return [];
        }

        delete_transient(self::key());
        printf('<div class="notice notice-%s"><p>%s</p>', $notice['isError'] ? 'error' : 'success', esc_html($notice['message']));

        if ($notice['details'] !== []) {
            $rest = count($notice['details']) - 50;
            echo '<ul class="ul-disc">';

            foreach (array_slice($notice['details'], 0, 50) as $detail) {
                printf('<li>%s</li>', esc_html($detail));
            }

            echo $rest > 0 ? "<li>dan {$rest} lainnya</li></ul>" : '</ul>';
        }

        echo '</div>';

        return $notice['input'];
    }

    private static function key(): string
    {
        return 'rl_notice_' . get_current_user_id();
    }
}
