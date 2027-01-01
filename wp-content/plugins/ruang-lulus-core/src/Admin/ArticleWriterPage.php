<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Growth\ContentPlan;
use RuangLulus\Core\Growth\SitePages;
use RuangLulus\Core\Growth\TopicIdeas;
use RuangLulus\Core\Store\Ebook;
use RuangLulus\Core\Store\EbookKind;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Store\EbookType;
use RuangLulus\Core\Support\AuditLog;

/** RUANG LULUS > E-book > Tulis artikel SEO: artikel yang mengajak pembacanya mengunduh e-book gratis. */
final class ArticleWriterPage
{
    public const string KEYWORD = '_rl_keyword';
    public const string GIFT = '_rl_gift';

    public static function register(): void
    {
        add_action('admin_post_rl_article_save', self::save(...));
        add_action('admin_enqueue_scripts', static function (string $hook): void {
            if (str_ends_with($hook, '_' . EbooksPage::SLUG) && ($_GET['tampil'] ?? '') === 'tulis') {
                wp_enqueue_script('rl-penulis', plugins_url('assets/penulis.js', RL_CORE_FILE), [], (string) filemtime(RL_CORE_DIR . '/assets/penulis.js'), ['in_footer' => true]);
            }
        });
    }

    public static function render(): void
    {
        $id = absint($_GET['id'] ?? 0);
        $ebook = $id > 0 ? EbookRepository::find($id) : null;
        $old = [];

        echo '<h1>' . ($ebook === null ? 'Tulis artikel SEO' : 'Ubah artikel') . '</h1>';
        $old = Notice::show();
        $value = static fn (string $key, string|int|null $saved): string => (string) ($old[$key] ?? $saved);
        $content = $value('content', $ebook === null ? '' : get_post($ebook->id)?->post_content);
        $keyword = $value('keyword', $ebook === null ? sanitize_text_field(wp_unslash($_GET['kata'] ?? '')) : (string) get_post_meta($ebook->id, self::KEYWORD, true));
        $gifts = array_filter(EbookRepository::published(), static fn (Ebook $gift): bool => $gift->isFree() && ! $gift->isReadingOnly() && $gift->id !== $id);
        $pages = array_values(array_map(
            static fn ($page): array => ['judul' => $page->name, 'url' => $page->url],
            array_filter(SitePages::all(), static fn ($page): bool => $page->postId !== $id || $id === 0),
        ));
        $suggestions = array_unique([...ContentPlan::topics(), ...array_column(TopicIdeas::next(), 'phrase')]);
        ?>
        <p>Isi kata kuncinya dulu, lalu ikuti daftar periksa di sebelah kanan. Tulis dengan pengalaman dan contohmu sendiri. Google menurunkan artikel salinan atau asal jadi.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="rl-form-soal rl-penulis">
            <input type="hidden" name="action" value="rl_article_save">
            <input type="hidden" name="id" value="<?php echo esc_attr((string) $id); ?>">
            <?php wp_nonce_field("rl_article_{$id}"); ?>
            <div class="rl-penulis-isi">
                <p><label for="rl-keyword">Kata kunci</label>
                    <input type="text" id="rl-keyword" name="keyword" maxlength="80" list="rl-kata" required value="<?php echo esc_attr($keyword); ?>">
                    <datalist id="rl-kata"><?php foreach ($suggestions as $phrase) : ?><option value="<?php echo esc_attr($phrase); ?>"></option><?php endforeach; ?></datalist>
                    <small>Yang diketik orang di Google, misalnya "contoh soal TWK". Satu artikel, satu kata kunci.</small></p>
                <p><label for="rl-title">Judul</label>
                    <input type="text" id="rl-title" name="title" required maxlength="190" value="<?php echo esc_attr($value('title', $ebook->title ?? '')); ?>">
                    <span id="rl-saran-judul"></span></p>
                <p><label for="rl-summary">Deskripsi di hasil pencarian</label>
                    <textarea id="rl-summary" name="summary" rows="2" maxlength="160"><?php echo esc_textarea($value('summary', $ebook->summary ?? '')); ?></textarea></p>
                <div class="rl-baris">
                    <p><label for="rl-term_id">Untuk ujian</label>
                        <?php wp_dropdown_categories([
                            'taxonomy' => CategoryTaxonomy::NAME, 'name' => 'term_id', 'id' => 'rl-term_id', 'hide_empty' => false, 'hierarchical' => true, 'depth' => 2,
                            'selected' => (int) $value('term_id', $ebook?->category()?->id), 'show_option_none' => 'Umum', 'option_none_value' => 0,
                        ]); ?></p>
                    <p><label for="rl-gift">E-book gratis yang ditawarkan</label>
                        <select id="rl-gift" name="gift">
                            <option value="0">Pilih otomatis dari ujian yang sama</option>
                            <?php foreach ($gifts as $gift) : ?>
                                <option value="<?php echo esc_attr((string) $gift->id); ?>"<?php selected((int) $value('gift', $ebook === null ? 0 : (int) get_post_meta($ebook->id, self::GIFT, true)), $gift->id); ?>><?php echo esc_html($gift->title); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small><?php echo $gifts === [] ? 'Belum ada e-book gratis yang terbit. Buat dulu lewat Tambah e-book, harga 0 dengan file PDF.' : 'Tampil sebagai kotak unduh di akhir artikel.'; ?></small></p>
                </div>
                <p><button type="button" class="button" id="rl-kerangka">Isi kerangka artikel</button> <small>Hanya menambah judul bagian. Isinya kamu yang tulis.</small></p>
                <?php wp_editor($content, 'rl-content', ['textarea_name' => 'content', 'textarea_rows' => 22, 'media_buttons' => true]); ?>
                <p class="submit">
                    <button class="button" name="status" value="draft">Simpan draf</button>
                    <button class="button button-primary" name="status" value="publish">Terbitkan</button>
                    <?php if ($ebook?->isPublished) : ?><a class="button" href="<?php echo esc_url($ebook->url); ?>">Lihat di situs</a><?php endif; ?>
                    <a class="button" href="<?php echo esc_url(Menu::url(EbooksPage::SLUG)); ?>">Kembali</a>
                </p>
            </div>
            <div class="rl-penulis-samping">
                <div class="card">
                    <h2>Daftar periksa SEO</h2>
                    <p id="rl-nilai" aria-live="polite"></p>
                    <ul id="rl-periksa" class="rl-checklist"></ul>
                </div>
                <div class="card">
                    <h2>Saran artikel terkait</h2>
                    <p>Tautkan dua atau tiga halaman yang berhubungan. Tombol <strong>Sisipkan</strong> menaruh tautannya di akhir tulisan.</p>
                    <ul id="rl-terkait"></ul>
                </div>
            </div>
            <script type="application/json" id="rl-halaman"><?php echo wp_json_encode($pages, JSON_HEX_TAG); ?></script>
        </form>
        <?php
    }

    public static function save(): void
    {
        $id = absint($_POST['id'] ?? 0);
        Menu::authorize(Capability::ManageSettings, "rl_article_{$id}");

        $input = wp_unslash($_POST);
        $current = $id > 0 ? EbookRepository::find($id) : null;
        $title = trim(sanitize_text_field((string) ($input['title'] ?? '')));
        $keyword = trim(sanitize_text_field((string) ($input['keyword'] ?? '')));
        $content = wp_kses_post((string) ($input['content'] ?? ''));

        if ($title === '' || $keyword === '' || ($id > 0 && ($current === null || $current->kind !== EbookKind::Article))) {
            unset($input['_wpnonce'], $input['action']);
            Notice::flash('Artikel belum disimpan. Isi judul dan kata kuncinya.', true, [], $input);
            self::go($id);
        }

        $wantsPublish = ($input['status'] ?? '') === 'publish';
        $isPublished = $wantsPublish && trim(wp_strip_all_tags($content)) !== '';
        $id = (int) wp_insert_post(wp_slash([
            'ID' => $id,
            'post_type' => EbookType::NAME,
            'post_title' => $title,
            'post_excerpt' => sanitize_textarea_field((string) ($input['summary'] ?? '')),
            'post_content' => $content,
            'post_status' => $isPublished ? 'publish' : 'draft',
            // Alamat yang sudah dibagikan tidak ikut berubah saat judulnya diganti.
            'post_name' => ($current->slug ?? '') !== '' ? $current->slug : sanitize_title($title),
            'comment_status' => 'closed',
        ]));

        if ($id === 0) {
            Notice::flash('Artikel belum tersimpan. Coba lagi.', true, [], $input);
            self::go(0);
        }

        $termId = absint($input['term_id'] ?? 0);
        wp_set_object_terms($id, $termId > 0 ? [$termId] : [], CategoryTaxonomy::NAME);
        // File atau tautan jualan yang mungkin sudah ada tetap dipertahankan.
        update_post_meta($id, Ebook::META, wp_slash([...Ebook::DEFAULTS, ...(array) (get_post_meta($id, Ebook::META, true) ?: []), 'kind' => EbookKind::Article->value]));
        update_post_meta($id, self::KEYWORD, wp_slash($keyword));
        update_post_meta($id, self::GIFT, absint($input['gift'] ?? 0));
        AuditLog::record('article_saved', 'ebook', $id, $isPublished ? 'terbit' : 'draf');
        Notice::flash(match (true) {
            $isPublished => 'Artikel terbit. Bagikan lewat menu Tumbuhkan pengunjung.',
            $wantsPublish => 'Disimpan sebagai draf, karena tulisannya masih kosong.',
            default => 'Draf disimpan.',
        }, $wantsPublish && ! $isPublished);
        self::go($id);
    }

    private static function go(int $id): never
    {
        wp_safe_redirect(Menu::url(EbooksPage::SLUG, array_filter(['tampil' => 'tulis', 'id' => $id])));
        exit;
    }
}
