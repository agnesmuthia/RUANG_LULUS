<?php

declare(strict_types=1);

namespace RuangLulus\Core\Knowledge;

use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Questions\QuestionCsv;
use RuangLulus\Core\Questions\QuestionImages;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\ZipReader;
use RuntimeException;

/** Impor materi pelajaran dari ZIP: materi.csv, satu file HTML per materi, dan gambarnya. Semua masuk sebagai draf. */
final class LessonImporter
{
    public const array COLUMNS = ['kode', 'judul', 'ringkasan', 'kategori', 'urutan', 'akses', 'file'];

    public const string META_CODE = 'rl_lesson_code';

    /** @return array{created: int, updated: int, skipped: int, errors: list<string>} */
    public static function run(string $file, bool $updateExisting): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        try {
            [$csv, $files] = ZipReader::csvWithFiles($file, ['html', ...QuestionImages::EXTENSIONS]);
            $rows = QuestionCsv::parse($csv, self::COLUMNS);
            // Semua baris diperiksa dulu. Bila ada yang salah, tidak ada materi yang disimpan.
            $errors = self::check($rows, $files);

            if ($errors !== []) {
                return $counts + ['errors' => $errors];
            }

            foreach ($rows as $row) {
                $id = self::idByCode($row['kode']);

                if ($id > 0 && ! $updateExisting) {
                    ++$counts['skipped'];
                    continue;
                }

                self::save($id, $row, $files);
                ++$counts[$id > 0 ? 'updated' : 'created'];
            }
        } catch (RuntimeException $error) {
            return $counts + ['errors' => [$error->getMessage()]];
        }

        // ZIP lama masih menaruh materi guru langsung di SKB.
        JobLessons::organize();
        AuditLog::record('lessons_imported', 'lesson', 0, "baru {$counts['created']}, diperbarui {$counts['updated']}, dilewati {$counts['skipped']}");

        return $counts + ['errors' => []];
    }

    /**
     * @param array<int, array<string, string>> $rows
     * @param array<string, string> $files
     * @return list<string>
     */
    private static function check(array $rows, array $files): array
    {
        $errors = $rows === [] ? ['File tidak berisi materi.'] : [];
        $codes = [];

        foreach ($rows as $number => $row) {
            $problems = array_keys(array_filter([
                'kode dan judul harus diisi.' => $row['kode'] === '' || $row['judul'] === '',
                "kode {$row['kode']} dipakai dua kali." => isset($codes[$row['kode']]),
                "kategori {$row['kategori']} tidak ditemukan." => QuestionCsv::termIdFromPath($row['kategori']) === 0,
                'akses harus gratis atau member.' => ! in_array($row['akses'], ['gratis', 'member'], true),
                "file {$row['file']} tidak ada di dalam ZIP." => ! isset($files[$row['file']]),
            ]));
            $codes[$row['kode']] = true;

            foreach (self::imageNames($files[$row['file']] ?? '') as $name) {
                isset($files[$name]) || $problems[] = "gambar {$name} tidak ada di dalam ZIP.";
            }

            array_push($errors, ...array_map(static fn (string $problem): string => "Baris {$number}: {$problem}", $problems));
        }

        return $errors;
    }

    /**
     * @param array<string, string> $row
     * @param array<string, string> $files
     */
    private static function save(int $id, array $row, array $files): void
    {
        $html = $files[$row['file']];

        foreach (self::imageNames($html) as $name) {
            $url = (string) wp_get_attachment_url(QuestionImages::store($name, $files[$name]));
            $html = str_replace(["src=\"{$name}\"", "src='{$name}'"], 'src="' . esc_url($url) . '"', $html);
        }

        // Materi yang isinya diganti kembali menjadi draf, supaya diperiksa lagi sebelum tampil.
        $saved = wp_insert_post(wp_slash([
            'ID' => $id,
            'post_type' => Article::NAME,
            'post_status' => 'draft',
            'post_title' => sanitize_text_field($row['judul']),
            'post_excerpt' => sanitize_textarea_field($row['ringkasan']),
            'post_content' => trim(wp_kses_post($html)),
            'menu_order' => absint($row['urutan']),
            'meta_input' => [self::META_CODE => $row['kode'], LessonAccess::META => $row['akses'] === 'member' ? '1' : ''],
        ]), true);

        if (is_wp_error($saved)) {
            throw new RuntimeException("Materi {$row['kode']}: {$saved->get_error_message()}");
        }

        wp_set_object_terms($saved, [QuestionCsv::termIdFromPath($row['kategori'])], CategoryTaxonomy::NAME);
    }

    /** @return list<string> Gambar yang dirujuk dengan nama file saja. Alamat lengkap dibiarkan. */
    private static function imageNames(string $html): array
    {
        preg_match_all('/<img\b[^>]*\bsrc=["\']([^"\':\/]+)["\']/i', $html, $matches);

        return array_values(array_unique($matches[1]));
    }

    private static function idByCode(string $code): int
    {
        return (int) (get_posts([
            'post_type' => Article::NAME,
            'post_status' => 'any',
            'numberposts' => 1,
            'fields' => 'ids',
            'meta_key' => self::META_CODE,
            'meta_value' => $code,
        ])[0] ?? 0);
    }
}
