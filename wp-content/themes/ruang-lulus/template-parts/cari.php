<?php

/**
 * Kolom pencarian ujian. Tanpa JavaScript, formulir tetap membuka halaman hasil.
 *
 * @var array{query?: string, shortcuts?: list<string>} $args
 */

declare(strict_types=1);

?>
<form class="rl-cari" role="search" action="<?php echo esc_url(rl_url('ruang')); ?>" data-rl-cari>
    <label for="rl-cari">Mau persiapan ujian apa?</label>
    <div class="rl-cari-k">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#6B4EF0" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 5 5"/></svg>
        <input id="rl-cari" name="cari" type="search" autocomplete="off" maxlength="80" placeholder="Contoh: CPNS, UTBK, LPDP" value="<?php echo esc_attr($args['query'] ?? ''); ?>">
        <button class="rl-btn" type="submit">Cari</button>
        <div class="rl-hasil" aria-live="polite" hidden></div>
    </div>
    <?php if (! empty($args['shortcuts'])) : ?>
        <div class="rl-pintas">
            <?php foreach ($args['shortcuts'] as $shortcut) : ?>
                <button type="submit" name="cari" value="<?php echo esc_attr($shortcut); ?>"><?php echo esc_html($shortcut); ?></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</form>
