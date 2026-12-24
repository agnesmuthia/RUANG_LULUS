<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Plans\Plan;
use RuangLulus\Core\Plans\PlanRepository;
use RuangLulus\Core\Support\AuditLog;

/** Harga langganan yang tampil di beranda dan halaman Materi. */
final class PlansPage
{
    public static function render(): void
    {
        ?>
        <div class="wrap rl-admin">
            <h1>Paket Langganan</h1>
            <?php Notice::show(); ?>
            <p>Harga di sini tampil di beranda dan halaman Materi. Pembelian belum dibuka, jadi pengunjung baru bisa melihat harganya.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="rl_plans">
                <?php wp_nonce_field('rl_plans'); ?>
                <table class="widefat striped">
                    <thead><tr><th>Paket</th><th>Berlaku untuk</th><th>Masa aktif</th><th>Harga (Rp)</th><th>Harga diskon (Rp)</th><th>Tampilkan</th></tr></thead>
                    <tbody>
                        <?php foreach (PlanRepository::all() as $plan) : ?>
                            <?php self::row($plan); ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="description">Kosongkan harga diskon bila tidak ada diskon. Tulis angkanya saja, misalnya 35000.</p>
                <?php submit_button('Simpan harga'); ?>
            </form>
        </div>
        <?php
    }

    public static function save(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_plans');

        $input = (array) wp_unslash($_POST['paket'] ?? []);
        $errors = [];

        foreach (PlanRepository::all() as $plan) {
            $row = (array) ($input[$plan->id] ?? []);
            $price = self::amount($row['harga'] ?? '');
            $sale = self::amount($row['diskon'] ?? '');

            if ($price === null || $price < 1000) {
                $errors[] = "{$plan->name}: harga minimal Rp1.000.";
            } elseif ($sale !== null && ($sale < 1000 || $sale >= $price)) {
                $errors[] = "{$plan->name}: harga diskon harus di bawah harga biasa dan minimal Rp1.000.";
            } else {
                $isActive = ! empty($row['tampil']);

                if ([$price, $sale, $isActive] !== [$plan->price, $plan->salePrice, $plan->isActive]) {
                    PlanRepository::update($plan->id, $price, $sale, $isActive);
                    AuditLog::record('plan_updated', 'plan', $plan->id, "harga {$plan->price} menjadi {$price}, diskon " . ($sale ?? 'tidak ada') . ', ' . ($isActive ? 'tampil' : 'disembunyikan'));
                }
            }
        }

        Notice::flash($errors === [] ? 'Harga disimpan.' : 'Sebagian harga belum disimpan.', $errors !== [], $errors);
        wp_safe_redirect(Menu::url('rl-paket'));
        exit;
    }

    /** Menerima 35000 maupun 35.000. */
    private static function amount(mixed $value): ?int
    {
        $digits = (string) preg_replace('/\D/', '', is_string($value) ? $value : '');

        return $digits === '' ? null : (int) min(100_000_000, (int) $digits);
    }

    private static function row(Plan $plan): void
    {
        $name = "paket[{$plan->id}]";
        ?>
        <tr>
            <td><strong><?php echo esc_html($plan->name); ?></strong></td>
            <td><?php echo $plan->tier->coversAllExams() ? 'Semua ujian' : 'Satu ujian pilihan siswa'; ?></td>
            <td><?php echo esc_html((string) $plan->days); ?> hari</td>
            <td><input type="text" inputmode="numeric" required name="<?php echo esc_attr($name); ?>[harga]" value="<?php echo esc_attr((string) $plan->price); ?>" aria-label="Harga <?php echo esc_attr($plan->name); ?>"></td>
            <td><input type="text" inputmode="numeric" name="<?php echo esc_attr($name); ?>[diskon]" value="<?php echo esc_attr((string) $plan->salePrice); ?>" aria-label="Harga diskon <?php echo esc_attr($plan->name); ?>"></td>
            <td><input type="checkbox" value="1" name="<?php echo esc_attr($name); ?>[tampil]" <?php checked($plan->isActive); ?> aria-label="Tampilkan <?php echo esc_attr($plan->name); ?>"></td>
        </tr>
        <?php
    }
}
