<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Time;

/** Aturan menyimpan dan memindahkan status soal. Setiap perubahan tercatat di riwayat. */
final class QuestionWorkflow
{
    /**
     * Isi soal yang berubah selalu kembali ke tinjauan, termasuk soal yang sudah terbit.
     *
     * @param array<string, mixed> $data Sudah lolos QuestionValidator.
     */
    public static function save(array $data, int $id = 0, QuestionStatus $newStatus = QuestionStatus::Draft): int
    {
        $current = $id > 0 ? QuestionRepository::find($id) : null;

        if ($current !== null && ! self::hasChanged($current, $data)) {
            // Memindahkan soal ke paket lain tidak mengubah isinya, jadi tidak perlu ditinjau ulang.
            if (isset($data['packet']) && $data['packet'] !== $current->packet) {
                QuestionRepository::update($id, ['packet' => $data['packet']]);
                QuestionRepository::recordRevision($id, 'paket');
            }

            return $id;
        }

        $status = match (true) {
            $current === null => $newStatus,
            $current->status === QuestionStatus::Draft->value => $newStatus,
            default => QuestionStatus::InReview,
        };
        $id = QuestionRepository::save([
            ...$data,
            'status' => $status->value,
            'verified_by' => null,
            'verified_at' => null,
        ], $id);
        QuestionRepository::recordRevision($id, $current === null ? 'dibuat' : 'diubah');

        return $id;
    }

    /** @return string Kosong bila berhasil, atau alasan ditolak. */
    public static function move(int $id, QuestionStatus $next): string
    {
        $question = QuestionRepository::find($id);

        if ($question === null) {
            return 'Soal tidak ditemukan.';
        }

        if (! $next->requiredCapability()->allowed()) {
            return 'Kamu tidak punya izin untuk langkah ini.';
        }

        $current = QuestionStatus::from($question->status);

        if (! $current->canMoveTo($next)) {
            return "{$question->code}: dari {$current->label()} tidak bisa langsung ke {$next->label()}.";
        }

        $missing = in_array($next, [QuestionStatus::InReview, QuestionStatus::Verified], true)
            ? QuestionValidator::missingForReview($question)
            : [];

        if ($missing !== []) {
            return "{$question->code}: lengkapi dulu " . implode(', ', $missing) . '.';
        }

        QuestionRepository::update($id, ['status' => $next->value] + match ($next) {
            QuestionStatus::Verified => ['verified_by' => get_current_user_id(), 'verified_at' => Time::now()],
            QuestionStatus::InReview, QuestionStatus::Draft => ['verified_by' => null, 'verified_at' => null],
            default => [],
        });
        QuestionRepository::recordRevision($id, $next->value);
        AuditLog::record("question_{$next->value}", 'question', $id, $question->code);

        return '';
    }

    /** @param array<string, mixed> $data */
    private static function hasChanged(object $current, array $data): bool
    {
        $normalize = static fn (mixed $value): string => (string) $value;
        $options = static fn (iterable $list): array => array_map(
            static fn (object|array $option): array => array_map($normalize, [
                ((array) $option)['body'], ((array) $option)['image_id'], ((array) $option)['weight'],
            ]),
            [...$list],
        );

        return $options($current->options) !== $options($data['options'])
            || array_any(
                $data,
                static fn (mixed $value, string $key): bool => ! in_array($key, ['options', 'packet'], true) && $normalize($current->$key) !== $normalize($value),
            );
    }
}
