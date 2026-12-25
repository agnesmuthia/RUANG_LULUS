<?php

declare(strict_types=1);

namespace RuangLulus\Core\Payments;

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\Mailer;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\Category;
use RuangLulus\Core\Contact\ContactForm;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Plans\PlanRepository;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\RateLimiter;
use RuangLulus\Core\Support\Settings;
use RuangLulus\Core\Support\Time;

/** Aturan pemesanan. Paket hanya aktif lewat approve(), setelah pengelola melihat uangnya masuk. */
final class Checkout
{
    private const int HIGHEST_UNIQUE = 999;

    public static function url(?Tier $tier = null): string
    {
        return $tier === null ? Pages::url('langganan') : add_query_arg('paket', strtolower($tier->name), Pages::url('langganan'));
    }

    public static function orderUrl(object $order): string
    {
        return add_query_arg('pesanan', $order->code, Pages::url('langganan'));
    }

    /** @return list<Category> Ujian yang paket membernya sudah terbit. Ujian tanpa isi tidak dijual. */
    public static function exams(): array
    {
        $exams = [];

        foreach (ExamRepository::open() as $exam) {
            if ((int) $exam->min_tier === Tier::Premium->value || (int) $exam->free_questions > 0) {
                $category = Catalog::examOf((int) $exam->term_id);
                $category === null || $exams[$category->id] = $category;
            }
        }

        return array_values($exams);
    }

    /** Pembeli di bawah 18 tahun perlu izin orang tua. Akun tim tidak punya tanggal lahir. */
    public static function needsGuardian(int $userId): bool
    {
        $age = Registration::age((string) get_user_meta($userId, 'rl_birth_date', true));

        return $age !== null && $age < Settings::ADULT_AGE;
    }

    /** Harga selalu dibaca ulang dari database, tidak pernah dari formulir. */
    public static function place(int $userId, int $planId, int $termId, ?PaymentMethod $method, bool $guardianAgrees): object
    {
        PaymentSettings::canOrder() || throw new OrderError('Pembelian belum dibuka.');

        $plan = array_find(PlanRepository::all(), static fn (Plan $plan): bool => $plan->id === $planId && $plan->isActive)
            ?? throw new OrderError('Pilih durasi langganan.');
        $exams = self::exams();
        $exams !== [] || throw new OrderError('Paket soal member belum terbit.');
        $termId = $plan->tier->coversAllExams() ? 0 : $termId;

        if ($termId !== 0 || ! $plan->tier->coversAllExams()) {
            in_array($termId, array_column($exams, 'id'), true) || throw new OrderError('Pilih ujian yang ingin kamu siapkan.');
        }

        if ($method === null || ! in_array($method, PaymentSettings::methods(), true)) {
            throw new OrderError('Pilih cara bayar.');
        }

        if (self::needsGuardian($userId) && ! $guardianAgrees) {
            throw new OrderError('Kamu perlu izin orang tua atau wali untuk membeli paket.');
        }

        if ($termId !== 0 && MembershipAccess::tierFor($userId, $termId)->value > $plan->tier->value) {
            throw new OrderError('Paket Pro milikmu sudah mencakup ujian ini.');
        }

        if (OrderRepository::openFor($userId)?->status === OrderStatus::Claimed->value) {
            throw new OrderError('Pembayaranmu yang sebelumnya masih diperiksa. Tunggu hasilnya sebelum memesan lagi.');
        }

        if (RateLimiter::hit("pesan:{$userId}", HOUR_IN_SECONDS) > 20) {
            throw new OrderError('Terlalu banyak pesanan. Coba lagi satu jam lagi.');
        }

        return self::locked(static function () use ($userId, $plan, $termId, $method): object {
            OrderRepository::cancelUnpaid($userId);
            $unique = self::uniqueNumber($plan->due());

            return OrderRepository::find(OrderRepository::create([
                'code' => 'RL' . strtoupper(bin2hex(random_bytes(4))),
                'user_id' => $userId,
                'plan_id' => $plan->id,
                'tier' => $plan->tier->value,
                'term_id' => $termId,
                'days' => $plan->days,
                'price' => $plan->due(),
                'amount' => $plan->due() + $unique,
                'method' => $method->value,
            ])) ?? throw new OrderError('Pesanan belum tersimpan. Coba lagi.');
        });
    }

    /** Kabar dari pemesan. Ini belum membuka paket apa pun. */
    public static function claim(object $order, string $payerName): void
    {
        $status = OrderStatus::from($order->status);

        if (! $status->canBeClaimed()) {
            throw new OrderError('Pesanan ini tidak bisa dikonfirmasi lagi.');
        }

        if (mb_strlen($payerName) < 2 || mb_strlen($payerName) > 80) {
            throw new OrderError('Tulis nama pemilik rekening atau akun yang dipakai membayar.');
        }

        if (RateLimiter::hit("bayar:{$order->user_id}", DAY_IN_SECONDS) > 10) {
            throw new OrderError('Terlalu banyak konfirmasi hari ini. Hubungi kami lewat halaman Hubungi kami.');
        }

        if (OrderRepository::move((int) $order->id, [$status], OrderStatus::Claimed, ['payer_name' => $payerName, 'claimed_at' => Time::now()])) {
            wp_mail(
                ContactForm::recipient(),
                "Periksa pembayaran {$order->code} | RUANG LULUS",
                "Ada pembayaran yang perlu diperiksa.\n\nPesanan: {$order->code}\nJumlah: " . Plan::rupiah((int) $order->amount)
                    . "\nCara bayar: " . PaymentMethod::from($order->method)->label() . "\nNama pengirim: {$payerName}\n\n"
                    . 'Cocokkan dengan mutasi rekeningmu, lalu terima atau tolak di: ' . admin_url('admin.php?page=rl-pembayaran'),
            );
        }
    }

    /** Uang sudah terlihat masuk. Aman ditekan dua kali: paketnya hanya diberikan sekali. */
    public static function approve(int $orderId): bool
    {
        global $wpdb;

        $order = OrderRepository::find($orderId);
        $user = $order === null ? false : get_userdata((int) $order->user_id);

        if ($user === false) {
            return false;
        }

        $wpdb->query('START TRANSACTION');

        try {
            $isMoved = OrderRepository::move(
                $orderId,
                array_values(array_filter(OrderStatus::cases(), static fn (OrderStatus $status): bool => $status !== OrderStatus::Paid)),
                OrderStatus::Paid,
                ['decided_at' => Time::now(), 'decided_by' => get_current_user_id()],
            );
            $grantId = $isMoved ? Entitlements::extend($user->ID, Tier::from((int) $order->tier), (int) $order->term_id, (int) $order->days, "pesanan {$order->code}", (int) $order->plan_id) : 0;
            $wpdb->query($grantId > 0 ? 'COMMIT' : 'ROLLBACK');
        } catch (\Throwable $error) {
            $wpdb->query('ROLLBACK');

            throw $error;
        }

        if ($grantId === 0) {
            return false;
        }

        AuditLog::record('payment_approved', 'order', $orderId, "{$order->code}, " . Plan::rupiah((int) $order->amount));
        Mailer::paymentApproved($user, Entitlements::packageName($order), $order->code);

        return true;
    }

    public static function reject(int $orderId, string $note): bool
    {
        $order = OrderRepository::find($orderId);

        if ($order === null || ! OrderRepository::move($orderId, [OrderStatus::Claimed], OrderStatus::Rejected, [
            'decided_at' => Time::now(), 'decided_by' => get_current_user_id(), 'note' => mb_substr($note, 0, 255),
        ])) {
            return false;
        }

        AuditLog::record('payment_rejected', 'order', $orderId, $order->code);
        $user = get_userdata((int) $order->user_id);
        $user === false || Mailer::paymentRejected($user, $order->code, $note, self::orderUrl($order));

        return true;
    }

    /** Angka kecil yang ditambahkan ke harga, supaya dua transfer dengan paket yang sama bisa dibedakan. */
    private static function uniqueNumber(int $price): int
    {
        $free = array_diff(range($price + 1, $price + self::HIGHEST_UNIQUE), OrderRepository::usedAmounts());

        return $free === [] ? throw new OrderError('Pesanan sedang penuh. Coba lagi besok.') : $free[array_rand($free)] - $price;
    }

    /** Pesanan dibuat satu per satu supaya dua orang tidak mendapat jumlah bayar yang sama. */
    private static function locked(callable $task): object
    {
        global $wpdb;

        $name = substr(hash('sha256', DB_NAME . $wpdb->prefix . 'rl-order'), 0, 60);

        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $name)) !== 1) {
            throw new OrderError('Sedang ramai. Coba lagi sebentar.');
        }

        try {
            return $task();
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
    }
}
