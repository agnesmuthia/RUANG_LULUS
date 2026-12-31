<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Exams\ExamRepository;
use RuangLulus\Core\Front\FormState;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Knowledge\Lessons;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\CheckoutForms;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\RateLimiter;
use RuangLulus\Core\Support\Settings;
use WP_User;

/** Menerima semua formulir akun. Aturan bisnisnya berada di Registration dan Profile. */
final class AccountForms
{
    public static function register(): void
    {
        add_action('template_redirect', self::handle(...), 5);
    }

    private static function handle(): void
    {
        self::redirectByLoginState();

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ! isset($_POST['rl_aksi'])) {
            return;
        }

        $action = sanitize_key(wp_unslash($_POST['rl_aksi']));

        if (! wp_verify_nonce(self::text('_rl_nonce'), "rl_{$action}")) {
            FormState::fail(['' => 'Halaman ini sudah terlalu lama terbuka. Silakan kirim ulang.']);

            return;
        }

        match ($action) {
            'daftar' => self::signUp(),
            'masuk' => self::signIn(),
            'kirim_ulang' => self::resend(),
            'sandi_baru' => self::resetPassword(),
            'kode_baru' => self::newRecoveryCode(),
            'sandi_email' => self::resetByEmail(),
            'email_pemulihan' => self::requestRecoveryEmail(),
            'simpan_email' => self::saveRecoveryEmail(),
            'verifikasi_email' => self::confirmEmail(),
            'keputusan_wali' => self::guardianDecision(),
            'profil' => self::saveProfile(),
            'target' => self::saveTargets(),
            'hapus_akun' => self::deleteAccount(),
            default => null,
        };
    }

    private static function redirectByLoginState(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && is_user_logged_in() && (Pages::is('masuk') || Pages::is('daftar'))) {
            self::go('dasbor');
        }

        if (! is_user_logged_in()) {
            $page = array_find(Pages::MEMBER_PAGES, Pages::is(...));
            $page === null || self::go('masuk', ['lanjut' => match (true) {
                $page !== 'langganan' => self::destination($page),
                isset($_GET['ebook']) => 'ebook-' . sanitize_title(wp_unslash($_GET['ebook'])),
                default => 'langganan-' . strtolower(CheckoutForms::tier(sanitize_key(wp_unslash($_GET['paket'] ?? '')))->name) . '-' . absint($_GET['ujian'] ?? 0),
            }]);
        }
    }

    /** Halaman tujuan setelah masuk. Alamat di luar daftar ini diabaikan. */
    private static function destination(string $page): string
    {
        return in_array($page, ['simulasi', ...array_diff(Pages::MEMBER_PAGES, ['ujian', 'hasil', 'langganan'])], true) ? $page : 'dasbor';
    }

    private static function signUp(): void
    {
        if (! Registration::isOpen()) {
            return;
        }

        $data = [
            'full_name' => self::text('full_name'),
            'username' => trim(self::raw('username')),
            'password' => self::raw('password'),
            'birth_date' => sprintf(
                '%04d-%02d-%02d',
                (int) self::text('birth_year'),
                (int) self::text('birth_month'),
                (int) self::text('birth_day'),
            ),
            'guardian_email' => sanitize_email(self::raw('guardian_email')),
            'goal' => absint(self::raw('goal')),
            'agree' => self::raw('agree') === '1',
        ];
        $age = Registration::age($data['birth_date']);
        $isMinor = $age !== null && $age < Settings::ADULT_AGE;

        // Kolom jebakan yang tidak terlihat manusia. Bot yang mengisinya diberi kesan berhasil.
        if (self::raw('website') !== '') {
            self::go('verifikasi', ['info' => 'cek-wali']);
        }

        // Dihitung sebelum diperiksa, supaya formulir ini tidak bisa dipakai menebak nama pengguna tanpa batas.
        $errors = RateLimiter::hit('daftar:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) > 40
            ? ['' => 'Terlalu banyak pendaftaran dari jaringan ini. Coba lagi satu jam lagi.']
            : Registration::validate($data);

        if ($errors === [] && $isMinor && self::tooManyEmails($data['guardian_email'])) {
            $errors[''] = "Kami sudah mengirim beberapa email ke {$data['guardian_email']}. Periksa ejaan alamatnya dan folder spam, atau coba lagi satu jam lagi.";
        }

        $account = $errors === [] ? Registration::register($data) : null;

        if ($errors === [] && $account === null) {
            $errors[''] = 'Akunnya belum berhasil dibuat. Coba lagi beberapa menit lagi.';
        } elseif ($account !== null && ! $account['emailed']) {
            $errors[''] = 'Email untuk orang tuamu belum berhasil dikirim. Tekan tombol daftar sekali lagi beberapa menit lagi.';
        }

        if ($errors !== []) {
            unset($data['password'], $data['agree']);
            FormState::fail($errors, ['goal' => (string) $data['goal']] + $data);

            return;
        }

        if (! $isMinor) {
            wp_set_auth_cookie($account['user']->ID, true);
        }

        // Tidak dialihkan: kodenya hanya ada di jawaban ini, tidak di alamat halaman atau database.
        FormState::keep([
            'kode' => $account['code'],
            'username' => $account['user']->user_login,
            'next' => $isMinor ? 'wali' : 'dasbor',
        ]);
    }

    /** Lupa kata sandi: nama pengguna dan kode pemulihan, tanpa email. */
    private static function resetPassword(): void
    {
        $username = trim(self::text('username'));
        $password = self::raw('password');
        $user = get_user_by('login', $username);
        $errors = [];

        if (
            RateLimiter::hit('pulih:' . RateLimiter::clientIp() . ':' . mb_strtolower($username), HOUR_IN_SECONDS) > 5
            || RateLimiter::hit('pulih-ip:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) > 30
            // Kodenya pendek, jadi satu akun juga dibatasi dari jaringan mana pun.
            || RateLimiter::hit('pulih-akun:' . mb_strtolower($username), DAY_IN_SECONDS) > 20
        ) {
            $errors[''] = 'Terlalu banyak percobaan. Coba lagi satu jam lagi.';
        } elseif (mb_strlen($password) < Registration::MIN_PASSWORD_LENGTH) {
            $errors['password'] = 'Kata sandi minimal ' . Registration::MIN_PASSWORD_LENGTH . ' karakter.';
        } elseif (! $user instanceof WP_User || ! RecoveryCode::matches($user->ID, self::text('recovery_code'))) {
            $errors[''] = 'Nama pengguna atau kode pemulihan salah.';
        }

        if ($errors !== []) {
            FormState::fail($errors, ['username' => $username]);

            return;
        }

        wp_set_password($password, $user->ID);
        LoginGuard::clear($user->user_login, $user);
        AuditLog::record('password_recovered', 'user', $user->ID);
        // Kode yang sudah dipakai diganti.
        FormState::keep(['kode' => RecoveryCode::issue($user->ID), 'username' => $user->user_login, 'next' => 'masuk']);
    }

    /** Lupa kata sandi dan kodenya: tautan ke email yang sudah tersimpan di akun. */
    private static function resetByEmail(): void
    {
        $input = trim(self::text('login'));
        $user = get_user_by(is_email($input) ? 'email' : 'login', $input);
        $recipient = $user instanceof WP_User ? LoginGuard::resetRecipient($user) : '';

        if (
            $recipient !== ''
            && RateLimiter::hit('sandi-ip:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) <= 10
            && ! self::tooManyEmails($recipient)
        ) {
            retrieve_password($user->user_login);
        }

        // Jawaban selalu sama agar tidak membocorkan akun mana yang terdaftar.
        self::go('verifikasi', ['info' => 'cek-sandi']);
    }

    private static function requestRecoveryEmail(): void
    {
        $user = wp_get_current_user();
        $email = sanitize_email(self::raw('recovery_email'));

        if (! $user->exists()) {
            return;
        }

        if (! is_email($email)) {
            FormState::fail(['recovery_email' => 'Alamat email belum benar. Contoh: nama@gmail.com'], ['recovery_email' => self::text('recovery_email')]);
        } elseif (
            RateLimiter::hit("email-pemulihan:{$user->ID}", HOUR_IN_SECONDS) > 10
            || ! wp_check_password(self::raw('email_password'), $user->user_pass, $user->ID)
        ) {
            FormState::fail(['email_password' => 'Kata sandi salah, email tidak disimpan.'], ['recovery_email' => $email]);
        } elseif (self::tooManyEmails($email) || ! RecoveryEmail::request($user, $email)) {
            FormState::fail(['recovery_email' => 'Emailnya belum berhasil dikirim. Coba lagi nanti.'], ['recovery_email' => $email]);
        } else {
            self::go('verifikasi', ['info' => 'cek-email']);
        }
    }

    private static function saveRecoveryEmail(): void
    {
        $user = get_userdata(absint($_POST['akun'] ?? 0));
        $email = $user ? RecoveryEmail::pending($user->ID, self::text('token')) : null;

        if ($email === null) {
            return;
        }

        if (
            RateLimiter::hit("simpan-email:{$user->ID}", HOUR_IN_SECONDS) > 10
            || ! wp_check_password(self::raw('password'), $user->user_pass, $user->ID)
        ) {
            FormState::fail(['password' => 'Kata sandi salah.']);

            return;
        }

        self::go('verifikasi', ['info' => RecoveryEmail::save($user->ID, $email) ? 'email-tersimpan' : 'email-dipakai']);
    }

    /** Untuk yang kehilangan kodenya selagi masih bisa masuk, dan akun lama yang belum punya kode. */
    private static function newRecoveryCode(): void
    {
        $user = wp_get_current_user();

        if (! $user->exists()) {
            return;
        }

        if (
            RateLimiter::hit("kode:{$user->ID}", HOUR_IN_SECONDS) > 10
            || ! wp_check_password(self::raw('current_password'), $user->user_pass, $user->ID)
        ) {
            FormState::fail(['current_password' => 'Kata sandi salah, kode tidak diganti.']);

            return;
        }

        FormState::keep(['kode' => RecoveryCode::issue($user->ID), 'username' => $user->user_login, 'next' => 'profil']);
    }

    private static function signIn(): void
    {
        $username = self::text('username');
        $user = wp_signon([
            'user_login' => $username,
            'user_password' => self::raw('password'),
            'remember' => self::raw('remember') === '1',
        ]);

        if (is_wp_error($user)) {
            $isOurs = str_starts_with((string) $user->get_error_code(), 'rl_');
            FormState::fail(
                ['' => $isOurs ? $user->get_error_message() : 'Isi nama pengguna dan kata sandi dengan benar.'],
                ['username' => $username, 'inactive' => $user->get_error_code() === 'rl_inactive' ? '1' : ''],
            );

            return;
        }

        $next = self::text('lanjut');
        // Kembali ke halaman ujian yang dibuka sebelum masuk.
        $category = preg_match('/^(kategori|materi)-(\d+)$/', $next, $match) === 1 ? Catalog::find((int) $match[2]) : null;

        if ($category !== null) {
            wp_safe_redirect($category->url . ($match[1] === 'materi' ? '#materi' : '#paket'));
            exit;
        }

        // Kembali ke e-book yang tadi ingin dibeli atau diambil.
        $ebook = str_starts_with($next, 'ebook-') ? EbookRepository::findPublished(substr($next, 6)) : null;

        if ($ebook !== null) {
            wp_safe_redirect($ebook->url);
            exit;
        }

        if (str_starts_with($next, 'langganan-')) {
            [$tier, $examId] = [...explode('-', substr($next, 10)), '0'];
            wp_safe_redirect(Checkout::url(CheckoutForms::tier($tier), absint($examId)));
            exit;
        }

        self::go(self::destination($next));
    }

    private static function resend(): void
    {
        $input = trim(self::text('username'));
        $email = sanitize_email($input);
        $user = get_user_by(is_email($input) ? 'email' : 'login', $input);

        // Orang tua biasanya mengetik emailnya sendiri, jadi alamat wali juga diterima.
        $users = $user ? [$user] : array_filter(array_map(get_userdata(...), is_email($email) ? GuardianConsents::pendingFor($email) : []));

        foreach ($users as $pending) {
            $recipient = GuardianConsents::find($pending->ID)?->guardian_email ?? $pending->user_email;

            if ($recipient !== '' && ! self::tooManyEmails($recipient)) {
                Registration::resend($pending);
            }
        }

        // Jawaban selalu sama agar tidak membocorkan akun mana yang terdaftar.
        self::go('verifikasi', ['info' => 'cek-email']);
    }

    private static function confirmEmail(): void
    {
        $user = self::userFromToken(ActivationToken::Email);

        if (! $user) {
            return;
        }

        if (RateLimiter::hit("verifikasi:{$user->ID}", HOUR_IN_SECONDS) > 10) {
            FormState::fail(['' => 'Terlalu banyak percobaan. Coba lagi satu jam lagi.']);

            return;
        }

        if (! wp_check_password(self::raw('password'), $user->user_pass, $user->ID)) {
            FormState::fail(['password' => 'Kata sandi salah. Pakai kata sandi yang kamu buat saat mendaftar.']);

            return;
        }

        if (Registration::confirmEmail($user) === AccountStatus::PendingGuardian) {
            self::go('verifikasi', ['info' => 'tunggu-wali']);
        }

        wp_set_auth_cookie($user->ID);
        self::go('dasbor');
    }

    private static function guardianDecision(): void
    {
        $user = self::userFromToken(ActivationToken::Guardian);

        if (! $user) {
            return;
        }

        if (self::raw('keputusan') === 'setuju') {
            Registration::approveByGuardian($user);
            self::go('verifikasi', ['info' => 'wali-setuju']);
        }

        if (self::raw('keputusan') === 'tolak') {
            Registration::rejectByGuardian($user);
            self::go('verifikasi', ['info' => 'wali-tolak']);
        }
    }

    private static function saveProfile(): void
    {
        $userId = get_current_user_id();
        $name = self::text('full_name');

        if ($userId === 0) {
            return;
        }

        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            FormState::fail(['full_name' => 'Isi nama 2 sampai 60 huruf.'], ['full_name' => $name]);

            return;
        }

        wp_update_user(['ID' => $userId, 'display_name' => $name, 'first_name' => $name]);
        Profile::saveDailyGoal($userId, absint(self::raw('daily_goal')));
        self::storeTargets($userId);
        self::go('profil', ['info' => 'tersimpan']);
    }

    private static function saveTargets(): void
    {
        if (is_user_logged_in()) {
            self::storeTargets(get_current_user_id());
            $targets = Profile::targets(get_current_user_id());

            // Satu ujian yang sudah berisi langsung dibuka. Bila memilih beberapa, dasbor menampilkan semuanya.
            if (count($targets) === 1 && (Lessons::exist($targets[0]) || ExamRepository::open(QuestionRepository::termTree($targets[0]->id)) !== [])) {
                wp_safe_redirect($targets[0]->url);
                exit;
            }

            self::go('dasbor');
        }
    }

    private static function storeTargets(int $userId): void
    {
        Profile::saveTargets($userId, array_map(absint(...), (array) wp_unslash($_POST['targets'] ?? [])));
    }

    private static function deleteAccount(): void
    {
        $user = wp_get_current_user();

        // Akun staf hanya bisa dihapus administrator dari wp-admin.
        if (! in_array(Roles::STUDENT, $user->roles, true) || count($user->roles) !== 1) {
            return;
        }

        if (
            RateLimiter::hit("hapus:{$user->ID}", HOUR_IN_SECONDS) > 10
            || ! wp_check_password(self::raw('password'), $user->user_pass, $user->ID)
        ) {
            FormState::fail(['password' => 'Kata sandi salah, akun tidak dihapus.']);

            return;
        }

        wp_logout();
        Registration::delete($user->ID);
        self::go('verifikasi', ['info' => 'akun-dihapus']);
    }

    /** Mengembalikan pengguna hanya bila token cocok dengan tahap akunnya saat ini. */
    public static function userFromToken(ActivationToken $purpose): ?WP_User
    {
        $user = get_userdata(absint($_REQUEST['akun'] ?? 0));
        $expected = $purpose === ActivationToken::Email ? AccountStatus::PendingEmail : AccountStatus::PendingGuardian;

        return $user
            && AccountStatus::of($user->ID) === $expected
            && $purpose->isValid($user->ID, sanitize_text_field(wp_unslash($_REQUEST['token'] ?? '')))
                ? $user
                : null;
    }

    /** Mencegah formulir dipakai untuk membanjiri kotak masuk orang lain. */
    private static function tooManyEmails(string $email): bool
    {
        return RateLimiter::hit('email:' . mb_strtolower($email), HOUR_IN_SECONDS) > 4;
    }

    private static function text(string $key): string
    {
        return sanitize_text_field(self::raw($key));
    }

    /** Nilai apa adanya. Kata sandi tidak boleh disanitasi karena karakternya bisa berubah. */
    private static function raw(string $key): string
    {
        $value = wp_unslash($_POST[$key] ?? '');

        return is_string($value) ? $value : '';
    }

    /** @param array<string, string> $query */
    private static function go(string $page, array $query = []): never
    {
        wp_safe_redirect(add_query_arg($query, Pages::url($page)));
        exit;
    }
}
