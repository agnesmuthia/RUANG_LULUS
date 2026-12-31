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
use RuangLulus\Core\Marketing\Attribution;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Plans\PlanRepository;
use RuangLulus\Core\Store\Ebook;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Store\Library;
use RuangLulus\Core\Store\Pricing;
use RuangLulus\Core\Store\PrivateFiles;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\RateLimiter;
use RuangLulus\Core\Support\Settings;
use RuangLulus\Core\Support\Time;
use RuangLulus\Core\Vouchers\Vouchers;

/** Aturan pemesanan. Paket hanya aktif lewat approve(): setelah pengelola melihat uangnya masuk, atau Midtrans memastikannya. */
final class Checkout
{
    private const int HIGHEST_UNIQUE = 999;

    /** Dengan kategori, ujian yang sedang dilihat pengunjung sudah terpilih di halaman langganan. */
    public static function url(?Tier $tier = null, int $termId = 0): string
    {
        return add_query_arg(array_filter([
            'paket' => $tier === null ? null : strtolower($tier->name),
            // Ikut dibawa di halaman Pro, supaya tidak hilang saat pembeli kembali ke Premium.
            'ujian' => $termId > 0 ? Catalog::examOf($termId)?->id : null,
        ]), Pages::url('langganan'));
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

    /** Alamat pemesanan satu e-book. */
    public static function ebookUrl(Ebook $ebook): string
    {
        return add_query_arg('ebook', $ebook->slug, Pages::url('langganan'));
    }

    /** Harga selalu dibaca ulang dari database, tidak pernah dari formulir. */
    public static function place(int $userId, int $planId, int $termId, ?PaymentMethod $method, bool $guardianAgrees, string $voucher = ''): object
    {
        PaymentSettings::canOrder() || throw new OrderError('Pembelian belum dibuka.');

        $plan = array_find(PlanRepository::all(), static fn (Plan $plan): bool => $plan->id === $planId && $plan->isActive)
            ?? throw new OrderError('Pilih durasi langganan.');
        $exams = self::exams();
        $exams !== [] || throw new OrderError('Paket soal member belum terbit.');
        $termId = $plan->tier->coversAllExams() ? 0 : $termId;

        if (! $plan->tier->coversAllExams()) {
            in_array($termId, array_column($exams, 'id'), true) || throw new OrderError('Pilih ujian yang ingin kamu siapkan.');
        }

        if ($termId !== 0 && MembershipAccess::tierFor($userId, $termId)->value > $plan->tier->value) {
            throw new OrderError('Paket Pro milikmu sudah mencakup ujian ini.');
        }

        return self::create($userId, $plan->due(), $plan->tier, $method, $guardianAgrees, $voucher, [
            'plan_id' => $plan->id,
            'tier' => $plan->tier->value,
            'term_id' => $termId,
            'days' => $plan->days,
        ]);
    }

    public static function placeEbook(int $userId, int $ebookId, ?PaymentMethod $method, bool $guardianAgrees, string $voucher = ''): object
    {
        PaymentSettings::canOrder() || throw new OrderError('Pembelian belum dibuka.');

        $ebook = EbookRepository::find($ebookId);

        if ($ebook === null || ! $ebook->isPublished || $ebook->isFree() || $ebook->lynkUrl !== '' || PrivateFiles::path($ebook->file) === null) {
            throw new OrderError('E-book ini sedang tidak dijual.');
        }

        if (Library::canDownload($userId, $ebook)) {
            throw new OrderError('E-book ini sudah ada di akunmu.');
        }

        return self::create($userId, Pricing::dueFor($userId, $ebook), null, $method, $guardianAgrees, $voucher, [
            'plan_id' => 0,
            'tier' => 0,
            'term_id' => 0,
            'days' => 0,
            'ebook_id' => $ebook->id,
        ]);
    }

    /**
     * @param Tier|null $tier Null berarti e-book.
     * @param array<string, int> $item
     */
    private static function create(int $userId, int $price, ?Tier $tier, ?PaymentMethod $method, bool $guardianAgrees, string $code, array $item): object
    {
        if ($method === null || ! in_array($method, PaymentSettings::methods(), true)) {
            throw new OrderError('Pilih cara bayar.');
        }

        if (self::needsGuardian($userId) && ! $guardianAgrees) {
            throw new OrderError('Kamu perlu izin orang tua atau wali untuk pembelian ini.');
        }

        if (OrderRepository::openFor($userId)?->status === OrderStatus::Claimed->value) {
            throw new OrderError('Pembayaranmu yang sebelumnya masih diperiksa. Tunggu hasilnya sebelum memesan lagi.');
        }

        if (RateLimiter::hit("pesan:{$userId}", HOUR_IN_SECONDS) > 20) {
            throw new OrderError('Terlalu banyak pesanan. Coba lagi satu jam lagi.');
        }

        // Kuota voucher diperiksa di dalam antrean yang sama, jadi dua orang tidak bisa memakai sisa terakhirnya bersamaan.
        $order = self::locked(static function () use ($userId, $price, $tier, $method, $code, $item): object {
            $voucher = $code === '' ? null : Vouchers::check($code, $userId, $tier);
            $discount = $voucher === null ? 0 : Vouchers::discount($voucher, $price);
            OrderRepository::cancelUnpaid($userId);

            return OrderRepository::find(OrderRepository::create([
                'code' => 'RL' . strtoupper(bin2hex(random_bytes(4))),
                'user_id' => $userId,
                ...$item,
                'voucher_id' => (int) ($voucher->id ?? 0),
                'campaign_id' => Attribution::campaignFor($userId),
                'price' => $price,
                'discount' => $discount,
                // Kode unik hanya untuk transfer yang dicocokkan dengan mata; Midtrans mengenali nomor pesanannya.
                'amount' => $price - $discount + ($method === PaymentMethod::Midtrans ? 0 : self::uniqueNumber($price - $discount)),
                'method' => $method->value,
            ])) ?? throw new OrderError('Pesanan belum tersimpan. Coba lagi.');
        });

        if ($method !== PaymentMethod::Midtrans) {
            return $order;
        }

        // Di luar antrean, supaya jaringan yang lambat tidak menahan pembeli lain.
        try {
            Midtrans::start($order);
        } catch (OrderError $error) {
            OrderRepository::cancelUnpaid($userId);

            throw $error;
        }

        return OrderRepository::find((int) $order->id) ?? $order;
    }

    /** Kabar dari pemesan. Ini belum membuka paket apa pun. */
    public static function claim(object $order, string $payerName): void
    {
        $status = OrderStatus::from($order->status);

        if (! $status->canBeClaimed() || $order->method === PaymentMethod::Midtrans->value) {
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
            $isMoved && self::deliver($order, $user->ID);
            $wpdb->query($isMoved ? 'COMMIT' : 'ROLLBACK');
        } catch (\Throwable $error) {
            $wpdb->query('ROLLBACK');

            throw $error;
        }

        if (! $isMoved) {
            return false;
        }

        AuditLog::record('payment_approved', 'order', $orderId, "{$order->code}, " . Plan::rupiah((int) $order->amount));
        (int) $order->ebook_id > 0
            ? Mailer::ebookReady($user, OrderRepository::title($order), $order->code)
            : Mailer::paymentApproved($user, OrderRepository::title($order), $order->code);

        return true;
    }

    private static function deliver(object $order, int $userId): void
    {
        $origin = "pesanan {$order->code}";

        if ((int) $order->ebook_id > 0) {
            Library::give($userId, (int) $order->ebook_id, $origin);
        } elseif (Entitlements::extend($userId, Tier::from((int) $order->tier), (int) $order->term_id, (int) $order->days, $origin, (int) $order->plan_id) === 0) {
            throw new \RuntimeException("Akses untuk {$origin} tidak tersimpan.");
        }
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
