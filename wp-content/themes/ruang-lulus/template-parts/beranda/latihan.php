<?php

/** Daftar latihan menurut ujian, memakai kata yang biasa diketik orang. Isinya dari data/kata-kunci.php di plugin. */

declare(strict_types=1);

$groups = rl_keyword_groups();

if ($groups === []) {
    return;
}
?>
<section class="rl-band" id="latihan">
    <div class="rl-w">
        <h2>Latihan soal dan simulasi ujian online</h2>
        <p class="rl-lead">Pilih yang sedang kamu cari. Setiap soal punya pembahasan, jadi kamu tahu alasannya.</p>
        <ul class="rl-latihan">
            <?php foreach ($groups as $group) : ?>
                <li>
                    <div>
                        <h3><?php echo esc_html($group['title']); ?></h3>
                        <p><?php echo esc_html($group['text']); ?></p>
                        <small><?php echo esc_html("{$group['packets']} paket simulasi" . ($group['isFree'] ? ', bisa dicoba gratis' : '')); ?></small>
                    </div>
                    <ul>
                        <?php foreach ($group['links'] as $link) : ?>
                            <li><a href="<?php echo esc_url($link['url']); ?>"><?php echo esc_html($link['phrase']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
