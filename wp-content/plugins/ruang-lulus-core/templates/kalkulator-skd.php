<?php

/** Kalkulator nilai SKD. Hitungannya di assets/kalkulator.js, angka resminya dari data/skd-cpns.php. */

declare(strict_types=1);

use RuangLulus\Core\Guide\CivilGuide;

defined('ABSPATH') || exit;

['sections' => $sections, 'special' => $special] = CivilGuide::facts();
wp_enqueue_script_module('rl-kalkulator', plugins_url('assets/kalkulator.js', RL_CORE_FILE), [], (string) filemtime(RL_CORE_DIR . '/assets/kalkulator.js'));
?>
<form class="rl-kalkulator" id="hitung-nilai" data-rl-kalkulator novalidate>
    <h2>Hitung nilai SKD</h2>
    <p>Isi nilai tryout-mu, lalu lihat apakah sudah melewati passing grade.</p>
    <div class="rl-kalkulator-isian">
        <?php foreach ($sections as $slug => $section) : ?>
            <p>
                <label for="rl-nilai-<?php echo esc_attr($slug); ?>">Nilai <?php echo esc_html($section['name']); ?></label>
                <input type="number" inputmode="numeric" id="rl-nilai-<?php echo esc_attr($slug); ?>" name="<?php echo esc_attr($slug); ?>" min="0" max="<?php echo esc_attr((string) CivilGuide::maximum($slug)); ?>" step="<?php echo $slug === 'tkp' ? '1' : '5'; ?>" data-nama="<?php echo esc_attr($section['name']); ?>" data-ambang="<?php echo esc_attr((string) $section['threshold']); ?>" aria-describedby="rl-batas-<?php echo esc_attr($slug); ?>">
                <small id="rl-batas-<?php echo esc_attr($slug); ?>">0 sampai <?php echo esc_html((string) CivilGuide::maximum($slug)); ?></small>
            </p>
        <?php endforeach; ?>
    </div>
    <p>
        <label for="rl-formasi">Jenis kebutuhan</label>
        <select id="rl-formasi" name="formasi">
            <option value="">Umum</option>
            <?php foreach ($special as $group) : ?>
                <option data-total="<?php echo esc_attr((string) $group['total']); ?>" data-tiu="<?php echo esc_attr((string) $group['tiu']); ?>"><?php echo esc_html($group['name']); ?></option>
            <?php endforeach; ?>
        </select>
    </p>
    <button class="rl-btn t">Hitung</button>
    <div class="rl-kalkulator-hasil" role="status" data-hasil hidden></div>
    <noscript><p>Kalkulator ini membutuhkan JavaScript.</p></noscript>
</form>
