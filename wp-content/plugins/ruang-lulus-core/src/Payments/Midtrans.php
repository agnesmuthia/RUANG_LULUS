<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

use RuangLulus\Core\Catalog\CatalogApi;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\RateLimiter;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Pembayaran otomatis lewat halaman Midtrans Snap. Kunci server disimpan di database situs, tidak pernah di kode.
 * Paket hanya dibuka setelah situs bertanya sendiri ke Midtrans; isi kabar yang datang tidak dipercaya begitu saja.
 */
final class Midtrans
{
    private const string ROUTE = '/midtrans';

    /** Alasan permintaan terakhir ditolak, untuk ditunjukkan kepada pengelola dan penguji. */
    private static string $problem = '';

    public static function register(): void
    {
        add_action('rest_api_init', static function (): void {
            register_rest_route(CatalogApi::NAMESPACE, self::ROUTE, [
                'methods' => 'POST',
                'callback' => self::notify(...),
                // Midtrans tidak punya akun di sini. Status dan jumlahnya diperiksa ulang ke Midtrans.
                'permission_callback' => '__return_true',
            ]);
        });
    }

    /** Alamat yang ditempel di dasbor Midtrans pada kolom Payment Notification URL. */
    public static function notificationUrl(): string
    {
        return rest_url(CatalogApi::NAMESPACE . self::ROUTE);
    }

    /** Membuat halaman bayar untuk satu pesanan dan menyimpan alamatnya. */
    public static function start(object $order): string
    {
        global $wpdb;

        $response = self::request('POST', self::host('app') . '/snap/v1/transactions', [
            'transaction_details' => ['order_id' => $order->code, 'gross_amount' => (int) $order->amount],
            'callbacks' => ['finish' => Checkout::orderUrl($order)],
            'expiry' => ['unit' => 'hour', 'duration' => OrderRepository::VALID_HOURS],
        ]);
        $url = (string) ($response['redirect_url'] ?? '');

        if (! self::isPayPage($url)) {
            // Pembeli biasa tidak perlu melihat rincian teknisnya.
            throw new OrderError('Halaman pembayaran belum bisa dibuka. Coba lagi sebentar, atau pilih cara bayar lain.'
                . (PaymentSettings::isTester() && self::$problem !== '' ? ' Keterangan untuk penguji: ' . self::$problem : ''));
        }

        $wpdb->update(Table::Orders->name(), ['pay_url' => $url], ['id' => (int) $order->id]);

        return $url;
    }

    /** Mencoba kunci yang tersimpan dengan menanyakan pesanan yang tidak ada. Kosong berarti kuncinya diterima. */
    public static function problem(): string
    {
        self::request('GET', self::host('api') . '/v2/cek-' . bin2hex(random_bytes(6)) . '/status');

        return self::$problem;
    }

    /** Hanya alamat HTTPS milik Midtrans yang boleh menjadi tujuan pengalihan. */
    public static function isPayPage(string $url): bool
    {
        return wp_parse_url($url, PHP_URL_SCHEME) === 'https' && str_ends_with((string) wp_parse_url($url, PHP_URL_HOST), '.midtrans.com');
    }

    /** Bertanya ke Midtrans apakah pesanan ini sudah dibayar penuh, lalu membuka paketnya. */
    public static function sync(object $order): bool
    {
        if ($order->method !== PaymentMethod::Midtrans->value || $order->status === OrderStatus::Paid->value) {
            return false;
        }

        $status = self::request('GET', self::host('api') . '/v2/' . rawurlencode($order->code) . '/status');
        $state = $status['transaction_status'] ?? '';
        $isPaid = $state === 'settlement' || ($state === 'capture' && ($status['fraud_status'] ?? '') === 'accept');

        return $isPaid
            && ($status['order_id'] ?? '') === $order->code
            && (int) round((float) ($status['gross_amount'] ?? 0)) === (int) $order->amount
            && Checkout::approve((int) $order->id);
    }

    public static function notify(WP_REST_Request $request): WP_REST_Response
    {
        $text = static function (string $key) use ($request): string {
            $value = $request->get_param($key);

            return is_string($value) ? $value : '';
        };
        $signature = hash('sha512', $text('order_id') . $text('status_code') . $text('gross_amount') . PaymentSettings::all()['midtrans_key']);

        if (PaymentSettings::all()['midtrans_key'] === '' || ! hash_equals($signature, $text('signature_key'))) {
            return new WP_REST_Response(['ok' => false], 403);
        }

        $order = OrderRepository::findByCode($text('order_id'));

        // Tombol "Test notification" di dasbor memakai nomor pesanan buatan, jadi tetap dijawab berhasil.
        if ($order !== null) {
            self::sync($order);
        }

        return new WP_REST_Response(['ok' => true]);
    }

    /** Dipakai halaman pesanan, supaya paket tetap terbuka walau kabar dari Midtrans terlambat. */
    public static function refresh(object $order): object
    {
        if (
            $order->method !== PaymentMethod::Midtrans->value
            || $order->status === OrderStatus::Paid->value
            || RateLimiter::hit("midtrans:{$order->id}", HOUR_IN_SECONDS) > 30
        ) {
            return $order;
        }

        return self::sync($order) ? OrderRepository::find((int) $order->id) ?? $order : $order;
    }

    private static function host(string $name): string
    {
        return "https://{$name}." . (PaymentSettings::all()['midtrans_live'] ? '' : 'sandbox.') . 'midtrans.com';
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed> Kosong bila Midtrans tidak bisa dihubungi atau menolak.
     */
    private static function request(string $method, string $url, ?array $body = null): array
    {
        $response = wp_remote_request($url, [
            'method' => $method,
            'timeout' => 15,
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'Authorization' => 'Basic ' . base64_encode(PaymentSettings::all()['midtrans_key'] . ':'),
            ],
            'body' => $body === null ? null : wp_json_encode($body),
        ]);
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = is_wp_error($response) ? [] : (array) json_decode(wp_remote_retrieve_body($response), true);
        // API status menjawab HTTP 200 walau menolak, dengan kodenya di dalam isi.
        $code = (int) ($data['status_code'] ?? 0) === 401 ? 401 : $code;
        self::$problem = self::explain($response, $code, $data);

        if (self::$problem !== '') {
            error_log('RUANG LULUS Midtrans: ' . self::$problem);

            return [];
        }

        return $code >= 200 && $code <= 299 ? $data : [];
    }

    /**
     * @param array<string, mixed>|\WP_Error $response
     * @param array<string, mixed> $data
     */
    private static function explain(array|\WP_Error $response, int $code, array $data): string
    {
        if (is_wp_error($response)) {
            return 'Situs tidak bisa menghubungi Midtrans: ' . $response->get_error_message();
        }

        if ($code === 401) {
            return 'Midtrans menolak Server Key (401). Pastikan yang ditempel Server Key, bukan Client Key, dari lingkungan '
                . (PaymentSettings::all()['midtrans_live'] ? 'Production, karena Mode produksi dicentang.' : 'Sandbox, karena Mode produksi kosong.');
        }

        // Pesanan yang belum ada di Midtrans (404) adalah jawaban wajar.
        if (($code >= 200 && $code <= 299) || $code === 404) {
            return '';
        }

        $messages = implode('; ', array_filter((array) ($data['error_messages'] ?? $data['status_message'] ?? []), is_string(...)));

        return "Midtrans menjawab HTTP {$code}" . ($messages === '' ? '.' : ": {$messages}");
    }
}
