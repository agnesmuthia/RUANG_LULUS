<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use RuangLulus\Core\Account\Mailer;
use RuangLulus\Core\Catalog\CatalogApi;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Store\EbookType;
use RuangLulus\Core\Support\RateLimiter;
use RuangLulus\Core\Support\Time;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Daftar langganan kabar lewat email, terpisah dari akun. Alamat baru dikirimi setelah pemiliknya
 * menekan tombol di email konfirmasi, dan setiap kiriman membawa tautan berhenti.
 */
final class Newsletter
{
    public const string PARAM = 'rl_kabar';
    public const int BATCH = 20;

    private const string PENDING = 'pending';
    private const string ACTIVE = 'active';
    private const string JOB = 'rl_newsletter_job';
    private const string HOOK = 'rl_newsletter_send';
    private const int KEEP_PENDING_DAYS = 7;

    public static function register(): void
    {
        add_action('rest_api_init', static function (): void {
            register_rest_route(CatalogApi::NAMESPACE, '/kabar', [
                'methods' => 'POST',
                'callback' => self::subscribe(...),
                'permission_callback' => '__return_true',
                'args' => [
                    'email' => ['type' => 'string', 'required' => true, 'maxLength' => 190],
                    'dewasa' => ['type' => 'boolean', 'required' => true],
                    'situs' => ['type' => 'string', 'default' => ''],
                ],
            ]);
        });
        add_action('template_redirect', self::respond(...), 1);
        add_action(self::HOOK, self::sendBatch(...));
    }

    private static function sign(string $purpose, object $row): string
    {
        return substr(hash_hmac('sha256', "{$purpose}|{$row->id}|{$row->email}", wp_salt('auth')), 0, 32);
    }

    public static function link(string $purpose, object $row): string
    {
        return add_query_arg([self::PARAM => $purpose, 'id' => $row->id, 'kunci' => self::sign($purpose, $row)], home_url('/'));
    }

    public static function find(string $email): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE email = %s', Table::Subscribers->name(), $email));
    }

    public static function remove(string $email): bool
    {
        global $wpdb;

        return (int) $wpdb->delete(Table::Subscribers->name(), ['email' => $email]) > 0;
    }

    /** @return array{active: int, pending: int} */
    public static function counts(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare('SELECT status, COUNT(*) total FROM %i GROUP BY status', Table::Subscribers->name()), OBJECT_K);

        return ['active' => (int) ($rows[self::ACTIVE]->total ?? 0), 'pending' => (int) ($rows[self::PENDING]->total ?? 0)];
    }

    /** @return list<object> Hanya yang sudah mengonfirmasi. */
    public static function active(int $afterId = 0, int $limit = PHP_INT_MAX): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE status = %s AND id > %d ORDER BY id LIMIT %d',
            Table::Subscribers->name(),
            self::ACTIVE,
            $afterId,
            min($limit, 100000),
        ));
    }

    public static function purgePending(): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE status = %s AND created_at < %s',
            Table::Subscribers->name(),
            self::PENDING,
            Time::now('-' . self::KEEP_PENDING_DAYS . ' days'),
        ));
    }

    /** Jawabannya sama untuk alamat baru maupun lama, supaya tidak bisa dipakai menebak siapa yang berlangganan. */
    private static function subscribe(WP_REST_Request $request): WP_REST_Response
    {
        global $wpdb;

        $answer = static fn (string $message, int $code = 200): WP_REST_Response => new WP_REST_Response(['pesan' => $message], $code);
        $email = strtolower(trim((string) $request['email']));

        // Kolom jebakan yang tidak terlihat manusia.
        if ($request['situs'] !== '') {
            return $answer('Periksa emailmu untuk konfirmasi.');
        }

        if (! is_email($email)) {
            return $answer('Alamat email ini belum lengkap.', 400);
        }

        if ($request['dewasa'] !== true) {
            return $answer('Newsletter hanya untuk usia 18 tahun ke atas. Materi dan latihan tetap bisa kamu buka tanpa email.', 400);
        }

        if (RateLimiter::hit('kabar:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) > 20 || RateLimiter::hit("kabar-email:{$email}", DAY_IN_SECONDS) > 3) {
            return $answer('Terlalu sering dicoba. Ulangi besok.', 429);
        }

        $row = self::find($email);

        if ($row === null) {
            $wpdb->insert(Table::Subscribers->name(), ['email' => $email, 'status' => self::PENDING, 'created_at' => Time::now()]);
            $row = self::find($email);
        }

        if ($row !== null && $row->status === self::PENDING && ! Mailer::newsletterConfirm($email, self::link('setuju', $row))) {
            return $answer('Email konfirmasi belum bisa dikirim. Coba lagi nanti.', 500);
        }

        return $answer('Periksa emailmu (juga folder spam), lalu tekan tombol konfirmasinya.');
    }

    /** Halaman konfirmasi dan berhenti langganan. Perubahan baru terjadi saat tombolnya ditekan, karena pemindai email ikut membuka tautan. */
    private static function respond(): void
    {
        global $wpdb;

        $purpose = $_GET[self::PARAM] ?? '';

        if (! in_array($purpose, ['setuju', 'berhenti'], true)) {
            return;
        }

        $id = absint($_GET['id'] ?? 0);
        $row = $id > 0 ? $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Table::Subscribers->name(), $id)) : null;
        $key = $_GET['kunci'] ?? '';
        $home = '<p><a href="' . esc_url(home_url('/')) . '">Ke beranda</a></p>';
        nocache_headers();

        if ($row === null || ! is_string($key) || ! hash_equals(self::sign($purpose, $row), $key)) {
            wp_die('Tautan ini sudah tidak berlaku.' . $home, 'Newsletter', ['response' => 200]);
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $button = $purpose === 'setuju' ? 'Ya, kirimi saya kabar' : 'Berhenti berlangganan';
            wp_die(
                '<p>' . esc_html($purpose === 'setuju' ? "Konfirmasi langganan untuk {$row->email}." : "Berhenti mengirim kabar ke {$row->email}?") . '</p>'
                . '<form method="post"><button class="button">' . esc_html($button) . '</button></form>' . $home,
                'Newsletter',
                ['response' => 200],
            );
        }

        if ($purpose === 'berhenti') {
            self::remove($row->email);
            wp_die('Sudah berhenti. Alamatmu dihapus dari daftar.' . $home, 'Newsletter', ['response' => 200]);
        }

        $wpdb->update(Table::Subscribers->name(), ['status' => self::ACTIVE, 'confirmed_at' => Time::now()], ['id' => $row->id]);
        $gifts = add_query_arg('jenis', 'ebook', EbookType::url());
        wp_die(
            'Terima kasih, langgananmu aktif. <p><a href="' . esc_url($gifts) . '">Lihat e-book gratis</a></p>' . $home,
            'Newsletter',
            ['response' => 200],
        );
    }

    /** @return array{subject: string, body: string, after: int, sent: int, failed: int, total: int, done: bool}|null */
    public static function job(): ?array
    {
        return get_option(self::JOB) ?: null;
    }

    /** @return bool False bila kiriman sebelumnya belum selesai. */
    public static function queue(string $subject, string $body): bool
    {
        if (self::job()['done'] ?? true) {
            update_option(self::JOB, ['subject' => $subject, 'body' => $body, 'after' => 0, 'sent' => 0, 'failed' => 0, 'total' => self::counts()['active'], 'done' => false], false);
            wp_schedule_single_event(time(), self::HOOK);

            return true;
        }

        return false;
    }

    public static function cancel(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
        $job = self::job();

        if ($job !== null) {
            update_option(self::JOB, ['done' => true] + $job, false);
        }
    }

    /** Sedikit demi sedikit, karena hosting membatasi jumlah email per jam. */
    private static function sendBatch(): void
    {
        $job = self::job();

        if ($job === null || $job['done']) {
            return;
        }

        $rows = self::active($job['after'], self::BATCH);

        foreach ($rows as $row) {
            // Dicatat sebelum mengirim: lebih baik satu orang terlewat daripada dikirimi dua kali.
            $job['after'] = (int) $row->id;
            update_option(self::JOB, $job, false);
            Mailer::newsletter($row->email, $job['subject'], $job['body'], self::link('berhenti', $row)) ? $job['sent']++ : $job['failed']++;
        }

        $job['done'] = count($rows) < self::BATCH;
        update_option(self::JOB, $job, false);

        if (! $job['done']) {
            wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, self::HOOK);
        }
    }

    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::HOOK);
    }
}
