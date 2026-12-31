<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Plans\PlanRepository;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Store\Library;
use RuangLulus\Core\Store\Pricing;
use RuangLulus\Core\Support\RateLimiter;
use RuangLulus\Core\Vouchers\Vouchers;

/** Halaman /langganan/: memilih paket atau membeli e-book, petunjuk bayar, dan kabar sudah membayar. */
final class CheckoutForms
{
    public static function register(): void
    {
        // Setelah AccountForms, yang sudah memeriksa nonce dan mengalihkan pengunjung yang belum masuk.
        add_action('template_redirect', self::handle(...), 6);
        add_action('wp_enqueue_scripts', self::script(...));
        add_shortcode('rl_langganan', self::render(...));
    }

    public static function tier(string $value): Tier
    {
        return $value === 'pro' ? Tier::Pro : Tier::Premium;
    }

    private static function render(): string
    {
        $userId = get_current_user_id();

        if ($userId === 0) {
            return '';
        }

        $order = OrderRepository::findOwned(sanitize_text_field(wp_unslash($_GET['pesanan'] ?? '')), $userId);

        // Pesanan yang sudah dibuat tetap bisa dilihat walau pembelian ditutup lagi.
        if ($order !== null) {
            return View::render('pesanan', ['order' => Midtrans::refresh($order)]);
        }

        $termId = absint(FormState::old('ujian') ?: wp_unslash($_GET['ujian'] ?? 0));

        if (! PaymentSettings::canOrder()) {
            return View::render('langganan-tutup', ['termId' => $termId]);
        }

        $slug = sanitize_title(wp_unslash($_REQUEST['ebook'] ?? ''));

        if ($slug !== '') {
            $ebook = EbookRepository::findPublished($slug);

            return $ebook === null || $ebook->isFree() || $ebook->lynkUrl !== '' || Library::canDownload($userId, $ebook)
                ? View::render('ebook-tidak-dijual', ['ebook' => $ebook])
                : View::render('beli-ebook', [
                    'ebook' => $ebook,
                    'price' => Pricing::dueFor($userId, $ebook),
                    'methods' => PaymentSettings::methods(),
                    'needsGuardian' => Checkout::needsGuardian($userId),
                    'voucher' => self::voucher($userId, null),
                ]);
        }

        $tier = self::tier(sanitize_key(wp_unslash($_REQUEST['paket'] ?? '')));

        return View::render('langganan', [
            'tier' => $tier,
            'plans' => PlanRepository::shown($tier),
            'exams' => Checkout::exams(),
            'examId' => $termId,
            'methods' => PaymentSettings::methods(),
            'needsGuardian' => Checkout::needsGuardian($userId),
            'orders' => OrderRepository::forUser($userId),
            'voucher' => self::voucher($userId, $tier),
        ]);
    }

    /**
     * Voucher yang diketik pemesan. Kode yang salah menampilkan alasannya, bukan menggagalkan halaman.
     *
     * @return array{row: object|null, code: string, error: string}
     */
    private static function voucher(int $userId, ?Tier $tier): array
    {
        $code = Vouchers::clean(FormState::old('voucher'));

        if ($code === '') {
            return ['row' => null, 'code' => '', 'error' => ''];
        }

        // Kode voucher tidak boleh bisa ditebak dengan mencoba banyak kemungkinan.
        if (RateLimiter::hit("voucher:{$userId}", HOUR_IN_SECONDS) > 30) {
            return ['row' => null, 'code' => $code, 'error' => 'Terlalu banyak percobaan voucher. Coba lagi satu jam lagi.'];
        }

        try {
            return ['row' => Vouchers::check($code, $userId, $tier), 'code' => $code, 'error' => ''];
        } catch (OrderError $error) {
            return ['row' => null, 'code' => $code, 'error' => $error->getMessage()];
        }
    }

    private static function handle(): void
    {
        $action = sanitize_key(wp_unslash($_POST['rl_aksi'] ?? ''));

        if (
            ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || ! in_array($action, ['pesan', 'sudah_bayar'], true)
            || ! is_user_logged_in()
            || ! wp_verify_nonce(self::text('_rl_nonce'), "rl_{$action}")
        ) {
            return;
        }

        $userId = get_current_user_id();
        $old = array_map(self::text(...), array_combine($keys = ['durasi', 'ujian', 'cara', 'payer_name', 'voucher'], $keys));

        // Tombol "Pakai voucher" hanya menghitung ulang ringkasannya, belum membuat pesanan.
        if ($action === 'pesan' && isset($_POST['cek_voucher'])) {
            FormState::keep($old);

            return;
        }

        $method = PaymentMethod::tryFrom($old['cara']);
        $voucher = Vouchers::clean($old['voucher']);
        $isAllowed = self::text('izin') === '1';

        try {
            if ($action === 'pesan') {
                $ebookId = absint($_POST['beli_ebook'] ?? 0);
                $order = $ebookId > 0
                    ? Checkout::placeEbook($userId, $ebookId, $method, $isAllowed, $voucher)
                    : Checkout::place($userId, absint($old['durasi']), absint($old['ujian']), $method, $isAllowed, $voucher);
            } else {
                $order = OrderRepository::findOwned(self::text('pesanan'), $userId) ?? throw new OrderError('Pesanan ini tidak ditemukan.');
                Checkout::claim($order, self::text('payer_name'));
            }
        } catch (OrderError $error) {
            FormState::fail(['' => $error->getMessage()], $old);

            return;
        }

        // Pembayaran otomatis langsung dibawa ke halaman Midtrans. Alamatnya sudah diperiksa saat disimpan.
        if ($action === 'pesan' && Midtrans::isPayPage($order->pay_url)) {
            wp_redirect($order->pay_url);
            exit;
        }

        wp_safe_redirect(Checkout::orderUrl($order));
        exit;
    }

    private static function script(): void
    {
        if (Pages::is('langganan')) {
            wp_enqueue_script_module(
                'rl-langganan',
                plugins_url('assets/langganan.js', RL_CORE_FILE),
                [],
                (string) filemtime(RL_CORE_DIR . '/assets/langganan.js'),
            );
        }
    }

    private static function text(string $key): string
    {
        $value = wp_unslash($_POST[$key] ?? '');

        return is_string($value) ? sanitize_text_field($value) : '';
    }
}
