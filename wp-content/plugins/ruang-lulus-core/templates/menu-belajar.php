<?php

/** @var array{active?: string} $data */

declare(strict_types=1);

use RuangLulus\Core\Assistant\AssistantSettings;
use RuangLulus\Core\Front\Pages;

defined('ABSPATH') || exit;

$links = ['dasbor' => 'Dasbor', 'perkembangan' => 'Perkembangan', 'jalur-belajar' => 'Jalur belajar', 'soal-tersimpan' => 'Soal tersimpan', 'laporan-belajar' => 'Laporan', 'pencapaian' => 'Pencapaian', 'papan-peringkat' => 'Peringkat', 'hasil' => 'Riwayat', 'e-book-saya' => 'E-book'];

if (AssistantSettings::isAvailable()) {
    $links['asisten'] = 'Asisten';
}
?>
<nav class="rl-menu-belajar" aria-label="Halaman belajarmu">
    <?php foreach ($links as $page => $title) : ?>
        <a href="<?php echo esc_url(Pages::url($page)); ?>"<?php echo $page === ($data['active'] ?? '') ? ' aria-current="page"' : ''; ?>><?php echo esc_html($title); ?></a>
    <?php endforeach; ?>
</nav>
