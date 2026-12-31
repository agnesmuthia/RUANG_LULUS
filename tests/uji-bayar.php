<?php

/**
 * Pengujian pesanan dan pembayaran. Jalankan HANYA di situs uji:
 *
 *     wp eval-file tests/uji-bayar.php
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
use RuangLulus\Core\Payments\Midtrans;
use RuangLulus\Core\Payments\OrderError;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Payments\PaymentMethod;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Plans\PlanRepository;
use RuangLulus\Core\Support\Time;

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
$utbk = (int) get_terms(['taxonomy' => CategoryTaxonomy::NAME, 'hide_empty' => false, 'exclude' => [$cpns], 'fields' => 'ids', 'childless' => true])[0];
$oldSettings = get_option('rl_payments');
$terms = get_post(Pages::id('syarat-layanan'));
$examId = ExamRepository::save([
    'term_id' => $cpns, 'slug' => 'uji-bayar', 'title' => 'Uji bayar', 'description' => '', 'duration_minutes' => 10, 'packet' => 'uji-bayar',
    'min_tier' => Tier::Premium->value, 'free_questions' => 0, 'shuffle_questions' => 1, 'shuffle_options' => 1, 'reference_year' => null, 'source_id' => null,
    'status' => 'published', 'starts_at' => null, 'ends_at' => null,
], [['term_id' => $cpns, 'question_count' => 1, 'passing_score' => null]]);
$plans = array_column(array_map(static fn ($plan): array => ['key' => "{$plan->tier->name}-{$plan->days}", 'plan' => $plan], PlanRepository::all()), 'plan', 'key');
[$monthly, $yearly, $pro] = [$plans['Premium-30'], $plans['Premium-365'], $plans['Pro-30']];
$user = $student();
$other = $student();
$buy = static fn (int $userId, $plan, ?int $termId = null, bool $agrees = false): object => Checkout::place($userId, $plan->id, $termId ?? $cpns, PaymentMethod::Bank, $agrees);
$input = ['bank_name' => 'BNI', 'bank_number' => '0000-0000-00', 'bank_holder' => 'Rekening Uji', 'enabled' => 1];

WP_CLI::log('Pembukaan');
delete_option('rl_payments');
$check('bawaannya tertutup', ! PaymentSettings::isOpen() && $rejects(static fn () => $buy($user, $monthly), 'belum dibuka'));
wp_update_post(['ID' => $terms->ID, 'post_status' => 'publish', 'post_content' => 'Saat ini semua layanan gratis.']);
PaymentSettings::save($input, null);
$check('tetap tertutup sebelum Syarat Layanan diganti', ! PaymentSettings::isOpen() && count(PaymentSettings::missing()) === 1);
wp_update_post(['ID' => $terms->ID, 'post_content' => 'Ketentuan pembayaran uji.']);
PaymentSettings::save(['bank_number' => ''] + $input, null);
$check('tetap tertutup tanpa cara bayar', ! PaymentSettings::isOpen() && PaymentSettings::methods() === []);
PaymentSettings::save($input, null);
$check('terbuka setelah semuanya lengkap', PaymentSettings::isOpen() && PaymentSettings::all()['bank_number'] === '0000000000');

WP_CLI::log('Pesanan');
$check('pilihan durasi hanya 1 bulan dan 12 bulan', array_map(static fn (Tier $tier): array => array_map(static fn ($plan): string => $plan->duration(), PlanRepository::shown($tier)), [Tier::Premium, Tier::Pro]) === [['1 bulan', '12 bulan'], ['1 bulan', '12 bulan']]);
$order = $buy($user, $monthly);
$check('harga dari database ditambah kode unik', (int) $order->price === $monthly->due() && (int) $order->amount - $monthly->due() >= 1 && (int) $order->amount - $monthly->due() <= 999);
$check('ujian tanpa paket member ditolak', $rejects(static fn () => $buy($user, $monthly, $utbk), 'Pilih ujian'));
$check('cara bayar yang belum diisi ditolak', $rejects(static fn () => Checkout::place($user, $monthly->id, $cpns, PaymentMethod::Qris, false), 'cara bayar'));
$check('pesanan orang lain tidak bisa dibuka', OrderRepository::findOwned($order->code, $other) === null && OrderRepository::findOwned($order->code, 0) === null);
$second = $buy($user, $yearly);
$check('pesanan baru menggantikan yang belum dibayar', OrderRepository::find((int) $order->id)->status === 'cancelled' && OrderRepository::openFor($user)->id === $second->id);
$check('dua pembeli mendapat jumlah berbeda', $buy($other, $yearly)->amount !== $second->amount);
update_user_meta($other, 'rl_birth_date', gmdate('Y-m-d', strtotime('-16 years')));
$check('di bawah 18 tahun perlu izin orang tua', $rejects(static fn () => $buy($other, $monthly), 'izin') && $buy($other, $monthly, agrees: true)->status === 'pending');

WP_CLI::log('Konfirmasi');
Checkout::claim($second, 'Pembeli Uji');
$second = OrderRepository::find((int) $second->id);
$check('kabar sudah membayar tidak membuka paket', $second->status === 'claimed' && MembershipAccess::tierFor($user, $cpns) === Tier::Free);
$check('pengelola dikabari', array_any($mails, static fn (string $subject): bool => str_contains($subject, $second->code)));
$check('tidak bisa memesan selagi diperiksa', $rejects(static fn () => $buy($user, $monthly), 'masih diperiksa'));
$check('ditolak lalu bisa mengabari lagi', Checkout::reject((int) $second->id, 'Jumlah berbeda') && MembershipAccess::tierFor($user, $cpns) === Tier::Free);
Checkout::claim(OrderRepository::find((int) $second->id), 'Pembeli Uji');
$check('diterima: paket aktif 365 hari', Checkout::approve((int) $second->id) && MembershipAccess::tierFor($user, $cpns) === Tier::Premium && Entitlements::daysLeft(Entitlements::activeFor($user)[0]) === 365);
$check('ditekan dua kali hanya memberi satu paket', ! Checkout::approve((int) $second->id) && count(Entitlements::forUser($user)) === 1);
$check('Premium tidak membuka paket Pro atau ujian lain', ! MembershipAccess::can($user, $cpns, Tier::Pro) && MembershipAccess::tierFor($user, $utbk) === Tier::Free);
$renewal = $buy($user, $monthly);
Checkout::approve((int) $renewal->id);
$check('perpanjangan menambah hari di belakang', Entitlements::daysLeft(Entitlements::activeFor($user)[0]) === 395);
Checkout::approve((int) $buy($user, $pro)->id);
$check('Pro membuka semua ujian', MembershipAccess::can($user, $utbk, Tier::Pro));
$check('Premium ditolak selagi Pro aktif', $rejects(static fn () => $buy($user, $monthly), 'sudah mencakup'));
$wpdb->query($wpdb->prepare('UPDATE %i SET ends_at = %s WHERE user_id = %d', Table::Entitlements->name(), Time::now('-1 minute'), $user));
$check('habis masanya: kembali ke Gratis', MembershipAccess::tierFor($user, $cpns) === Tier::Free && $buy($user, $monthly)->status === 'pending');
$role = apply_filters('get_role_list', [Roles::STUDENT => 'Member'], get_userdata($user));
Entitlements::grant($user, Tier::Pro, 0, 5, 'uji');
$check('sebutan akun mengikuti paket', $role === [Roles::STUDENT => 'Gratis'] && apply_filters('get_role_list', [Roles::STUDENT => 'Member'], get_userdata($user)) === [Roles::STUDENT => 'Pro']);

WP_CLI::log('Midtrans (jawaban tiruan)');
$answers = ['transaction_status' => 'pending'];
$asked = [];
$fake = static function (mixed $pre, array $args, string $url) use (&$answers, &$asked): array {
    $asked[] = $url;
    $body = str_contains($url, '/snap/')
        ? ['token' => 'uji', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/uji']
        : $answers;

    return ['headers' => [], 'body' => wp_json_encode($body), 'response' => ['code' => str_contains($url, '/snap/') ? 201 : 200, 'message' => ''], 'cookies' => [], 'filename' => null];
};
add_filter('pre_http_request', $fake, 10, 3);
$tester = $student();
$testerEmail = get_userdata($tester)->user_email;
$sandbox = ['midtrans_key' => 'SB-Mid-server-uji', 'testers' => strtoupper($testerEmail), 'enabled' => 1] + $input;
PaymentSettings::save($sandbox, null);
wp_set_current_user($user);
$check('mode uji tidak terlihat oleh akun biasa', ! in_array(PaymentMethod::Midtrans, PaymentSettings::methods(), true));
PaymentSettings::save(['enabled' => 0] + $sandbox, null);
$check('selagi tertutup akun biasa tidak bisa memesan', ! PaymentSettings::canOrder());
wp_set_current_user($tester);
$check('akun penguji bisa mencoba selagi tertutup', PaymentSettings::canOrder() && PaymentSettings::methods()[0] === PaymentMethod::Midtrans);
$check('kunci lama tetap dipakai bila isiannya kosong', (static function () use ($sandbox): bool {
    PaymentSettings::save(['midtrans_key' => ''] + $sandbox, null);

    return PaymentSettings::all()['midtrans_key'] === 'SB-Mid-server-uji';
})());
$online = Checkout::place($tester, $monthly->id, $cpns, PaymentMethod::Midtrans, false);
$check('tanpa kode unik, halaman bayar tersimpan', (int) $online->amount === $monthly->due() && Midtrans::isPayPage($online->pay_url) && str_contains($asked[0], 'app.sandbox.midtrans.com'));
$check('alamat di luar Midtrans ditolak', ! Midtrans::isPayPage('https://midtrans.com.contoh.id/x') && ! Midtrans::isPayPage('http://app.midtrans.com/x'));
$check('pesanan otomatis tidak memakai tombol sudah bayar', $rejects(static fn () => Checkout::claim($online, 'Pembeli Uji')));
$notify = static function (string $signature) use ($online): int {
    $request = new WP_REST_Request('POST', '/ruang-lulus/v1/midtrans');
    $request->set_body_params(['order_id' => $online->code, 'status_code' => '200', 'gross_amount' => "{$online->amount}.00", 'signature_key' => $signature, 'transaction_status' => 'settlement']);

    return rest_do_request($request)->get_status();
};
$signed = hash('sha512', "{$online->code}200{$online->amount}.00SB-Mid-server-uji");
$check('kabar bertanda tangan palsu ditolak', $notify('palsu') === 403);
$check('kabar saja tidak cukup: status di Midtrans masih menunggu', $notify($signed) === 200 && MembershipAccess::tierFor($tester, $cpns) === Tier::Free);
$answers = ['transaction_status' => 'settlement', 'order_id' => $online->code, 'gross_amount' => '1.00'];
$check('jumlah yang berbeda tidak membuka paket', $notify($signed) === 200 && MembershipAccess::tierFor($tester, $cpns) === Tier::Free);
$answers['gross_amount'] = "{$online->amount}.00";
$check('lunas menurut Midtrans: paket aktif', $notify($signed) === 200 && MembershipAccess::tierFor($tester, $cpns) === Tier::Premium);
$check('kabar dua kali hanya memberi satu paket', $notify($signed) === 200 && count(Entitlements::forUser($tester)) === 1);
remove_filter('pre_http_request', $fake, 10);
$denied = static fn (): array => ['headers' => [], 'body' => '{"error_messages":["Access denied"]}', 'response' => ['code' => 401, 'message' => ''], 'cookies' => [], 'filename' => null];
add_filter('pre_http_request', $denied);
wp_set_current_user($tester);
$check('penguji melihat alasan penolakan Midtrans', $rejects(static fn () => Checkout::place($tester, $pro->id, 0, PaymentMethod::Midtrans, false), 'Server Key'));
$check('cek kunci melaporkan kunci yang ditolak', str_contains(Midtrans::problem(), '401'));
remove_filter('pre_http_request', $denied);
wp_set_current_user(0);
wp_delete_user($tester);

WP_CLI::log('Membersihkan');
wp_delete_user($user);
$paid = OrderRepository::find((int) $second->id);
$check('hapus akun: catatan uang tetap ada tanpa nama', (int) $paid->user_id === 0 && $paid->payer_name === '' && ! Checkout::approve((int) $renewal->id));
wp_delete_user($other);
$wpdb->query($wpdb->prepare('DELETE FROM %i WHERE user_id = 0', Table::Orders->name()));
$wpdb->delete(Table::Exams->name(), ['id' => $examId]);
$wpdb->delete(Table::ExamSections->name(), ['exam_id' => $examId]);
wp_update_post(['ID' => $terms->ID, 'post_status' => $terms->post_status, 'post_content' => wp_slash($terms->post_content)]);
$oldSettings === false ? delete_option('rl_payments') : update_option('rl_payments', $oldSettings, false);

$failures === 0 ? WP_CLI::success('Semua pengujian lulus.') : WP_CLI::error("{$failures} pengujian gagal.");
