<?php

declare(strict_types=1);

namespace RuangLulus\Core\Exams;

use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Catalog\CategoryTaxonomy;

/**
 * Menghapus tanda "Disiapkan" begitu simulasi sebuah ujian terbit: ujiannya, bidang yang diujikan, dan ruang di atasnya.
 * Hanya berjalan saat menerbitkan, jadi status yang kemudian diubah admin tidak ditimpa. Kategori tersembunyi tetap tersembunyi.
 */
final class CategoryOpening
{
    private const string OPTION = 'rl_categories_caught_up';

    public static function open(int $examId): void
    {
        $exam = ExamRepository::find($examId);

        if ($exam?->status !== ExamStatus::Published->value) {
            return;
        }

        $isChanged = false;

        foreach ([(int) $exam->term_id, ...array_map(intval(...), array_column($exam->sections, 'term_id'))] as $termId) {
            $category = Catalog::find($termId);

            foreach ($category === null ? [] : [$category, ...Catalog::ancestorsOf($category)] as $step) {
                if (in_array($step->status, [CategoryStatus::Preparing, CategoryStatus::Next], true)) {
                    update_term_meta($step->id, CategoryTaxonomy::META_STATUS, CategoryStatus::Open->value);
                    $isChanged = true;
                }
            }
        }

        if ($isChanged) {
            Catalog::forget();
        }
    }

    /** Sekali saja, untuk simulasi yang sudah terbit sebelum versi 0.16.2. */
    public static function catchUp(): void
    {
        if (get_option(self::OPTION)) {
            return;
        }

        foreach (ExamRepository::open() as $exam) {
            self::open((int) $exam->id);
        }

        update_option(self::OPTION, 1, false);
    }
}
