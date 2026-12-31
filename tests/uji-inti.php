<?php

/**
 * Pengujian aturan inti. Jalankan HANYA di situs uji, bukan situs asli, karena membuat dan menghapus akun:
 *
 *     wp eval-file tests/uji-inti.php
 *
 * Tanpa declare(strict_types=1) karena WP-CLI menjalankan file ini lewat eval().
 */

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Account\AccountCleanup;
use RuangLulus\Core\Account\AccountStatus;
use RuangLulus\Core\Account\ActivationToken;
use RuangLulus\Core\Account\GuardianConsents;
use RuangLulus\Core\Account\Profile;
use RuangLulus\Core\Account\Registration;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Catalog\CatalogSeeder;
use RuangLulus\Core\Catalog\CategoryStatus;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Learning\StudentStats;
use RuangLulus\Core\Sources\SourceRepository;
use RuangLulus\Core\Support\RateLimiter;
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
$yearsAgo = static fn (int $years, string $shift = ''): string
    => current_datetime()->modify("-{$years} years {$shift}")->format('Y-m-d');
$goal = rl_category('sekolah/tka-smp')->id;
$form = static fn (array $changes = []): array => $changes + [
    'full_name' => 'Siswa Uji',
    'email' => 'uji-' . wp_generate_password(8, false) . '@example.com',
    'password' => 'kalimat sandi uji',
    'birth_date' => $yearsAgo(20),
    'guardian_email' => '',
    'goal' => $goal,
    'agree' => true,
];
$emails = [];
add_filter('pre_wp_mail', static function (?bool $result, array $mail) use (&$emails): bool {
    $emails[] = $mail;

    return true;
}, 1, 2);
// Pengujian tidak boleh mengirim email sungguhan walau ada plugin SMTP.
add_filter('pre_wp_mail', '__return_true', PHP_INT_MAX);

WP_CLI::log('Kategori');
$cpns = rl_category('asn/cpns');
$tiu = rl_category('asn/cpns/tiu');
$lpdp = rl_category('scholarship/lpdp');
$check('ada sembilan ruang', count(Catalog::rooms()) === 9);
$check('URL bertingkat', str_ends_with(untrailingslashit($tiu->url), '/ruang/asn/cpns/tiu') || ! get_option('permalink_structure'));
$before = wp_count_terms(['taxonomy' => CategoryTaxonomy::NAME, 'hide_empty' => false]);
CatalogSeeder::run();
$check('seeder tidak menggandakan kategori', $before === wp_count_terms(['taxonomy' => CategoryTaxonomy::NAME, 'hide_empty' => false]));
$check('pencarian "cpns verbal" menemukan Verbal', (Catalog::search('cpns verbal')[0]->name ?? '') === 'Verbal');
update_term_meta($cpns->id, CategoryTaxonomy::META_STATUS, CategoryStatus::Hidden->value);
Catalog::forget();
$check('kategori tersembunyi ikut menyembunyikan turunannya', Catalog::find($tiu->id) === null);
update_term_meta($cpns->id, CategoryTaxonomy::META_STATUS, $cpns->status->value);
Catalog::forget();

WP_CLI::log('Validasi pendaftaran');
$check('kata sandi 5 karakter ditolak', isset(Registration::validate($form(['password' => 'abc12']))['password']));
$check('kata sandi 6 karakter diterima', Registration::validate($form(['password' => 'abc123'])) === []);
$check('data dewasa yang benar diterima', Registration::validate($form()) === []);
$check('usia 12 ditolak', isset(Registration::validate($form(['birth_date' => $yearsAgo(13, '+1 day')]))['birth_date']));
$check('tepat 13 tahun diterima dengan wali', Registration::validate($form(['birth_date' => $yearsAgo(13), 'guardian_email' => 'wali@example.com'])) === []);
$check('17 tahun tanpa wali ditolak', isset(Registration::validate($form(['birth_date' => $yearsAgo(18, '+1 day')]))['guardian_email']));
$check('tepat 18 tahun tidak perlu wali', Registration::validate($form(['birth_date' => $yearsAgo(18)])) === []);
$same = $form(['birth_date' => $yearsAgo(15)]);
$check('email wali sama dengan email anak ditolak', isset(Registration::validate(['guardian_email' => strtoupper($same['email'])] + $same)['guardian_email']));
$check('anak tanpa tujuan belajar ditolak', isset(Registration::validate($form(['birth_date' => $yearsAgo(15), 'guardian_email' => 'wali@example.com', 'goal' => 0]))['goal']));
$check('dewasa tidak perlu tujuan belajar', Registration::validate($form(['goal' => 0])) === []);
$named = static fn (string $name): bool => ! isset(Registration::validate($form(['full_name' => $name]))['full_name']);
$check('nama berisi alamat situs ditolak, nama biasa diterima', ! $named('Klik promo.com') && ! $named('http://a.b') && $named("M. Rizky Nur'aini") && $named('Siti-Aisyah S.'));
$check('tanggal mustahil ditolak', isset(Registration::validate($form(['birth_date' => '2005-02-31']))['birth_date']));
$check('tanpa persetujuan ditolak', isset(Registration::validate($form(['agree' => false]))['agree']));

WP_CLI::log('Alur akun');
$adult = $form();
Registration::register($adult);
$user = get_user_by('email', $adult['email']);
$check('akun baru belum aktif', AccountStatus::of($user->ID) === AccountStatus::PendingEmail);
$check('akun baru hanya berperan siswa', $user->roles === [Roles::STUDENT] && ! $user->has_cap('edit_posts'));
$check('login ditolak sebelum aktif', is_wp_error(wp_authenticate($adult['email'], $adult['password'])));
$token = ActivationToken::Email->issue($user->ID);
$check('token benar diterima, token salah ditolak', ActivationToken::Email->isValid($user->ID, $token) && ! ActivationToken::Email->isValid($user->ID, 'salah'));
$check('token email tidak berlaku untuk wali', ! ActivationToken::Guardian->isValid($user->ID, $token));
$check('dewasa langsung aktif setelah verifikasi', Registration::confirmEmail($user) === AccountStatus::Active);
$check('token hanya sekali pakai', ! ActivationToken::Email->isValid($user->ID, $token));
$check('login berhasil setelah aktif', wp_authenticate($adult['email'], $adult['password']) instanceof WP_User);

$child = $form(['birth_date' => $yearsAgo(15), 'guardian_email' => 'wali-uji@example.com']);
$emails = [];
Registration::register($child);
$minor = get_user_by('email', $child['email']);
$check('anak menunggu wali', AccountStatus::of($minor->ID) === AccountStatus::PendingGuardian);
$check('hanya wali yang menerima email, berisi manfaat dan tujuan belajar', array_column($emails, 'to') === ['wali-uji@example.com']
    && str_contains($emails[0]['message'], GuardianConsents::BENEFITS[0]) && str_contains($emails[0]['message'], 'persiapan TKA SMP'));
$check('anak belum bisa login', is_wp_error(wp_authenticate($child['email'], $child['password'])));
Registration::approveByGuardian($minor);
$approved = end($emails);
$check('email ke anak memuat nama pengguna tanpa kata sandi', $approved['to'] === $child['email'] && str_contains($approved['message'], "Nama pengguna (emailmu): {$child['email']}")
    && ! str_contains($approved['message'], $child['password']) && str_contains($approved['message'], wp_lostpassword_url()));
$check('anak langsung bisa masuk setelah disetujui, tanpa membuka email', wp_authenticate($child['email'], $child['password']) instanceof WP_User);
AccountStatus::PendingEmail->saveFor($minor->ID);
$check('akun setuju dari versi lama menyala saat anak masuk', wp_authenticate($child['email'], $child['password']) instanceof WP_User
    && AccountStatus::of($minor->ID) === AccountStatus::Active);
$check('bukti persetujuan tersimpan', GuardianConsents::find($minor->ID)->status === 'approved');

$rejected = $form(['birth_date' => $yearsAgo(15), 'guardian_email' => 'wali-uji@example.com']);
Registration::register($rejected);
$rejectedUser = get_user_by('email', $rejected['email']);
Registration::rejectByGuardian($rejectedUser);
$check('penolakan wali menghapus akun dan datanya', ! get_user_by('email', $rejected['email']) && GuardianConsents::find($rejectedUser->ID) === null);

$forgetful = $form(['birth_date' => $yearsAgo(15), 'guardian_email' => 'wali-uji@example.com']);
Registration::register($forgetful);
$forgotten = get_user_by('email', $forgetful['email']);
reset_password($forgotten, 'sandi baru sekali');
$check('lupa kata sandi tidak melewati persetujuan wali', AccountStatus::of($forgotten->ID) === AccountStatus::PendingGuardian);
Registration::approveByGuardian($forgotten);
reset_password($forgotten, 'sandi baru lagi');
$check('kata sandi baru lewat email mengaktifkan akun yang sudah disetujui', wp_authenticate($forgetful['email'], 'sandi baru lagi') instanceof WP_User);

$typo = $form(['birth_date' => $yearsAgo(15), 'guardian_email' => 'salah-tulis@example.com']);
Registration::register($typo);
$emails = [];
Registration::register(['guardian_email' => 'wali-uji@example.com'] + $typo);
$check('mendaftar lagi memperbaiki email wali yang salah tulis', array_column($emails, 'to') === ['wali-uji@example.com']);

$again = $form(['birth_date' => $yearsAgo(15), 'guardian_email' => 'wali-uji@example.com']);
$emails = [];
Registration::register($again);
$first = get_user_by('email', $again['email']);
Registration::register($again);
$second = get_user_by('email', $again['email']);
$tokens = array_map(static function (array $mail): string {
    preg_match('/token=([a-f0-9]{64})/', $mail['message'], $found);

    return $found[1] ?? '';
}, $emails);
$check('mendaftar ulang dengan wali yang sama tidak mematikan tautan lama', $first->ID === $second->ID && count($tokens) === 2
    && array_all($tokens, static fn (string $token): bool => ActivationToken::Guardian->isValid($first->ID, $token)));
$check('email wali punya tombol VERIFIKASI', str_contains($emails[0]['message'], '>VERIFIKASI</a>'));
$check('orang tua bisa minta kirim ulang memakai emailnya', in_array($first->ID, GuardianConsents::pendingFor('wali-uji@example.com'), true));
update_user_meta($first->ID, '_rl_token_wali', ['hash' => hash('sha256', 'tautan-versi-lama'), 'expires' => 1]);
$check('tautan versi lama yang sudah lewat 3 hari diterima lagi', ActivationToken::Guardian->isValid($first->ID, 'tautan-versi-lama'));

$hijack = $form(['password' => 'sandi milik penyerang']);
Registration::register($hijack);
Registration::register(['password' => 'sandi pemilik asli'] + $hijack);
$owner = get_user_by('email', $hijack['email']);
$check('pendaftaran ulang mengganti sandi yang belum terverifikasi', wp_check_password('sandi pemilik asli', $owner->user_pass, $owner->ID));
$emails = [];
Registration::register(['password' => 'sandi baru penyerang'] + $adult);
$check('mendaftar dengan email aktif tidak mengubah akun', wp_authenticate($adult['email'], $adult['password']) instanceof WP_User && str_contains($emails[0]['subject'], 'sudah punya akun'));

$wpdb->update($wpdb->users, ['user_registered' => Time::now('-8 days')], ['ID' => $owner->ID]);
$wpdb->update($wpdb->users, ['user_registered' => Time::now('-8 days')], ['ID' => $user->ID]);
AccountCleanup::run();
clean_user_cache($owner->ID);
$check('pendaftaran basi dihapus, akun aktif dipertahankan', ! get_userdata($owner->ID) && get_userdata($user->ID));

WP_CLI::log('Pembatas percobaan');
$key = 'uji-' . wp_generate_password(8, false);
RateLimiter::hit($key, 60);
$check('hitungan bertambah', RateLimiter::hit($key, 60) === 2);
RateLimiter::hit("{$key}-basi", 60);
$wpdb->query($wpdb->prepare('UPDATE %i SET expires_at = %s WHERE hits = 1', Table::RateLimits->name(), Time::now('-1 minute')));
$check('jendela kedaluwarsa mulai dari satu', RateLimiter::hit("{$key}-basi", 60) === 1);
for ($i = 0; $i < 5; $i++) {
    wp_authenticate($adult['email'], 'salah');
}
$locked = wp_authenticate($adult['email'], $adult['password']);
$check('terkunci setelah lima kali salah', is_wp_error($locked) && $locked->get_error_code() === 'rl_locked');

WP_CLI::log('Hak akses membership');
$grant = static fn (Tier $tier, int $termId, string $end): int|false => $wpdb->insert(Table::Entitlements->name(), [
    'user_id' => $user->ID, 'tier' => $tier->value, 'term_id' => $termId, 'origin' => 'uji',
    'starts_at' => Time::now('-1 day'), 'ends_at' => Time::now($end), 'created_at' => Time::now(),
]);
$check('tanpa pembelian hanya Free', ! MembershipAccess::can($user->ID, $cpns->id, Tier::Premium));
$grant(Tier::Premium, $cpns->id, '-1 hour');
$check('paket kedaluwarsa tidak berlaku', ! MembershipAccess::can($user->ID, $cpns->id, Tier::Premium));
$grant(Tier::Premium, $cpns->id, '+7 days');
$check('Premium CPNS membuka TIU', MembershipAccess::can($user->ID, $tiu->id, Tier::Premium));
$check('Premium CPNS tidak membuka LPDP', ! MembershipAccess::can($user->ID, $lpdp->id, Tier::Premium));
$check('Premium tidak membuka konten Pro', ! MembershipAccess::can($user->ID, $cpns->id, Tier::Pro));
$grant(Tier::Pro, 0, '+7 days');
$check('Pro All Access membuka LPDP', MembershipAccess::can($user->ID, $lpdp->id, Tier::Pro));
$wpdb->update(Table::Entitlements->name(), ['revoked_at' => Time::now()], ['user_id' => $user->ID]);
$check('akses yang dicabut tidak berlaku', MembershipAccess::displayTier($user->ID) === Tier::Free);

WP_CLI::log('Statistik belajar');
$check('siswa baru tidak punya persentase', StudentStats::totals($user->ID) === ['answered' => 0, 'correct_percent' => null]);
$wpdb->insert(Table::Attempts->name(), [
    'user_id' => $user->ID, 'term_id' => $tiu->id, 'status' => 'submitted', 'question_count' => 4,
    'score' => 10, 'max_score' => 20, 'started_at' => Time::now('-1 hour'), 'submitted_at' => Time::now(),
]);
$attemptId = $wpdb->insert_id;
foreach ([[1, 1], [2, 1], [3, 0], [null, 0]] as $index => [$optionId, $correct]) {
    $wpdb->insert(Table::AttemptAnswers->name(), [
        'attempt_id' => $attemptId, 'question_id' => $index + 1, 'position' => $index + 1,
        'option_id' => $optionId, 'is_correct' => $correct, 'answered_at' => $optionId ? Time::now() : null,
    ]);
}
$check('tiga dari empat dijawab, dua benar', StudentStats::totals($user->ID) === ['answered' => 3, 'correct_percent' => 50]);
$check('hitungan hari ini', StudentStats::answeredToday($user->ID) === 3);
$check('nilai dalam persen', (int) StudentStats::recentAttempts($user->ID)[0]->percent === 50);
Profile::saveTargets($user->ID, [$cpns->id, $cpns->id, $tiu->id, $lpdp->id]);
$check('target hanya menerima ujian tingkat kedua tanpa duplikat', array_column(Profile::targets($user->ID), 'id') === [$cpns->id, $lpdp->id]);

WP_CLI::log('Sumber resmi');
$sourceId = SourceRepository::save(['term_id' => $cpns->id, 'name' => 'Uji', 'url' => 'https://example.com/', 'note' => '']);
$isPublic = static fn (): bool => in_array((string) $sourceId, array_column(SourceRepository::publicFor($tiu), 'id'), true);
$check('sumber belum diperiksa tidak tampil', ! $isPublic());
SourceRepository::markChecked($sourceId);
$check('sumber CPNS yang diperiksa tampil di TIU', $isPublic());
SourceRepository::save(['term_id' => $cpns->id, 'name' => 'Uji', 'url' => 'https://example.org/', 'note' => ''], $sourceId);
$check('mengganti alamat membatalkan pemeriksaan', ! $isPublic());
SourceRepository::delete($sourceId);

$check('angka memakai titik walau bahasa WordPress Inggris', number_format_i18n(4400) === '4.400' && number_format_i18n(12.5, 1) === '12,5');
WP_CLI::log('Pintu bawaan WordPress');
$status = static fn (string $route): int => rest_do_request(new WP_REST_Request('GET', $route))->get_status();
wp_set_current_user(0);
$check('pengunjung tidak bisa membaca daftar pengguna dan media', $status('/wp/v2/users') === 401 && $status('/wp/v2/users/1') === 401 && $status('/wp/v2/media') === 401);
$check('materi tetap bisa dibaca', $status('/wp/v2/rl_ilmu') === 200);
wp_set_current_user($user->ID);
$check('siswa juga tidak bisa', $status('/wp/v2/users') === 403 && $status('/wp/v2/media') === 403);
wp_set_current_user((int) get_users(['role' => 'administrator', 'fields' => 'ID', 'number' => 1])[0]);
$check('admin tetap bisa', $status('/wp/v2/users') === 200 && $status('/wp/v2/media') === 200);
wp_set_current_user(0);

Registration::delete($user->ID);
Registration::delete($minor->ID);
$left = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE attempt_id = %d', Table::AttemptAnswers->name(), $attemptId));
$check('menghapus akun ikut menghapus jawaban', $left === 0);

$failures === 0 ? WP_CLI::success('Semua pengujian lulus.') : WP_CLI::error("{$failures} pengujian gagal.");
