<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\Entitlements;
use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Access\SubscriberGroup;
use RuangLulus\Core\Access\Subscribers;
use RuangLulus\Core\Account\AccountStatus;
use RuangLulus\Core\Account\Profile;
use RuangLulus\Core\Catalog\Catalog;
use RuangLulus\Core\Questions\QuestionRepository;
use RuangLulus\Core\Questions\QuestionStatus;
use RuangLulus\Core\Sources\SourceRepository;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Time;

final class OverviewPage
{
    private const array ACTION_LABELS = [
        'guardian_approved' => 'Wali menyetujui akun',
        'guardian_rejected' => 'Wali menolak, akun dihapus',
        'categories_opened' => 'Kategori yang soalnya terbit dibuka',
        'setup_applied' => 'Pengaturan dasar diterapkan',
        'source_saved' => 'Sumber resmi disimpan',
        'source_checked' => 'Sumber resmi diperiksa',
        'source_flagged' => 'Sumber ditandai perlu diperbarui',
        'source_deleted' => 'Sumber resmi dihapus',
        'activation_resent' => 'Email aktivasi dikirim ulang',
        'membership_granted' => 'Akses membership diberikan',
        'membership_revoked' => 'Akses membership dicabut',
        'plan_updated' => 'Harga paket diubah',
        'payment_approved' => 'Pembayaran diterima, paket aktif',
        'payment_rejected' => 'Pembayaran belum ditemukan',
        'payments_saved' => 'Pengaturan pembayaran disimpan',
        'questions_imported' => 'Soal diimpor',
        'question_draft' => 'Soal dikembalikan ke draf',
        'question_in_review' => 'Soal diajukan untuk ditinjau',
        'question_verified' => 'Soal diverifikasi',
        'question_published' => 'Soal diterbitkan',
        'question_needs_update' => 'Soal ditandai perlu diperbarui',
        'question_archived' => 'Soal diarsipkan',
        'lessons_imported' => 'Materi diimpor',
        'seo_on' => 'SEO harian dinyalakan',
        'seo_off' => 'SEO harian dimatikan',
        'ads_saved' => 'Pengaturan iklan disimpan',
        'exam_saved' => 'Simulasi disimpan',
        'board_hidden' => 'Member disembunyikan dari papan peringkat',
        'board_shown' => 'Member ditampilkan lagi di papan peringkat',
    ];

    public static function render(): void
    {
        ?>
        <div class="wrap rl-admin">
            <h1>RUANG LULUS</h1>
            <?php if (($_GET['pesan'] ?? '') === 'diterapkan') : ?>
                <div class="notice notice-success"><p>Pengaturan dasar sudah diterapkan.</p></div>
            <?php endif; ?>
            <?php if (($_GET['pesan'] ?? '') === 'dibuka') : ?>
                <div class="notice notice-success"><p>Kategori yang soalnya sudah terbit sekarang bertanda "Sudah dibuka".</p></div>
            <?php endif; ?>
            <div class="rl-admin-grid">
                <?php
                Capability::ManageSettings->allowed() && self::checklist();
                Capability::ViewMembers->allowed() && self::members();
                Capability::ManageQuestions->allowed() && self::content();
                Capability::ManageSettings->allowed() && self::activity();
                ?>
            </div>
        </div>
        <?php
    }

    private static function checklist(): void
    {
        $pending = SetupChecklist::pendingRecommendations();
        ?>
        <section class="card rl-admin-wide">
            <h2>Daftar periksa sebelum diluncurkan</h2>
            <ul class="rl-checklist">
                <?php foreach (SetupChecklist::items() as $item) : ?>
                    <li class="<?php echo $item['done'] ? 'is-done' : ''; ?>">
                        <span class="dashicons dashicons-<?php echo $item['done'] ? 'yes-alt' : 'marker'; ?>" aria-hidden="true"></span>
                        <div>
                            <strong><?php echo esc_html($item['label']); ?></strong>
                            <span class="screen-reader-text"><?php echo $item['done'] ? 'Selesai' : 'Belum selesai'; ?></span>
                            <?php if (! $item['done']) : ?>
                                <p><?php echo esc_html($item['help']); ?> <a href="<?php echo esc_url($item['url']); ?>">Buka</a></p>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (SetupChecklist::closedCategories() !== []) : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="rl_open_categories">
                    <?php wp_nonce_field('rl_open_categories'); ?>
                    <button class="button button-primary">Buka semua kategori yang soalnya sudah terbit</button>
                </form>
            <?php endif; ?>
            <?php if ($pending !== []) : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <p>Pengaturan WordPress yang disarankan dan belum aktif:</p>
                    <ul class="ul-disc">
                        <?php foreach ($pending as $label) : ?>
                            <li><?php echo esc_html($label); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <input type="hidden" name="action" value="rl_apply_setup">
                    <?php wp_nonce_field('rl_apply_setup'); ?>
                    <button class="button button-primary">Terapkan semua</button>
                </form>
            <?php endif; ?>
        </section>
        <?php
    }

    private static function members(): void
    {
        $counts = self::countStudents();
        $demand = self::targetDemand();
        ?>
        <section class="card">
            <h2>Akun member</h2>
            <p class="rl-number"><?php echo esc_html(number_format_i18n($counts[AccountStatus::Active->value])); ?> <small>akun aktif</small></p>
            <p>
                <?php
                printf(
                    '%s menunggu verifikasi email, %s menunggu persetujuan wali.',
                    esc_html(number_format_i18n($counts[AccountStatus::PendingEmail->value])),
                    esc_html(number_format_i18n($counts[AccountStatus::PendingGuardian->value])),
                );
                ?>
            </p>
            <a href="<?php echo esc_url(Menu::url('rl-anggota')); ?>">Lihat semua akun</a>
        </section>
        <?php self::subscribers($counts[AccountStatus::Active->value]); ?>
        <section class="card">
            <h2>Ujian paling diminati</h2>
            <?php if ($demand === []) : ?>
                <p>Belum ada member yang memilih target ujian. Data ini membantu menentukan materi yang dibuat berikutnya.</p>
            <?php else : ?>
                <ol>
                    <?php foreach ($demand as $row) : ?>
                        <li>
                            <?php echo esc_html(Catalog::find((int) $row->term_id)->name ?? 'Kategori tersembunyi'); ?>:
                            <?php echo esc_html(number_format_i18n((int) $row->total)); ?> member
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
        <?php
    }

    private static function subscribers(int $activeStudents): void
    {
        $counts = Subscribers::counts();
        $paying = $counts[SubscriberGroup::Premium->value] + $counts[SubscriberGroup::Pro->value];
        $packages = Subscribers::perPackage();
        $link = static fn (SubscriberGroup $group, string $text): string => sprintf(
            '<a href="%s">%s</a>',
            esc_url(Menu::url('rl-anggota', ['paket' => $group->value])),
            esc_html(sprintf($text, number_format_i18n($counts[$group->value]))),
        );
        ?>
        <section class="card" id="pelanggan">
            <h2>Pelanggan paket</h2>
            <p class="rl-number"><?php echo esc_html(number_format_i18n($paying)); ?> <small>akun berlangganan</small></p>
            <p>
                <?php
                // $link sudah meloloskan alamat dan teksnya.
                echo $link(SubscriberGroup::Premium, '%s Premium') . ', ' . $link(SubscriberGroup::Pro, '%s Pro') . ', '
                    . esc_html(number_format_i18n(max(0, $activeStudents - $paying))) . ' Gratis';
                ?>
            </p>
            <?php if ($packages !== []) : ?>
                <ul class="ul-disc">
                    <?php foreach ($packages as $row) : ?>
                        <li><?php echo esc_html(Entitlements::packageName($row) . ': ' . number_format_i18n((int) $row->total) . ' akun'); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p>
                <?php
                echo $link(SubscriberGroup::Ending, '%s akan habis') . ' dalam ' . (int) Subscribers::ENDING_DAYS . ' hari, '
                    . $link(SubscriberGroup::Ended, '%s sudah habis') . ' dalam ' . (int) Subscribers::ENDED_DAYS . ' hari terakhir.';
                ?>
            </p>
        </section>
        <?php
    }

    private static function content(): void
    {
        $review = SourceRepository::countNeedingReview();
        $counts = QuestionRepository::countByStatus();
        $published = $counts[QuestionStatus::Published->value] ?? 0;
        $waiting = $counts[QuestionStatus::InReview->value] ?? 0;
        ?>
        <section class="card">
            <h2>Bank soal</h2>
            <p class="rl-number"><?php echo esc_html(number_format_i18n($published)); ?> <small>soal terbit</small></p>
            <p><?php echo esc_html(sprintf('%s soal di bank, %s menunggu tinjauan.', number_format_i18n(array_sum($counts)), number_format_i18n($waiting))); ?></p>
            <a href="<?php echo esc_url(Menu::url($waiting > 0 ? 'rl-tinjau' : 'rl-soal')); ?>"><?php echo $waiting > 0 ? 'Tinjau soal' : 'Buka bank soal'; ?></a>
        </section>
        <section class="card">
            <h2>Sumber resmi</h2>
            <?php if ($review > 0) : ?>
                <p class="rl-number"><?php echo esc_html(number_format_i18n($review)); ?> <small>perlu diperiksa</small></p>
                <p>Buka setiap situs, pastikan alamatnya benar, lalu tandai sudah diperiksa. Sumber yang belum pernah diperiksa tidak tampil ke pengunjung.</p>
            <?php else : ?>
                <p>Semua sumber sudah diperiksa.</p>
            <?php endif; ?>
            <a href="<?php echo esc_url(Menu::url('rl-sumber')); ?>">Buka sumber resmi</a>
        </section>
        <?php
    }

    private static function activity(): void
    {
        $entries = AuditLog::latest();
        ?>
        <section class="card">
            <h2>Aktivitas terakhir</h2>
            <?php if ($entries === []) : ?>
                <p>Belum ada aktivitas.</p>
            <?php else : ?>
                <ul>
                    <?php foreach ($entries as $entry) : ?>
                        <li>
                            <?php echo esc_html(self::ACTION_LABELS[$entry->action] ?? $entry->action); ?>
                            <small><?php echo esc_html(Time::show($entry->created_at, 'j M Y H.i')); ?></small>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <?php
    }

    /** @return array<string, int> */
    private static function countStudents(): array
    {
        $total = (int) (count_users()['avail_roles'][Roles::STUDENT] ?? 0);
        $counts = [];

        foreach ([AccountStatus::PendingEmail, AccountStatus::PendingGuardian] as $status) {
            $counts[$status->value] = new \WP_User_Query([
                'role' => Roles::STUDENT,
                'meta_key' => AccountStatus::META,
                'meta_value' => $status->value,
                'fields' => 'ID',
                'number' => 1,
            ])->get_total();
        }

        // Akun buatan admin tidak punya meta status, jadi yang aktif dihitung dari sisanya.
        $counts[AccountStatus::Active->value] = $total - array_sum($counts);

        return $counts;
    }

    /** @return list<object> */
    private static function targetDemand(): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT meta_value AS term_id, COUNT(*) AS total FROM %i WHERE meta_key = %s
             GROUP BY meta_value ORDER BY total DESC LIMIT 5',
            $wpdb->usermeta,
            Profile::META_TARGETS,
        ));
    }
}
