<?php

/**
 * Tombol di akhir materi menuju bidang berikutnya. Bidang yang materinya belum terbit dilewati, jadi tombolnya tidak pernah menuju halaman kosong.
 *
 * @var array{exam: RuangLulus\Core\Catalog\Category, fields: list<RuangLulus\Core\Catalog\Category>, currentId: int, url: Closure(RuangLulus\Core\Catalog\Category): string} $data `fields` hanya bidang yang sudah punya materi.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

['exam' => $exam, 'fields' => $fields, 'currentId' => $currentId, 'url' => $url] = $data;
$position = array_search($currentId, array_column($fields, 'id'), true);
$next = $position === false ? null : $fields[$position + 1] ?? null;

if ($next === null) {
    return;
}
?>
<a class="rl-btn" href="<?php echo esc_url($url($next)); ?>"><?php echo esc_html($currentId === $exam->id ? 'Lanjutkan materi lengkap sesuai kisi-kisi' : "Lanjut ke materi {$next->name}"); ?></a>
