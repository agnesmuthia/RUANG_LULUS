<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

/** Nama materi kisi-kisi satu soal, dari kategori dan kolom topiknya. */
final class Material
{
    /**
     * Contoh: "Nasionalisme" untuk soal TWK, "Numerik, Deret angka" untuk TIU, dan "Pelayanan publik" untuk TKP.
     *
     * @param object $question Baris soal, boleh dari riwayat perubahan.
     * @param int $sectionId Subtes yang namanya sudah tampil, jadi tidak diulang.
     */
    public static function label(object $question, int $sectionId): string
    {
        $termId = (int) $question->term_id;
        $term = $termId === $sectionId ? '' : wp_specialchars_decode(get_term($termId)->name ?? '');
        $topic = trim((string) $question->topic);

        // "Pancasila" tidak ditulis lagi di depan "Empat konsensus kebangsaan: Pancasila".
        return match (true) {
            $topic === '' => $term,
            $term === '', mb_stripos($topic, $term) !== false => $topic,
            default => "{$term}, {$topic}",
        };
    }

    /** Nama subtes dan materinya, misalnya "TWK" dan tulisan kecil "Nasionalisme" di sampingnya. */
    public static function html(object $question, int $sectionId, string $section): string
    {
        $label = self::label($question, $sectionId);

        return ($section === '' ? '' : sprintf('<b>%s</b>', esc_html($section)))
            . ($label === '' ? '' : sprintf(' <small><span class="rl-sr">Materi: </span>%s</small>', esc_html($label)));
    }
}
