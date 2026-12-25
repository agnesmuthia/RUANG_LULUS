<?php

/**
 * Kolom voucher di formulir pemesanan. Potongannya dihitung server.
 *
 * @var array{voucher: array{row: object|null, code: string, error: string}} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Vouchers\Vouchers;

defined('ABSPATH') || exit;

$voucher = $data['voucher'];
?>
<section>
    <div class="rl-isian rl-voucher">
        <label for="rl-voucher">Punya kode voucher?</label>
        <div>
            <input type="text" id="rl-voucher" name="voucher" maxlength="30" autocomplete="off" autocapitalize="characters" spellcheck="false"
                value="<?php echo esc_attr($voucher['code']); ?>" aria-describedby="rl-voucher-kabar"<?php echo $voucher['error'] !== '' ? ' aria-invalid="true"' : ''; ?>>
            <button class="rl-btn garis" name="cek_voucher" value="1" formnovalidate>Pakai</button>
        </div>
        <?php if ($voucher['error'] !== '') : ?>
            <p class="rl-salah" id="rl-voucher-kabar" role="alert"><?php echo esc_html($voucher['error']); ?></p>
        <?php elseif ($voucher['row'] !== null) : ?>
            <p class="rl-voucher-pas" id="rl-voucher-kabar" role="status"><?php echo esc_html("{$voucher['code']} terpasang, potongan " . Vouchers::describe($voucher['row']) . '.'); ?></p>
        <?php else : ?>
            <small id="rl-voucher-kabar">Boleh dikosongkan.</small>
        <?php endif; ?>
    </div>
</section>
