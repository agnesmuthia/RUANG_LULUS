<?php

declare(strict_types=1);

$steps = [
    ['Ukur', 'Pre-test singkat menunjukkan titik awalmu.', '#C9BEFF', '#17195C'],
    ['Pahami', 'Materi dipilih dari bagian yang masih lemah.', '#A08CF8', '#17195C'],
    ['Latih', 'Soal bertahap dari dasar sampai lanjutan.', '#6B4EF0', '#fff'],
    ['Simulasikan', 'Kerjakan dengan timer dan navigasi seperti ujian.', '#4A2FCB', '#fff'],
    ['Evaluasi', 'Lihat kesalahan, lalu ulangi yang perlu.', '#21D4C2', '#17195C'],
];
$promises = [
    'Pembahasan di setiap soal' => 'Bukan hanya kunci jawaban, tetapi juga alasan pilihan lain keliru.',
    'Sumber dan tahun acuan terlihat' => 'Setiap materi mencantumkan rujukan resmi dan tanggal pemeriksaannya.',
    'Bisa dimulai gratis' => 'Coba sampel soal dan simulasi terbatas sebelum memilih paket.',
];
?>
<section class="rl-band" id="cara">
    <div class="rl-w">
        <h2>Naik satu anak tangga setiap kali belajar</h2>
        <p class="rl-lead">Kamu selalu tahu langkah berikutnya, jadi waktu belajar tidak habis untuk memilih materi.</p>
        <ol class="rl-tangga">
            <?php foreach ($steps as $index => [$title, $text, $color, $ink]) : ?>
                <li style="<?php echo esc_attr("--c:{$color};--k:{$ink};--h:" . (40 + $index * 44) . 'px'); ?>">
                    <b aria-hidden="true"><?php echo (int) ($index + 1); ?></b>
                    <div><h3><?php echo esc_html($title); ?></h3><p><?php echo esc_html($text); ?></p></div>
                </li>
            <?php endforeach; ?>
        </ol>
        <ul class="rl-janji">
            <?php foreach ($promises as $title => $text) : ?>
                <li><h3><?php echo esc_html($title); ?></h3><p><?php echo esc_html($text); ?></p></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
