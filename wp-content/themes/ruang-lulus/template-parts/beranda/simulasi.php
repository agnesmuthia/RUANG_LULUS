<?php

declare(strict_types=1);

$cpns = rl_category('asn/cpns');

if ($cpns === null) {
    return;
}

$subtests = [
    ['twk', 'Tes Wawasan Kebangsaan', 'Pancasila, UUD 1945, NKRI, nasionalisme, integritas, dan bela negara.'],
    ['tiu', 'Tes Intelegensia Umum', 'Verbal, numerik, figural, dan penalaran logis.'],
    ['tkp', 'Tes Karakteristik Pribadi', 'Situasi kerja dan pelayanan, lengkap dengan alasan tiap pilihan.'],
];
?>
<section class="rl-band rl-sim" id="simulasi">
    <div class="rl-w">
        <h2>Mulai dari simulasi CPNS</h2>
        <p class="rl-lead">Ini simulasi pertama yang kami siapkan. Kerjakan sekaligus, atau kuatkan satu subtes dulu.</p>
        <div class="rl-sim-g">
            <div class="rl-cat">
                <div>
                    <h3>Simulasi SKD lengkap</h3>
                    <p>Tiga subtes dalam satu sesi, dengan timer, tanda ragu-ragu, dan jawaban yang tersimpan otomatis.</p>
                </div>
                <div class="rl-layar" role="img" aria-label="Contoh layar simulasi dengan nomor soal yang dijawab, ragu-ragu, dan sedang dikerjakan">
                    <header><span>Tes Intelegensia Umum</span><span>Soal 11</span></header>
                    <div class="rl-nomor">
                        <?php foreach (range(1, 24) as $number) : ?>
                            <i class="<?php echo match (true) { $number === 6 => 'r', $number === 11 => 'k', $number < 11 => 'j', default => 'b' }; ?>"><?php echo (int) $number; ?></i>
                        <?php endforeach; ?>
                    </div>
                    <div class="rl-ket">
                        <span><b style="background:var(--rl-navy)"></b>Dijawab</span>
                        <span><b style="background:var(--rl-kuning)"></b>Ragu-ragu</span>
                        <span><b style="box-shadow:inset 0 0 0 2.5px var(--rl-ungu)"></b>Sedang dikerjakan</span>
                    </div>
                </div>
                <div><a class="rl-btn t" href="<?php echo esc_url(rl_url('simulasi')); ?>">Buka simulasi</a></div>
            </div>
            <ul class="rl-sub">
                <?php foreach ($subtests as [$key, $title, $text]) : ?>
                    <li>
                        <?php rl_theme_svg("img/{$key}"); ?>
                        <div>
                            <h3><a href="<?php echo esc_url(rl_category("asn/cpns/{$key}")->url ?? $cpns->url); ?>"><?php echo esc_html($title); ?></a></h3>
                            <p><?php echo esc_html($text); ?></p>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</section>
