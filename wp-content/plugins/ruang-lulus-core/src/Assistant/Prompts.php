<?php

declare(strict_types=1);

namespace RuangLulus\Core\Assistant;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\AttemptApi;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Knowledge\LessonAccess;
use RuangLulus\Core\Knowledge\Recommendations;
use RuangLulus\Core\Learning\Analytics;
use RuangLulus\Core\Learning\AnswerHistory;
use RuangLulus\Core\Questions\MarkedAnswer;
use RuangLulus\Core\Questions\QuestionType;
use WP_Post;

/** Menyusun bahan untuk model. Nama, email, dan nomor akun siswa tidak pernah ikut. */
final class Prompts
{
    private const int MAX_LESSONS = 15;

    public static function explain(object $question): string
    {
        return self::question($question) . "\n\nJelaskan soal ini.";
    }

    public static function mistake(object $question, object $answer): string
    {
        AttemptApi::feedback($question, $answer)['benar'] && throw new ExamError('Jawaban terakhirmu untuk soal ini sudah tepat.');

        return self::question($question) . "\n" . self::data('jawaban siswa', self::answerText($question, $answer)) . "\n\nJelaskan kenapa jawaban siswa belum tepat.";
    }

    public static function similar(object $question, int $variant): string
    {
        return self::question($question) . "\n\nTulis satu soal serupa. Ini versi ke-{$variant}, jadi buat berbeda dari versi lain.";
    }

    /** @return array{string, array<int, WP_Post>} */
    public static function recommendation(int $userId, Category $exam): array
    {
        $answers = AnswerHistory::latest($userId, $exam->id);
        $answers === [] && throw new ExamError("Selesaikan latihan atau simulasi {$exam->name} dulu, supaya ada hasil yang bisa dibaca.");
        $lines = [];
        $scores = [];

        foreach (Analytics::mastery($answers) as $field) {
            $lines[] = "{$field['category']->name}: {$field['percent']}% dari {$field['answered']} soal";
            $scores[$field['category']->id] = $field['percent'] / 100;

            foreach ($field['topics'] as $topic) {
                $lines[] = "- {$topic['category']->name}: {$topic['percent']}% dari {$topic['answered']} soal";
                $scores[$topic['category']->id] = $topic['percent'] / 100;
            }
        }

        $lessons = self::lessonsFor($scores, $exam->id, self::MAX_LESSONS);
        $lessons === [] && throw new ExamError("Materi {$exam->name} belum terbit.");
        $list = array_map(static fn (WP_Post $post): string => "[M{$post->ID}] " . self::plain($post->post_title), $lessons);

        return [
            "Ujian: {$exam->name}\n" . self::data('hasil latihan siswa', implode("\n", $lines)) . "\n" . self::data('materi yang tersedia', implode("\n", $list)) . "\n\nSarankan urutan belajarnya.",
            $lessons,
        ];
    }

    public static function practice(AssistantTask $task, string $topic, string $text): string
    {
        return $task === AssistantTask::Interview
            ? self::data('pertanyaan pewawancara', $topic) . "\n" . self::data('jawaban siswa', $text) . "\n\nBeri umpan balik."
            : self::data('topik esai', $topic === '' ? 'Tidak disebutkan' : $topic) . "\n" . self::data('esai siswa', $text) . "\n\nBeri umpan balik.";
    }

    /**
     * @param array<int, float> $scores
     * @return array<int, WP_Post> Hanya materi yang boleh dibuka siswa ini.
     */
    public static function lessonsFor(array $scores, int $termId, int $limit): array
    {
        $lessons = array_filter(Recommendations::for($scores, $termId, 100), static fn (WP_Post $post): bool => ! LessonAccess::isLocked($post));

        return array_column(array_slice($lessons, 0, $limit), null, 'ID');
    }

    /** Jawaban terakhir yang kuncinya sudah terbuka. */
    public static function lastAnswer(int $userId, int $questionId): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            "SELECT a.option_id, a.response FROM %i a INNER JOIN %i t ON t.id = a.attempt_id
             WHERE t.user_id = %d AND a.question_id = %d AND a.answered_at IS NOT NULL AND (a.option_id IS NOT NULL OR a.response <> '')
             ORDER BY a.answered_at DESC, t.id DESC LIMIT 1",
            Table::AttemptAnswers->name(),
            Table::Attempts->name(),
            $userId,
            $questionId,
        ));
    }

    /** Siswa kadang menulis data dirinya di esai. Yang mudah dikenali dihapus sebelum dikirim. */
    public static function withoutContacts(string $text, string $name): string
    {
        $text = (string) preg_replace(['/[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+/u', '/\+?\d(?:[\s.-]?\d){9,}/'], ['[email dihapus]', '[nomor dihapus]'], $text);

        return mb_strlen(trim($name)) >= 3 ? (string) preg_replace('/(?<!\pL)' . preg_quote(trim($name), '/') . '(?!\pL)/iu', '[nama]', $text) : $text;
    }

    private static function question(object $question): string
    {
        $type = QuestionType::from($question->type);
        $best = max(array_map(intval(...), array_column($question->options, 'weight')) ?: [0]);
        $options = [];

        // Huruf sengaja tidak dipakai, karena urutan pilihan di layar siswa diacak.
        foreach ($question->options as $option) {
            $weight = (int) $option->weight;
            $note = match ($type) {
                QuestionType::Weighted => "skor {$weight}",
                QuestionType::Statements => $weight > 0 ? 'benar' : 'salah',
                default => $weight === $best ? 'kunci' : 'bukan kunci',
            };
            $options[] = '- ' . self::plain($option->body) . " ({$note})";
        }

        return implode("\n", array_filter([
            'Ujian: ' . (Catalog::examOf((int) $question->term_id)->name ?? '-') . ', materi: ' . (Catalog::find((int) $question->term_id)->name ?? '-'),
            self::data('soal', self::plain($question->body)),
            self::data(match ($type) {
                QuestionType::Short => 'kunci isian',
                QuestionType::Statements => 'pernyataan',
                default => 'pilihan',
            }, implode("\n", $options)),
            self::data('pembahasan situs', self::plain($question->explanation) ?: 'Belum ada'),
            $question->source_name === '' ? '' : self::data('sumber', self::plain($question->source_name)),
        ]));
    }

    private static function answerText(object $question, object $answer): string
    {
        $bodies = array_map(self::plain(...), array_column($question->options, 'body', 'id'));

        return match (QuestionType::from($question->type)) {
            QuestionType::Short => $answer->response,
            QuestionType::Multiple => implode("\n", array_map(static fn (int $id): string => '- ' . ($bodies[$id] ?? ''), array_keys(array_filter(MarkedAnswer::read($answer->response))))) ?: 'Tidak memilih apa pun',
            QuestionType::Statements => implode("\n", array_map(static fn (int $id, bool $mark): string => '- ' . ($bodies[$id] ?? '') . ': ' . ($mark ? 'benar' : 'salah'), array_keys($marks = MarkedAnswer::read($answer->response)), $marks)),
            default => $bodies[(int) $answer->option_id] ?? throw new ExamError('Pilihan soal ini sudah diperbarui sejak kamu menjawabnya.'),
        };
    }

    /** Tag penutup di dalam teks dibuang, supaya tulisan siswa tidak bisa keluar dari bagian datanya. */
    private static function data(string $name, string $text): string
    {
        return "<data nama=\"{$name}\">\n" . trim((string) preg_replace('~</?\s*data\b[^>]*>~i', '', $text)) . "\n</data>";
    }

    private static function plain(string $html): string
    {
        $lines = (string) preg_replace('~<(br|/p|/li|/tr|/pre)\b[^>]*>~i', "\n", (string) preg_replace('~</t[dh]>~i', ' | ', $html));

        return trim((string) preg_replace("/\n{3,}/", "\n\n", html_entity_decode(wp_strip_all_tags($lines), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
