<?php

declare(strict_types=1);

namespace RuangLulus\Core\Assistant;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\ExamError;
use RuangLulus\Core\Support\Time;

/**
 * Menghitung pemakaian dan biaya. Isi pertanyaan siswa tidak pernah dicatat.
 *
 * Biaya terbesar yang mungkin dipesan lebih dulu, baru diganti biaya sebenarnya. Dengan begitu permintaan serentak tidak bisa melewati batas.
 */
final class UsageLog
{
    private const string RUNNING = 'jalan';
    private const string DONE = 'selesai';
    private const string FAILED = 'gagal';

    /** Jawaban yang disimpan untuk dipakai ulang tidak berisi data siswa. */
    private const int KEEP_ANSWERS_DAYS = 180;
    private const int KEEP_USES_DAYS = 400;

    /** @return int Nomor pemesanan untuk settle() atau fail(). */
    public static function reserve(int $userId, AssistantTask $task, int $questionId, int $maxCost, bool $isLimited = true): int
    {
        global $wpdb;

        ['model' => $model, 'monthly_usd' => $budget, 'daily' => $daily] = AssistantSettings::all();
        $wpdb->insert(Table::AssistantUses->name(), [
            'user_id' => $userId,
            'task' => $task->value,
            'question_id' => $questionId ?: null,
            'status' => self::RUNNING,
            'model' => $model,
            'cost' => $maxCost,
            'created_at' => Time::now(),
        ]) ?: throw new ExamError('Asisten belum bisa dipakai. Coba lagi nanti.');
        $id = (int) $wpdb->insert_id;
        $today = $wpdb->get_row($wpdb->prepare(
            'SELECT COALESCE(SUM(status <> %s), 0) AS used, COUNT(*) AS tries FROM %i WHERE user_id = %d AND created_at >= %s AND id <= %d',
            self::FAILED,
            Table::AssistantUses->name(),
            $userId,
            Time::startOfToday(),
            $id,
        ));

        $reason = match (true) {
            // Permintaan yang gagal tidak memotong jatah, tetapi tetap dibatasi supaya tidak diulang terus.
            $isLimited && ((int) $today->used > $daily || (int) $today->tries > $daily * 2) => "Jatah {$daily} pertanyaan hari ini sudah habis. Jatahmu kembali besok.",
            self::monthCost($id) > (int) ($budget * 1_000_000) => 'Asisten sedang istirahat sampai bulan depan. Pembahasan dan materi tetap bisa kamu buka.',
            default => '',
        };

        if ($reason !== '') {
            $wpdb->delete(Table::AssistantUses->name(), ['id' => $id]);
            throw new ExamError($reason);
        }

        return $id;
    }

    public static function settle(int $id, int $inputTokens, int $outputTokens, bool $isDone = true): void
    {
        global $wpdb;

        $wpdb->update(Table::AssistantUses->name(), [
            'status' => $isDone ? self::DONE : self::FAILED,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cost' => AssistantSettings::cost($inputTokens, $outputTokens),
        ], ['id' => $id]);
    }

    /** @param bool $isBilled Benar bila penyedia mungkin tetap menagih, misalnya sambungan putus saat jawaban sedang ditulis. */
    public static function fail(int $id, bool $isBilled): void
    {
        global $wpdb;

        $wpdb->update(Table::AssistantUses->name(), ['status' => self::FAILED] + ($isBilled ? [] : ['cost' => 0]), ['id' => $id]);
    }

    /** Biaya bulan ini dalam sepersejuta dolar, termasuk yang masih dipesan. */
    public static function monthCost(int $untilId = PHP_INT_MAX): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COALESCE(SUM(cost), 0) FROM %i WHERE created_at >= %s AND id <= %d',
            Table::AssistantUses->name(),
            Time::startOfMonth(),
            $untilId,
        ));
    }

    public static function leftToday(int $userId): int
    {
        global $wpdb;

        $used = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE user_id = %d AND created_at >= %s AND status <> %s',
            Table::AssistantUses->name(),
            $userId,
            Time::startOfToday(),
            self::FAILED,
        ));

        return max(0, AssistantSettings::all()['daily'] - $used);
    }

    /** @return list<object{task: string, done: string, failed: string, cost: string}> Pemakaian bulan ini per jenis bantuan. */
    public static function monthly(): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT task, SUM(status = %s) AS done, SUM(status = %s) AS failed, SUM(cost) AS cost FROM %i WHERE created_at >= %s GROUP BY task ORDER BY cost DESC',
            self::DONE,
            self::FAILED,
            Table::AssistantUses->name(),
            Time::startOfMonth(),
        ));
    }

    public static function countFor(int $userId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id = %d', Table::AssistantUses->name(), $userId));
    }

    /** Catatan biaya tetap ada setelah akun dihapus, tetapi tidak lagi terhubung ke siapa pun. */
    public static function forgetUser(int $userId): void
    {
        global $wpdb;

        $wpdb->update(Table::AssistantUses->name(), ['user_id' => 0], ['user_id' => $userId]);
    }

    public static function savedAnswer(string $hash): ?string
    {
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare('SELECT body FROM %i WHERE hash = %s', Table::AssistantAnswers->name(), $hash));
    }

    public static function saveAnswer(string $hash, string $body): void
    {
        global $wpdb;

        $wpdb->replace(Table::AssistantAnswers->name(), ['hash' => $hash, 'body' => $body, 'created_at' => Time::now()]);
    }

    public static function forgetAnswers(): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare('DELETE FROM %i', Table::AssistantAnswers->name()));
    }

    public static function purgeOld(): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE created_at < %s', Table::AssistantAnswers->name(), Time::now('-' . self::KEEP_ANSWERS_DAYS . ' days')));
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE created_at < %s', Table::AssistantUses->name(), Time::now('-' . self::KEEP_USES_DAYS . ' days')));
    }
}
