<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\Midtrans;
use RuangLulus\Core\Payments\OrderRepository;
use RuangLulus\Core\Payments\OrderStatus;
use RuangLulus\Core\Payments\PaymentMethod;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Time;
use RuangLulus\Core\Vouchers\Vouchers;

/** Halaman RUANG LULUS > Pembayaran: memeriksa pesanan, rekening, dan QRIS. */
final class PaymentsPage
{
    public const string SLUG = 'rl-pembayaran';

    private const array IMAGE_TYPES = ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public static function register(): void
    {
        add_action('admin_post_rl_order', self::decide(...));
        add_action('admin_post_rl_payments', self::save(...));
    }

    public static function render(): void
    {
        $orders = OrderRepository::latest();
        ?>
        <div class="wrap rl-admin">
            <h1>Pembayaran</h1>
            <?php Notice::show(); ?>
            <h2>Pesanan</h2>
            <p>Pembayaran lewat Midtrans dibuka otomatis. Untuk transfer dan QRIS pribadi, buka mutasi rekening atau riwayat QRIS-mu dulu. Tekan <strong>Uang sudah masuk</strong> hanya bila jumlahnya sama persis. Paket atau e-booknya langsung terbuka dan pembeli mendapat email.</p>
            <?php if ($orders === []) : ?>
                <p>Belum ada pesanan.</p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead><tr><th>Pesanan</th><th>Pembeli</th><th>Jumlah</th><th>Status</th><th>Tindakan</th></tr></thead>
                    <tbody><?php array_walk($orders, static fn (object $order) => self::row($order)); ?></tbody>
                </table>
            <?php endif; ?>
            <?php self::settings(); ?>
        </div>
        <?php
    }

    public static function decide(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_order');

        $id = absint($_POST['id'] ?? 0);

        if (($_POST['task'] ?? '') === 'approve') {
            Checkout::approve($id)
                ? Notice::flash('Pesanannya sudah dibuka dan pembeli dikabari lewat email.')
                : Notice::flash('Pesanan ini sudah diproses atau akunnya sudah dihapus.', true);
        } elseif (($_POST['task'] ?? '') === 'reject') {
            Checkout::reject($id, sanitize_text_field(wp_unslash($_POST['note'] ?? '')))
                ? Notice::flash('Pembeli dikabari bahwa pembayarannya belum ditemukan.')
                : Notice::flash('Pesanan ini sudah diproses.', true);
        }

        wp_safe_redirect(Menu::url(self::SLUG));
        exit;
    }

    public static function save(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_payments');

        $input = (array) wp_unslash($_POST['bayar'] ?? []);
        $errors = [];
        $qrisId = empty($input['qris_hapus']) ? null : 0;

        if (($_FILES['qris']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            $uploaded = media_handle_upload('qris', 0, [], ['test_form' => false, 'mimes' => self::IMAGE_TYPES]);
            is_wp_error($uploaded) ? $errors[] = 'Gambar QRIS belum terunggah. Pakai JPG, PNG, atau WebP.' : $qrisId = $uploaded;
        }

        PaymentSettings::save($input, $qrisId);
        $isOpen = PaymentSettings::isOpen();

        if (! empty($input['enabled']) && ! $isOpen) {
            $errors = [...$errors, 'Pembelian belum dibuka.', ...PaymentSettings::missing()];
        }

        // Kunci yang salah ketahuan saat disimpan, bukan saat pembeli sudah menekan tombol bayar.
        $problem = PaymentSettings::all()['midtrans_key'] === '' ? '' : Midtrans::problem();
        $errors = $problem === '' ? $errors : [...$errors, $problem];

        AuditLog::record('payments_saved', detail: $isOpen ? 'dibuka' : 'ditutup');
        Notice::flash($errors === [] ? 'Pengaturan pembayaran disimpan.' : 'Ada yang perlu dilengkapi. Isian lainnya sudah disimpan.', $errors !== [], $errors);
        wp_safe_redirect(Menu::url(self::SLUG));
        exit;
    }

    private static function row(object $order): void
    {
        $status = OrderStatus::from($order->status);
        $user = get_userdata((int) $order->user_id);
        ?>
        <tr>
            <td>
                <strong><?php echo esc_html($order->code); ?></strong><br>
                <?php echo esc_html(OrderRepository::title($order) . ((int) $order->days > 0 ? ', ' . Plan::durationOf((int) $order->days) : '')); ?><br>
                <small><?php echo esc_html(Time::show($order->created_at, 'j M Y H.i')); ?></small>
            </td>
            <td>
                <?php if ($user !== false) : ?>
                    <a href="<?php echo esc_url(Menu::url('rl-anggota', ['akses' => $user->ID])); ?>"><?php echo esc_html($user->display_name); ?></a><br><?php echo esc_html($user->user_email); ?>
                <?php else : ?>
                    Akun sudah dihapus
                <?php endif; ?>
            </td>
            <td>
                <strong><?php echo esc_html(Plan::rupiah((int) $order->amount)); ?></strong><br>
                <?php echo esc_html(PaymentMethod::from($order->method)->label()); ?>
                <?php echo (int) $order->discount > 0 ? '<br>voucher ' . esc_html((Vouchers::find((int) $order->voucher_id)->code ?? 'terhapus') . ', potongan ' . Plan::rupiah((int) $order->discount)) : ''; ?>
                <?php echo $order->payer_name !== '' ? '<br>dari ' . esc_html($order->payer_name) : ''; ?>
            </td>
            <td><?php echo $status === OrderStatus::Claimed ? '<span class="rl-badge">Perlu diperiksa</span>' : esc_html(OrderRepository::isExpired($order) ? 'Kedaluwarsa, belum dibayar' : $status->label()); ?></td>
            <td>
                <?php if ($status !== OrderStatus::Paid && $user !== false) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="rl_order">
                        <input type="hidden" name="id" value="<?php echo esc_attr($order->id); ?>">
                        <?php wp_nonce_field('rl_order'); ?>
                        <button class="button<?php echo $status === OrderStatus::Claimed ? ' button-primary' : ''; ?>" name="task" value="approve">Uang sudah masuk</button>
                        <?php if ($status === OrderStatus::Claimed) : ?>
                            <details>
                                <summary>Belum ditemukan</summary>
                                <p><label>Catatan untuk pembeli (boleh kosong)<br><input name="note" maxlength="200" placeholder="Contoh: jumlahnya berbeda"></label></p>
                                <button class="button" name="task" value="reject">Kirim kabar</button>
                            </details>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }

    private static function settings(): void
    {
        $settings = PaymentSettings::all();
        $qris = wp_get_attachment_image_url($settings['qris_id'], 'medium');
        $missing = PaymentSettings::missing();
        ?>
        <h2>Pengaturan pembayaran</h2>
        <div class="rl-admin-grid is-dua">
            <form class="card" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <h2>Rekening dan QRIS</h2>
                <p class="rl-number"><?php echo PaymentSettings::isOpen() ? 'Dibuka' : 'Ditutup'; ?></p>
                <input type="hidden" name="action" value="rl_payments">
                <?php wp_nonce_field('rl_payments'); ?>
                <?php foreach ([
                    ['bank_name', 'Nama bank', 'Contoh: BNI', ''],
                    ['bank_number', 'Nomor rekening', '', 'Angka saja. Hanya tampil kepada akun yang sudah membuat pesanan.'],
                    ['bank_holder', 'Atas nama', '', 'Tulis persis seperti di buku tabungan.'],
                    ['check_time', 'Kapan kamu memeriksa pembayaran', 'Contoh: Kami memeriksa setiap malam.', 'Boleh kosong. Tulis hanya yang sanggup kamu tepati.'],
                ] as [$key, $label, $placeholder, $help]) : ?>
                    <p><label for="rl-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label><br>
                        <input class="regular-text" id="rl-<?php echo esc_attr($key); ?>" name="bayar[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($settings[$key]); ?>" placeholder="<?php echo esc_attr($placeholder); ?>" autocomplete="off">
                        <?php echo $help !== '' ? '<br><small>' . esc_html($help) . '</small>' : ''; ?></p>
                <?php endforeach; ?>
                <p><label for="rl-qris">Gambar QRIS</label><br>
                    <?php if ($qris !== false) : ?>
                        <img src="<?php echo esc_url($qris); ?>" alt="QRIS yang sedang dipakai" width="160"><br>
                        <label><input type="checkbox" name="bayar[qris_hapus]" value="1"> Berhenti memakai QRIS ini</label><br>
                    <?php endif; ?>
                    <input type="file" id="rl-qris" name="qris" accept="image/png,image/jpeg,image/webp"></p>
                <h3>Pembayaran otomatis (Midtrans)</h3>
                <p><label for="rl-midtrans_key">Server Key</label><br>
                    <input class="regular-text" type="password" id="rl-midtrans_key" name="bayar[midtrans_key]" value="" autocomplete="new-password">
                    <br><small><?php echo $settings['midtrans_key'] === '' ? 'Salin dari dasbor Midtrans, Settings > Access Keys.' : esc_html('Sudah tersimpan: ' . substr($settings['midtrans_key'], 0, 14) . '… (' . strlen($settings['midtrans_key']) . ' karakter). Biarkan kosong bila tidak diganti.'); ?></small></p>
                <?php if ($settings['midtrans_key'] !== '') : ?>
                    <p><label><input type="checkbox" name="bayar[midtrans_hapus]" value="1"> Hapus Server Key</label></p>
                <?php endif; ?>
                <p><label><input type="checkbox" name="bayar[midtrans_live]" value="1" <?php checked($settings['midtrans_live'], 1); ?>> Mode produksi (uang sungguhan)</label><br>
                    <small>Biarkan kosong selagi memakai kunci Sandbox. Dalam mode uji, hanya pengelola dan akun penguji yang melihat Midtrans.</small></p>
                <p>Payment Notification URL, tempel di dasbor Midtrans:<br><code><?php echo esc_html(Midtrans::notificationUrl()); ?></code></p>
                <p><label for="rl-testers">Akun penguji (satu email per baris)</label><br>
                    <textarea class="regular-text" id="rl-testers" name="bayar[testers]" rows="3"><?php echo esc_textarea($settings['testers']); ?></textarea><br>
                    <small>Akun ini bisa mencoba memesan walau pembelian masih ditutup.</small></p>
                <p><label><input type="checkbox" name="bayar[enabled]" value="1" <?php checked($settings['enabled'], 1); ?>> Buka pembelian untuk semua akun</label></p>
                <button class="button button-primary">Simpan</button>
            </form>
            <section class="card">
                <h2>Sebelum dibuka</h2>
                <?php if ($missing === []) : ?>
                    <p>Semua syaratnya sudah lengkap.</p>
                <?php else : ?>
                    <ul class="ul-disc"><?php foreach ($missing as $item) : ?><li><?php echo esc_html($item); ?></li><?php endforeach; ?></ul>
                <?php endif; ?>
                <p>Coba dulu sebagai pengelola: <a href="<?php echo esc_url(Checkout::url(Tier::Premium)); ?>">buka halaman pembayaran</a>. Selama ditutup, pengunjung tidak melihatnya.</p>
                <h3>Usulan ketentuan pembayaran</h3>
                <p>Tempel ke bagian <strong>Paket berbayar</strong> di halaman Syarat Layanan lewat blok <strong>Custom HTML</strong>, menggantikan kalimat lamanya. Isi bagian dalam kurung siku.</p>
                <textarea class="large-text code" rows="8" readonly aria-label="Usulan ketentuan pembayaran"><?php echo esc_textarea((string) file_get_contents(RL_CORE_DIR . '/data/ketentuan-bayar.html')); ?></textarea>
            </section>
        </div>
        <?php
    }
}
