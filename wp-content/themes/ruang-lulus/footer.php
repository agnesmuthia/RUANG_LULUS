<?php

declare(strict_types=1);

$contact = (string) rl_setting('contact_email');
$operator = (string) rl_setting('operator_name');
$privacy = get_privacy_policy_url();
$terms = get_page_by_path('syarat-layanan');

$instagram = (string) rl_setting('instagram');
$about = get_page_by_path('tentang');

$info = array_filter([
    'Tentang kami' => $about?->post_status === 'publish' ? get_permalink($about) : '',
    'Hubungi kami' => rl_url('kontak'),
    'Kebijakan Privasi' => $privacy,
    'Syarat Layanan' => $terms?->post_status === 'publish' ? get_permalink($terms) : '',
    "Instagram @{$instagram}" => $instagram !== '' ? "https://www.instagram.com/{$instagram}/" : '',
    $contact => $contact !== '' ? "mailto:{$contact}" : '',
]);
$columns = [
    'Belajar' => array_column(array_filter(rl_theme_menu(), static fn (array $item): bool => $item[0] !== 'Hubungi kami'), 1, 0),
    'Panduan CPNS' => rl_guide_links(),
    'Akun' => is_user_logged_in()
        ? ['Dasbor' => rl_url('dasbor'), 'E-book saya' => rl_url('e-book-saya'), 'Profil' => rl_url('profil')]
        : ['Daftar' => rl_url('daftar'), 'Masuk' => rl_url('masuk')],
    'Informasi' => $info,
];
?>
</main>
<footer class="rl-kaki">
    <div class="rl-w">
        <div class="rl-kaki-g">
            <div>
                <div class="rl-logo"><?php rl_theme_svg('logo/logo-horizontal-gelap'); ?></div>
                <p>Belajar Terarah, Persiapan Lebih Terukur.</p>
            </div>
            <?php foreach (array_filter($columns) as $title => $links) : ?>
                <div>
                    <h2 class="rl-kaki-judul"><?php echo esc_html($title); ?></h2>
                    <ul>
                        <?php foreach ($links as $label => $url) : ?>
                            <li><a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
        <small>
            &copy; <?php echo esc_html(wp_date('Y') . ' ' . ($operator !== '' ? $operator : 'Ruang Lulus')); ?>.
            Ruang Lulus bukan bagian dari instansi penyelenggara ujian mana pun.
        </small>
    </div>
</footer>
</div>
<?php wp_footer(); ?>
</body>
</html>
