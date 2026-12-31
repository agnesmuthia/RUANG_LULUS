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
        if (is_user_logged_in() && (Pages::is('masuk') || Pages::is('daftar'))) {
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
            'email' => sanitize_email(self::raw('email')),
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
        $next = ['info' => $age !== null && $age < Settings::ADULT_AGE ? 'cek-wali' : 'cek-email'];
        $errors = Registration::validate($data);

        // Kolom jebakan yang tidak terlihat manusia. Bot yang mengisinya diberi kesan berhasil.
        if (self::raw('website') !== '') {
            self::go('verifikasi', $next);
        }

        if ($errors === [] && RateLimiter::hit('daftar:' . RateLimiter::clientIp(), HOUR_IN_SECONDS) > 40) {
            $errors[''] = 'Terlalu banyak pendaftaran dari jaringan ini. Coba lagi satu jam lagi.';
        }

        // Yang dibatasi alamat penerima: untuk anak hanya orang tuanya, karena email anak belum dikirimi apa pun.
        $recipient = $next['info'] === 'cek-wali' ? $data['guardian_email'] : $data['email'];

        if ($errors === [] && self::tooManyEmails($recipient)) {
            $errors[''] = "Kami sudah mengirim beberapa email ke {$recipient}. Periksa ejaan alamatnya dan folder spam, atau coba lagi satu jam lagi.";
        }

        if ($errors === [] && ! Registration::register($data)) {
            $errors[''] = 'Emailnya belum berhasil dikirim. Coba lagi beberapa menit lagi.';
        }

        if ($errors !== []) {
            unset($data['password'], $data['agree']);
            FormState::fail($errors, ['goal' => (string) $data['goal']] + $data);

            return;
        }

        self::go('verifikasi', $next);
    }

    private static function signIn(): void
    {
        $email = self::text('email');
        $user = wp_signon([
            'user_login' => $email,
            'user_password' => self::raw('password'),
            'remember' => self::raw('remember') === '1',
        ]);

        if (is_wp_error($user)) {
            $isOurs = str_starts_with((string) $user->get_error_code(), 'rl_');
            FormState::fail(
                ['' => $isOurs ? $user->get_error_message() : 'Isi email dan kata sandi dengan benar.'],
                ['email' => $email, 'inactive' => $user->get_error_code() === 'rl_inactive' ? '1' : ''],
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
        $email = sanitize_email(self::raw('email'));
        $user = get_user_by('email', $email);

        // Orang tua biasanya mengetik emailnya sendiri, jadi alamat wali juga diterima.
        $users = $user ? [$user] : array_filter(array_map(get_userdata(...), $email === '' ? [] : GuardianConsents::pendingFor($email)));

        if ($users !== [] && ! self::tooManyEmails($email)) {
            array_walk($users, static fn (WP_User $pending) => Registration::resend($pending));
        }

        // Jawaban selalu sama agar tidak membocorkan email mana yang terdaftar.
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
