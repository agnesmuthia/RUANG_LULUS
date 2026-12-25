<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use DateTimeImmutable;
use DateTimeZone;
use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Store\Pricing;
use RuangLulus\Core\Support\AuditLog;
use RuangLulus\Core\Support\Time;
use RuangLulus\Core\Vouchers\Vouchers;
use RuangLulus\Core\Vouchers\VoucherScope;

/** Halaman RUANG LULUS > Voucher. */
final class VouchersPage
{
    public const string SLUG = 'rl-voucher';

    public static function register(): void
    {
        add_action('admin_post_rl_voucher', self::save(...));
        add_action('admin_post_rl_voucher_toggle', self::toggle(...));
    }

    public static function render(): void
    {
        $vouchers = Vouchers::all();
        ?>
        <div class="wrap rl-admin">
            <h1>Voucher</h1>
            <?php
            $old = Notice::show();
            $value = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $default);
            ?>
            <p>Setiap akun hanya bisa memakai satu voucher satu kali. Potongannya dihitung server dari harga setelah diskon, dan sisa bayarnya minimal Rp1.000.</p>
            <table class="widefat striped">
                <thead><tr><th>Kode</th><th>Potongan</th><th>Berlaku untuk</th><th>Terpakai</th><th>Masa berlaku</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php if ($vouchers === []) : ?>
                        <tr><td colspan="7">Belum ada voucher.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($vouchers as $voucher) : ?>
                        <?php $isOver = $voucher->ends_at !== null && $voucher->ends_at <= Time::now(); ?>
                        <tr>
                            <td><strong><?php echo esc_html($voucher->code); ?></strong></td>
                            <td><?php echo esc_html(Vouchers::describe($voucher)); ?></td>
                            <td><?php echo esc_html(VoucherScope::from($voucher->scope)->label()); ?></td>
                            <td><?php echo esc_html(Vouchers::used((int) $voucher->id) . ((int) $voucher->quota > 0 ? " dari {$voucher->quota}" : ' kali')); ?></td>
                            <td><?php echo esc_html(implode(', ', array_filter([
                                $voucher->starts_at === null ? '' : 'mulai ' . Time::show($voucher->starts_at, 'j M Y H.i'),
                                $voucher->ends_at === null ? '' : 'sampai ' . Time::show($voucher->ends_at, 'j M Y H.i'),
                            ])) ?: 'Tanpa batas waktu'); ?></td>
                            <td><?php echo esc_html($isOver ? 'Sudah berakhir' : ($voucher->is_active ? 'Aktif' : 'Dimatikan')); ?></td>
                            <td>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="rl_voucher_toggle">
                                    <input type="hidden" name="id" value="<?php echo esc_attr($voucher->id); ?>">
                                    <?php wp_nonce_field('rl_voucher_toggle'); ?>
                                    <button class="button"><?php echo $voucher->is_active ? 'Matikan' : 'Aktifkan'; ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <form class="card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <h2>Buat voucher</h2>
                <input type="hidden" name="action" value="rl_voucher">
                <?php wp_nonce_field('rl_voucher'); ?>
                <p><label for="rl-code">Kode</label><br>
                    <input type="text" id="rl-code" name="code" required minlength="3" maxlength="20" pattern="[A-Za-z0-9]+" placeholder="BELAJAR20" value="<?php echo esc_attr($value('code')); ?>"><br>
                    <small>Huruf dan angka saja, 3 sampai 20 karakter.</small></p>
                <p><label for="rl-value">Potongan</label><br>
                    <input type="text" class="small-text" id="rl-value" name="value" inputmode="numeric" required value="<?php echo esc_attr($value('value')); ?>">
                    <select name="kind" aria-label="Jenis potongan">
                        <option value="percent">persen</option>
                        <option value="amount"<?php selected($value('kind'), 'amount'); ?>>rupiah</option>
                    </select></p>
                <p><label for="rl-scope">Berlaku untuk</label><br>
                    <select id="rl-scope" name="scope">
                        <?php foreach (VoucherScope::cases() as $scope) : ?>
                            <option value="<?php echo esc_attr($scope->value); ?>"<?php selected($value('scope'), $scope->value); ?>><?php echo esc_html($scope->label()); ?></option>
                        <?php endforeach; ?>
                    </select></p>
                <p><label for="rl-quota">Kuota pemakaian</label><br>
                    <input class="small-text" type="number" min="0" max="100000" id="rl-quota" name="quota" value="<?php echo esc_attr($value('quota', '0')); ?>"> <small>Isi 0 bila tidak dibatasi.</small></p>
                <p><label for="rl-starts">Mulai berlaku (boleh kosong)</label><br>
                    <input type="datetime-local" id="rl-starts" name="starts_at" value="<?php echo esc_attr($value('starts_at')); ?>"></p>
                <p><label for="rl-ends">Berakhir (boleh kosong)</label><br>
                    <input type="datetime-local" id="rl-ends" name="ends_at" value="<?php echo esc_attr($value('ends_at')); ?>"></p>
                <button class="button button-primary">Buat voucher</button>
            </form>
        </div>
        <?php
    }

    public static function save(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_voucher');

        $input = array_map(static fn (mixed $value): string => is_string($value) ? sanitize_text_field($value) : '', wp_unslash($_POST));
        $code = Vouchers::clean($input['code'] ?? '');
        $kind = ($input['kind'] ?? '') === 'amount' ? 'amount' : 'percent';
        $value = PlansPage::amount($input['value'] ?? '') ?? 0;
        $starts = self::toUtc($input['starts_at'] ?? '');
        $ends = self::toUtc($input['ends_at'] ?? '');
        $errors = array_keys(array_filter([
            'Kode harus 3 sampai 20 huruf atau angka.' => preg_match(Vouchers::CODE, $code) !== 1,
            'Kode ini sudah dipakai voucher lain.' => Vouchers::findByCode($code) !== null,
            'Potongan persen harus 1 sampai ' . Pricing::HIGHEST . '.' => $kind === 'percent' && ($value < 1 || $value > Pricing::HIGHEST),
            'Potongan rupiah minimal Rp500.' => $kind === 'amount' && $value < 500,
            'Waktu berakhir harus setelah waktu mulai dan belum lewat.' => $ends !== null && $ends <= max($starts ?? '', Time::now()),
        ]));

        if ($errors !== []) {
            Notice::flash('Voucher belum dibuat.', true, $errors, $input);
        } else {
            $id = Vouchers::save([
                'code' => $code,
                'kind' => $kind,
                'value' => $value,
                'scope' => (VoucherScope::tryFrom($input['scope'] ?? '') ?? VoucherScope::All)->value,
                'quota' => min(100_000, absint($input['quota'] ?? 0)),
                'starts_at' => $starts,
                'ends_at' => $ends,
                'is_active' => 1,
            ]);
            AuditLog::record('voucher_created', 'voucher', $id, "{$code}, {$kind} {$value}");
            Notice::flash("Voucher {$code} sudah aktif.");
        }

        wp_safe_redirect(Menu::url(self::SLUG));
        exit;
    }

    public static function toggle(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_voucher_toggle');

        $voucher = Vouchers::find(absint($_POST['id'] ?? 0));

        if ($voucher !== null) {
            $isActive = $voucher->is_active ? 0 : 1;
            Vouchers::save(['is_active' => $isActive], (int) $voucher->id);
            AuditLog::record('voucher_toggled', 'voucher', (int) $voucher->id, $isActive ? 'aktif' : 'mati');
            Notice::flash("Voucher {$voucher->code} " . ($isActive ? 'diaktifkan.' : 'dimatikan. Pesanan yang sudah dibuat tidak berubah.'));
        }

        wp_safe_redirect(Menu::url(self::SLUG));
        exit;
    }

    private static function toUtc(string $local): ?string
    {
        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $local, wp_timezone());

        return $date ? $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:00') : null;
    }
}
