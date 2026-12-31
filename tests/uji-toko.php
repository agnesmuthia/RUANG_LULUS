<?php

/**
 * Pengujian toko e-book dan voucher. Jalankan HANYA di situs uji:
 *
 *     wp eval-file tests/uji-toko.php
 */

use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\OrderError;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Payments\PaymentMethod;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Plans\PlanRepository;
use RuangLulus\Core\Store\Ebook;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Store\EbookType;
use RuangLulus\Core\Store\Library;
use RuangLulus\Core\Store\Offer;
use RuangLulus\Core\Store\Pricing;
use RuangLulus\Core\Store\PrivateFiles;
use RuangLulus\Core\Support\Time;
use RuangLulus\Core\Vouchers\Vouchers;

if (wp_get_environment_type() === 'production' && getenv('RL_UJI') !== 'ya') {
    WP_CLI::error('Situs ini bertipe production. Jalankan di situs uji, atau set RL_UJI=ya bila ini memang situs uji.');
}

global $wpdb;

$failures = 0;
$check = static function (string $label, bool $passed) use (&$failures): void {
    $failures += $passed ? 0 : 1;
    WP_CLI::log(($passed ? '  lulus  ' : '  GAGAL  ') . $label);
};
$rejects = static function (callable $task, string $message = ''): bool {
    try {
        $task();
    } catch (OrderError $error) {
        return $message === '' || str_contains($error->getMessage(), $message);
    }

    return false;
};
$student = static fn (): int => wp_insert_user([
    'user_login' => 'uji-' . wp_generate_password(8, false), 'user_pass' => wp_generate_password(), 'role' => Roles::STUDENT,
    'user_email' => wp_generate_password(8, false) . '@example.com',
]);
$mails = [];
add_filter('pre_wp_mail', static function (mixed $sent, array $mail) use (&$mails): bool {
    $mails[] = $mail['subject'];

    return true;
}, 10, 2);

$cpns = (int) get_term_by('slug', 'cpns', CategoryTaxonomy::NAME)->term_id;
$oldSettings = get_option('rl_payments');
$terms = get_post(Pages::id('syarat-layanan'));
$examId = ExamRepository::save([
    'term_id' => $cpns, 'slug' => 'uji-bayar', 'title' => 'Uji bayar', 'description' => '', 'duration_minutes' => 10, 'packet' => 'uji-bayar',
    'min_tier' => Tier::Premium->value, 'free_questions' => 0, 'shuffle_questions' => 1, 'shuffle_options' => 1, 'reference_year' => null, 'source_id' => null,
    'status' => 'published', 'starts_at' => null, 'ends_at' => null,
], [['term_id' => $cpns, 'question_count' => 1, 'passing_score' => null]]);
$plans = array_column(array_map(static fn ($plan): array => ['key' => "{$plan->tier->name}-{$plan->days}", 'plan' => $plan], PlanRepository::all()), 'plan', 'key');
wp_update_post(['ID' => $terms->ID, 'post_status' => 'publish', 'post_content' => 'Ketentuan pembayaran uji.']);
add_filter('pre_http_request', static fn (): array => ['headers' => [], 'body' => '{"redirect_url":"https://app.midtrans.com/snap/v4/redirection/uji"}', 'response' => ['code' => 200, 'message' => ''], 'cookies' => [], 'filename' => null]);
PaymentSettings::save(['midtrans_key' => 'Mid-server-uji', 'midtrans_live' => 1, 'enabled' => 1]);
$file = bin2hex(random_bytes(16)) . '.pdf';
file_put_contents(PrivateFiles::folder() . "/{$file}", '%PDF-1.4 uji');
$make = static function (array $meta, string $status = 'publish') use ($file, $cpns): Ebook {
    $id = wp_insert_post(['post_type' => EbookType::NAME, 'post_title' => 'E-book uji ' . wp_generate_password(5, false), 'post_status' => $status]);
    wp_set_object_terms($id, [$cpns], CategoryTaxonomy::NAME);
    update_post_meta($id, Ebook::META, [...Ebook::DEFAULTS, 'file' => $file, 'file_name' => 'uji.pdf', ...$meta]);

    return EbookRepository::find($id);
};
$book = $make(['price' => 40_000, 'sale_price' => 30_000]);
$free = $make(['price' => 0]);
$lynk = $make(['price' => 20_000, 'lynk_url' => 'https://lynk.id/uji/buku', 'file' => '']);
$proBook = $make(['price' => 25_000, 'pro_free' => 1]);
$draft = $make(['price' => 10_000], 'draft');
[$user, $other] = [$student(), $student()];
$buy = static fn (int $userId, Ebook $ebook, string $voucher = ''): object => Checkout::placeEbook($userId, $ebook->id, PaymentMethod::Midtrans, false, $voucher);
$voucher = static fn (string $code, array $data = []): int => Vouchers::save(['code' => $code, 'kind' => 'percent', 'value' => 20, 'scope' => 'all', 'quota' => 0, 'starts_at' => null, 'ends_at' => null, 'is_active' => 1, ...$data]);
$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE code LIKE 'UJI%%'", Table::Vouchers->name()));

WP_CLI::log('Toko');
$check('folder file berada di luar situs', ! PrivateFiles::isInsideSite());
$check('nama file di luar pola ditolak', PrivateFiles::path('../wp-config.php') === null && PrivateFiles::path(str_repeat('a', 32) . '.pdf') === null);
$check('harga diskon dan e-book gratis', $book->due() === 30_000 && $free->isFree() && $free->priceLabel() === 'Gratis');
$check('tombol sesuai keadaan', Offer::for($book, $user)->label === 'Beli e-book' && Offer::for($lynk, $user)->isExternal && Offer::for($free, 0)->label === 'Unduh e-book' && Offer::for($free, $user)->label === 'Unduh e-book');
$check('belum membeli, belum boleh mengunduh', ! Library::canDownload($user, $book) && Library::canDownload(0, $free) && Library::canDownload($user, $free) && ! Library::canDownload(0, $draft));
$check('draf, gratis, dan Lynk.id tidak bisa dipesan', array_all([$draft, $free, $lynk], static fn (Ebook $ebook): bool => $rejects(static fn () => $buy($user, $ebook), 'tidak dijual')));

WP_CLI::log('Pembelian e-book');
$order = $buy($user, $book);
$check('harga dari database', (int) $order->price === 30_000 && (int) $order->ebook_id === $book->id && (int) $order->amount === 30_000);
$check('kabar sudah membayar belum memberi e-book', ! Library::canDownload($user, $book));
$check('diterima: e-book ada di akun, sekali saja', Checkout::approve((int) $order->id) && ! Checkout::approve((int) $order->id) && Library::canDownload($user, $book) && count(Library::ownedBy($user)) === 1);
$check('membeli e-book tidak membuka paket', MembershipAccess::displayTier($user) === Tier::Free && Entitlements::forUser($user) === []);
$check('orang lain tetap tidak boleh', ! Library::canDownload($other, $book));
$check('pembeli dikabari dengan judulnya', array_any($mails, static fn (string $subject): bool => str_contains($subject, $book->title . ' siap diunduh')));
$check('yang sudah dimiliki tidak bisa dibeli lagi', $rejects(static fn () => $buy($user, $book), 'sudah ada'));
wp_update_post(['ID' => $book->id, 'post_status' => 'draft']);
$check('berhenti dijual, pemilik tetap boleh mengunduh', Library::canDownload($user, EbookRepository::find($book->id)));
wp_update_post(['ID' => $book->id, 'post_status' => 'publish']);
Library::revoke($user, $book->id);
$check('dicabut lalu diberi lagi', ! Library::canDownload($user, $book) && (Library::give($user, $book->id, 'admin') ?? true) && Library::canDownload($user, $book));

WP_CLI::log('Member');
$oldDiscounts = get_option('rl_ebook_discounts');
Pricing::save(10, 25);
Entitlements::grant($other, Tier::Premium, $cpns, 30, 'uji');
$check('diskon member Premium', Pricing::dueFor($other, $book) === 27_000 && (int) $buy($other, $book)->price === 27_000);
$check('e-book Pro belum terbuka untuk Premium', ! Library::canDownload($other, $proBook));
$proAccess = Entitlements::grant($other, Tier::Pro, 0, 30, 'uji');
$check('e-book Pro terbuka selama Pro aktif', Library::canDownload($other, $proBook) && count(Library::includedWithPro($other)) === 1 && Pricing::dueFor($other, $book) === 22_500);
Entitlements::revoke($proAccess, $other);
$check('Pro berakhir, unduhannya tertutup lagi', ! Library::canDownload($other, $proBook));
Pricing::save(0, 0);

WP_CLI::log('Voucher');
$twenty = $voucher('UJI20');
$voucher('UJIMATI', ['is_active' => 0]);
$voucher('UJILAMA', ['ends_at' => Time::now('-1 minute')]);
$voucher('UJINANTI', ['starts_at' => Time::now('+1 day')]);
$voucher('UJIPRO', ['scope' => 'pro']);
$voucher('UJISATU', ['quota' => 1, 'kind' => 'amount', 'value' => 10_000]);
$voucher('UJIBESAR', ['kind' => 'amount', 'value' => 900_000]);
foreach (['SALAH' => 'tidak ditemukan', "X' OR 1" => 'tidak ditemukan', 'UJIMATI' => 'tidak ditemukan', 'UJILAMA' => 'sudah habis', 'UJINANTI' => 'belum berlaku', 'UJIPRO' => 'hanya untuk'] as $code => $reason) {
    $check("voucher {$code} ditolak", $rejects(static fn () => $buy($other, $book, $code), $reason));
}
$cheap = $buy($other, $book, 'UJI20');
$check('potongan 20 persen dari harga setelah diskon', (int) $cheap->discount === 6000 && (int) $cheap->amount === 24_000);
$check('sisa bayar paling rendah Rp1.000', (int) $buy($other, $book, 'UJIBESAR')->discount === 29_000);
$plan = Checkout::place($user, $plans['Premium-30']->id, $cpns, PaymentMethod::Midtrans, false, 'UJI20');
$check('voucher juga berlaku untuk langganan', (int) $plan->discount === intdiv($plans['Premium-30']->due() * 20, 100));
$check('voucher Pro berlaku untuk Pro', (int) Checkout::place($user, $plans['Pro-30']->id, 0, PaymentMethod::Midtrans, false, 'UJIPRO')->discount > 0);
$buy($other, $book, 'UJISATU');
$check('memesan ulang dengan voucher yang sama tetap boleh', (int) $buy($other, $book, 'UJISATU')->discount === 10_000);
$check('kuota habis untuk orang berikutnya, pesanan lamanya tidak hilang', $rejects(static fn () => Checkout::place($user, $plans['Premium-30']->id, $cpns, PaymentMethod::Midtrans, false, 'UJISATU'), 'Kuota') && OrderRepository::openFor($user) !== null);
Checkout::approve((int) OrderRepository::openFor($other)->id);
$check('satu akun hanya sekali memakai voucher', $rejects(static fn () => $buy($other, $proBook, 'UJISATU'), 'pernah kamu pakai'));
$check('pemakaian voucher terhitung sekali', Vouchers::used((int) Vouchers::findByCode('UJISATU')->id) === 1);

WP_CLI::log('Membersihkan');
wp_delete_user($user);
wp_delete_user($other);
$check('hapus akun: rak bukunya ikut terhapus', (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE user_id IN (%d, %d)', Table::Library->name(), $user, $other)) === 0);
array_map(static fn (Ebook $ebook) => wp_delete_post($ebook->id, true), [$book, $free, $lynk, $proBook, $draft]);
PrivateFiles::delete($file);
$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE code LIKE 'UJI%%'", Table::Vouchers->name()));
$wpdb->query($wpdb->prepare('DELETE FROM %i WHERE user_id = 0', Table::Orders->name()));
$wpdb->delete(Table::Exams->name(), ['id' => $examId]);
$wpdb->delete(Table::ExamSections->name(), ['exam_id' => $examId]);
wp_update_post(['ID' => $terms->ID, 'post_status' => $terms->post_status, 'post_content' => wp_slash($terms->post_content)]);
$oldSettings === false ? delete_option('rl_payments') : update_option('rl_payments', $oldSettings, false);
$oldDiscounts === false ? delete_option('rl_ebook_discounts') : update_option('rl_ebook_discounts', $oldDiscounts, false);

$failures === 0 ? WP_CLI::success('Semua pengujian lulus.') : WP_CLI::error("{$failures} pengujian gagal.");
