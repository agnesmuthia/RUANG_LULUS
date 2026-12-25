<?php

declare(strict_types=1);

namespace RuangLulus\Core\Assistant;

use RuangLulus\Core\Exams\ExamError;
use Throwable;
use WordPress\AiClient\AiClient;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WP_Error;

/** Satu-satunya tempat yang menghubungi layanan AI, lewat AI Client bawaan WordPress. Penyedianya bisa diganti tanpa mengubah kode. */
final class ModelGateway
{
    /** Termasuk token yang dipakai model untuk berpikir. */
    private const int MAX_TOKENS = 6000;
    /** Di bawah batas 60 detik yang umum dipakai server web. */
    private const float TIMEOUT = 50.0;
    /** Penolakan seperti kunci salah tidak ditagih. Selain ini, misalnya sambungan putus, biayanya tetap dihitung supaya batas bulanan aman. */
    private const array UNBILLED = ['prompt_client_error', 'prompt_upstream_server_error', 'prompt_invalid_argument', 'prompt_prevented'];

    /** Perkiraan tertinggi biaya satu permintaan, dalam sepersejuta dolar. */
    public static function maxCost(string $system, string $prompt): int
    {
        // Teks bahasa Indonesia rata-rata lebih dari dua huruf per token, jadi hitungan ini sengaja berlebih.
        return AssistantSettings::cost((int) ceil(strlen($system . $prompt) / 2) + 100, self::MAX_TOKENS);
    }

    /** @param int $useId Nomor pemesanan dari UsageLog::reserve(). */
    public static function answer(string $system, string $prompt, int $useId): string
    {
        ['provider' => $provider, 'model' => $modelId] = AssistantSettings::all();

        try {
            // Model disebut tepat. Bila tidak tersedia, permintaannya gagal, bukan pindah ke model lain yang harganya berbeda.
            $model = AiClient::defaultRegistry()->getProviderModel($provider, $modelId);
        } catch (Throwable $error) {
            self::stop($useId, false, $error->getMessage());
        }

        $result = wp_ai_client_prompt($prompt)
            ->using_model($model)
            ->using_system_instruction($system)
            ->using_max_tokens(self::MAX_TOKENS)
            ->using_request_options(RequestOptions::fromArray([RequestOptions::KEY_TIMEOUT => self::TIMEOUT]))
            ->generate_text_result();

        if ($result instanceof WP_Error) {
            self::stop($useId, ! in_array($result->get_error_code(), self::UNBILLED, true), $result->get_error_code());
        }

        return self::read($result, $useId);
    }

    /** Permintaan kecil dari halaman admin untuk memastikan kunci dan modelnya cocok. Biayanya ikut dihitung. */
    public static function test(int $userId): string
    {
        $system = 'Jawab dengan satu kalimat pendek dalam bahasa Indonesia.';
        $prompt = 'Sebutkan satu kebiasaan belajar yang baik.';

        return self::answer($system, $prompt, UsageLog::reserve($userId, AssistantTask::Explain, 0, self::maxCost($system, $prompt), isLimited: false));
    }

    private static function read(GenerativeAiResult $result, int $useId): string
    {
        $usage = $result->getTokenUsage();
        // Token berpikir ditagih sebagai keluaran. Sebagian penyedia sudah menghitungnya, sebagian belum, jadi dipakai angka yang lebih besar.
        $output = max($usage->getCompletionTokens(), $usage->getTotalTokens() - $usage->getPromptTokens());
        $reason = $result->getCandidates()[0]->getFinishReason();

        try {
            $text = trim($result->toText());
        } catch (Throwable) {
            $text = '';
        }

        $isDone = $reason->isStop() && $text !== '';
        UsageLog::settle($useId, $usage->getPromptTokens(), $output, $isDone);

        return $isDone ? $text : throw new ExamError(match (true) {
            $reason->isContentFilter() => 'Asisten tidak bisa menjawab permintaan ini. Coba tulis dengan cara lain.',
            $reason->isLength() => 'Jawabannya terlalu panjang sehingga terpotong. Coba kirim bagian yang lebih pendek.',
            default => 'Asisten belum bisa menjawab. Coba lagi sebentar lagi.',
        });
    }

    private static function stop(int $useId, bool $isBilled, string $reason): never
    {
        UsageLog::fail($useId, $isBilled);
        // Alasannya untuk admin. Isi pertanyaan siswa tidak ikut dicatat.
        update_option('rl_assistant_error', ['reason' => mb_substr(sanitize_text_field($reason), 0, 200), 'at' => time()], false);

        throw new ExamError('Asisten belum bisa menjawab. Coba lagi sebentar lagi.');
    }
}
