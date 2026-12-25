<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Plans\PlanRepository;

/** Halaman /langganan/: memilih paket, petunjuk bayar, dan kabar sudah membayar. */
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
            return View::render('pesanan', ['order' => $order]);
        }

        if (! PaymentSettings::canOrder()) {
            return View::render('langganan-tutup');
        }

        $tier = self::tier(sanitize_key(wp_unslash($_REQUEST['paket'] ?? '')));

        return View::render('langganan', [
            'tier' => $tier,
            'plans' => PlanRepository::shown($tier),
            'exams' => Checkout::exams(),
            'methods' => PaymentSettings::methods(),
            'needsGuardian' => Checkout::needsGuardian($userId),
            'orders' => OrderRepository::forUser($userId),
        ]);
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

        try {
            if ($action === 'pesan') {
                $order = Checkout::place(
                    $userId,
                    absint($_POST['durasi'] ?? 0),
                    absint($_POST['ujian'] ?? 0),
                    PaymentMethod::tryFrom(self::text('cara')),
                    self::text('izin') === '1',
                );
            } else {
                $order = OrderRepository::findOwned(self::text('pesanan'), $userId) ?? throw new OrderError('Pesanan ini tidak ditemukan.');
                Checkout::claim($order, self::text('payer_name'));
            }
        } catch (OrderError $error) {
            FormState::fail(['' => $error->getMessage()], [
                'durasi' => self::text('durasi'), 'ujian' => self::text('ujian'), 'cara' => self::text('cara'), 'payer_name' => self::text('payer_name'),
            ]);

            return;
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
