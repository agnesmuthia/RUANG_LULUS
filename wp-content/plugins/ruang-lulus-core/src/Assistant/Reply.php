<?php

declare(strict_types=1);

namespace RuangLulus\Core\Assistant;

use WP_Post;

/** Jawaban model yang sudah aman ditampilkan. Semua HTML dibuat di sini, tidak pernah dari model. */
final readonly class Reply
{
    /** @param list<array{title: string, url: string}> $lessons */
    private function __construct(public string $html, public string $key, public string $next, public array $lessons)
    {
    }

    /** @param array<int, WP_Post> $lessons */
    public static function from(string $text, AssistantTask $task, array $lessons): self
    {
        // Tautan buatan model bisa salah, jadi yang tampil hanya tautan materi dari situs ini.
        $text = (string) preg_replace('~\[([^\]]+)\]\(\s*https?://[^)]*\)~i', '$1', $text);
        $text = (string) preg_replace('~https?://\S+~i', '', $text);
        [$main, $key] = self::split($text, 'KUNCI', $task === AssistantTask::Similar);
        [$main, $next] = self::split($main, 'LANJUTAN', $task === AssistantTask::Interview);
        $shown = $lessons;

        if ($task === AssistantTask::Lessons) {
            preg_match_all('/\[M(\d+)\]/', $main, $matches);
            $shown = array_filter(array_map(static fn (string $id): ?WP_Post => $lessons[(int) $id] ?? null, array_unique($matches[1])));
            // Kode diganti judul aslinya. Kode yang tidak dikenal dibuang.
            $main = (string) preg_replace_callback('/\[M(\d+)\]/', static fn (array $match): string => isset($lessons[(int) $match[1]]) ? '**' . html_entity_decode(get_the_title($lessons[(int) $match[1]]), ENT_QUOTES, 'UTF-8') . '**' : '', $main);
        }

        return new self(
            self::html($main),
            self::html($key),
            trim(str_replace('**', '', $next)),
            array_values(array_map(static fn (WP_Post $post): array => ['title' => html_entity_decode(get_the_title($post), ENT_QUOTES, 'UTF-8'), 'url' => (string) get_permalink($post)], $shown)),
        );
    }

    /** @return array{string, string} Bagian sebelum dan sesudah baris penanda. */
    private static function split(string $text, string $marker, bool $isExpected): array
    {
        $parts = $isExpected ? preg_split('/^[\s*#]*' . $marker . '[\s*:]*$/mu', $text, 2) : [$text];

        return [$parts[0] ?? $text, $parts[1] ?? ''];
    }

    private static function html(string $text): string
    {
        $html = '';
        $isList = false;

        foreach (preg_split('/\R/u', trim($text)) ?: [] as $line) {
            $line = trim((string) preg_replace('/^#+\s*/', '', trim($line)));
            $isItem = preg_match('/^[-*•]\s+/u', $line) === 1;

            if ($isList && ! $isItem) {
                $html .= '</ul>';
            }

            if (! $isList && $isItem) {
                $html .= '<ul>';
            }

            $isList = $isItem;

            if ($line !== '') {
                $safe = (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', esc_html((string) preg_replace('/^[-*•]\s+/u', '', $line)));
                $html .= $isItem ? "<li>{$safe}</li>" : "<p>{$safe}</p>";
            }
        }

        return $html . ($isList ? '</ul>' : '');
    }
}
