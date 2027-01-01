<?php

declare(strict_types=1);

namespace RuangLulus\Core\Admin;

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Store\Ebook;
use RuangLulus\Core\Store\EbookKind;
use RuangLulus\Core\Store\EbookRepository;
use RuangLulus\Core\Store\EbookType;
use RuangLulus\Core\Store\Library;
use RuangLulus\Core\Store\Pricing;
use RuangLulus\Core\Store\PrivateFiles;
use RuangLulus\Core\Support\AuditLog;
use RuntimeException;

/** Halaman RUANG LULUS > E-book: isi toko, harga, file, dan pemiliknya. */
final class EbooksPage
{
    public const string SLUG = 'rl-ebook';

    private const array COVER_TYPES = ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public static function register(): void
    {
        add_action('admin_post_rl_ebook_save', self::save(...));
        add_action('admin_post_rl_ebook_discount', self::discount(...));
        add_action('admin_post_rl_ebook_owner', self::owner(...));
    }

    public static function render(): void
    {
        echo '<div class="wrap rl-admin">';

        match ($_GET['tampil'] ?? '') {
            'tambah' => self::form(null),
            'ubah' => self::form(EbookRepository::find(absint($_GET['id'] ?? 0))),
            'tulis' => ArticleWriterPage::render(),
            default => self::list(),
        };

        echo '</div>';
    }

    public static function save(): void
    {
        $id = absint($_POST['id'] ?? 0);
        Menu::authorize(Capability::ManageSettings, "rl_ebook_{$id}");

        $input = wp_unslash($_POST);
        $current = EbookRepository::find($id);
        $text = static fn (string $key): string => trim(sanitize_text_field((string) ($input[$key] ?? '')));
        $price = PlansPage::amount($input['price'] ?? '') ?? 0;
        $sale = PlansPage::amount($input['sale_price'] ?? '');
        $lynk = sanitize_url($text('lynk_url'), ['https']);
        $file = $current === null ? [] : ['file' => $current->file, 'file_name' => $current->fileName, 'file_size' => $current->fileSize];
        $kind = EbookKind::tryFrom($text('kind')) ?? EbookKind::Ebook;
        $content = wp_kses_post((string) ($input['content'] ?? ''));
        $errors = array_keys(array_filter([
            'E-book ini sudah tidak ada.' => $id > 0 && $current === null,
            'Judul belum diisi.' => $text('title') === '',
            'Harga minimal Rp1.000, atau 0 untuk e-book gratis.' => $price > 0 && $price < Pricing::LOWEST_DUE,
            'Harga diskon harus di bawah harga biasa dan minimal Rp1.000.' => $sale !== null && ($sale < Pricing::LOWEST_DUE || $sale >= $price),
            'Tautan Lynk.id harus diawali https://lynk.id/.' => $text('lynk_url') !== '' && preg_match('~^https://(www\.)?lynk\.id/.+~', $lynk) !== 1,
        ]));

        if ($errors === [] && self::hasUpload('file')) {
            try {
                $file = PrivateFiles::store($_FILES['file']);
            } catch (RuntimeException $error) {
                $errors[] = $error->getMessage();
            }
        }

        if ($errors !== []) {
            unset($input['_wpnonce'], $input['action']);
            Notice::flash('E-book belum disimpan. Pilih lagi filenya sebelum menyimpan.', true, $errors, $input);
            self::go($id > 0 ? ['tampil' => 'ubah', 'id' => $id] : ['tampil' => 'tambah']);
        }

        $warnings = [];
        $previewId = empty($input['hapus_contoh']) ? ($current->previewId ?? 0) : 0;

        if (self::hasUpload('preview')) {
            $uploaded = self::media('preview', ['pdf' => 'application/pdf']);
            is_wp_error($uploaded) ? $warnings[] = 'Contoh halaman harus berupa PDF.' : $previewId = $uploaded;
        }

        $wantsPublish = ($input['status'] ?? '') === 'publish';
        $hasFile = PrivateFiles::path($file['file'] ?? '') !== null;
        // Artikel boleh terbit tanpa file, asalkan ada tulisannya.
        $isArticle = $kind === EbookKind::Article && trim(wp_strip_all_tags($content)) !== '';
        $isPublished = $wantsPublish && ($lynk !== '' || $hasFile || $isArticle);

        if ($kind === EbookKind::Article && ! $hasFile && $lynk === '') {
            [$price, $sale] = [0, null];
        }

        if ($wantsPublish && ! $isPublished) {
            $warnings[] = 'Disimpan sebagai draf, karena belum ada file atau tautan Lynk.id. Untuk artikel tanpa file, isi tulisannya.';
        }

        $id = (int) wp_insert_post(wp_slash([
            'ID' => $id,
            'post_type' => EbookType::NAME,
            'post_title' => $text('title'),
            'post_excerpt' => sanitize_textarea_field((string) ($input['summary'] ?? '')),
            'post_content' => $content,
            'post_status' => $isPublished ? 'publish' : 'draft',
            // Alamat yang sudah dibagikan tidak ikut berubah saat judulnya diganti.
            'post_name' => ($current->slug ?? '') !== '' ? $current->slug : sanitize_title($text('title')),
            'comment_status' => 'closed',
        ]));
        $termId = absint($input['term_id'] ?? 0);
        wp_set_object_terms($id, $termId > 0 ? [$termId] : [], CategoryTaxonomy::NAME);
        update_post_meta($id, Ebook::META, wp_slash([
            ...Ebook::DEFAULTS,
            ...$file,
            'price' => $price,
            'sale_price' => $sale,
            'lynk_url' => $lynk,
            'pages' => min(9999, absint($input['pages'] ?? 0)),
            'contents' => sanitize_textarea_field((string) ($input['contents'] ?? '')),
            'preview_id' => $previewId,
            'pro_free' => empty($input['pro_free']) ? 0 : 1,
            'kind' => $kind->value,
            'subject' => mb_substr($text('subject'), 0, 60),
        ]));

        // File lama dihapus setelah penggantinya tersimpan.
        if ($current !== null && $current->file !== '' && $current->file !== ($file['file'] ?? '')) {
            PrivateFiles::delete($current->file);
        }

        if (self::hasUpload('cover')) {
            $cover = self::media('cover', self::COVER_TYPES);
            is_wp_error($cover) ? $warnings[] = 'Sampul harus berupa JPG, PNG, atau WebP.' : set_post_thumbnail($id, $cover);
        } elseif (! empty($input['hapus_sampul'])) {
            delete_post_thumbnail($id);
        }

        AuditLog::record('ebook_saved', 'ebook', $id, "harga {$price}, diskon " . ($sale ?? 'tidak ada') . ', ' . ($isPublished ? 'terbit' : 'draf'));
        Notice::flash($warnings === [] ? 'E-book disimpan.' : 'E-book disimpan, tetapi ada yang perlu dilengkapi.', $warnings !== [], $warnings);
        self::go(['tampil' => 'ubah', 'id' => $id]);
    }

    public static function discount(): void
    {
        Menu::authorize(Capability::ManageSettings, 'rl_ebook_discount');
        Pricing::save(absint($_POST['premium'] ?? 0), absint($_POST['pro'] ?? 0));
        AuditLog::record('ebook_discount', detail: 'Premium ' . Pricing::percentFor(Tier::Premium) . '%, Pro ' . Pricing::percentFor(Tier::Pro) . '%');
        Notice::flash('Diskon member disimpan.');
        self::go([]);
    }

    /** Untuk pembeli dari Lynk.id, hadiah, atau perbaikan. */
    public static function owner(): void
    {
        $id = absint($_POST['id'] ?? 0);
        Menu::authorize(Capability::ManageSettings, "rl_ebook_owner_{$id}");

        $user = get_user_by('email', sanitize_email(wp_unslash($_POST['email'] ?? '')));
        $ebook = EbookRepository::find($id);

        if ($user === false || $ebook === null) {
            Notice::flash('Akun dengan email itu tidak ditemukan. Minta pembelinya mendaftar dulu.', true);
        } elseif (($_POST['task'] ?? '') === 'cabut') {
            Library::revoke($user->ID, $id);
            Notice::flash("{$ebook->title} dicabut dari akun {$user->display_name}.");
        } else {
            Library::give($user->ID, $id, 'admin');
            Notice::flash("{$ebook->title} sekarang ada di akun {$user->display_name}.");
        }

        self::go(['tampil' => 'ubah', 'id' => $id]);
    }

    private static function list(): void
    {
        $ebooks = EbookRepository::all();
        $owners = Library::counts();
        ?>
        <h1 class="wp-heading-inline">E-book</h1>
        <a class="page-title-action" href="<?php echo esc_url(Menu::url(self::SLUG, ['tampil' => 'tambah'])); ?>">Tambah e-book</a>
        <a class="page-title-action" href="<?php echo esc_url(Menu::url(self::SLUG, ['tampil' => 'tulis'])); ?>">Tulis artikel SEO</a>
        <hr class="wp-header-end">
        <?php Notice::show(); ?>
        <p>E-book terbit tampil di <a href="<?php echo esc_url(EbookType::url()); ?>">halaman toko</a> dan di beranda. <strong>Harga 0 berarti gratis: siapa saja bisa mengunduhnya tanpa akun.</strong> Yang berbayar hanya bisa diunduh akun yang memilikinya.</p>
        <table class="widefat striped">
            <thead><tr><th>Judul</th><th>Jenis</th><th>Harga</th><th>Dijual lewat</th><th>Pemilik</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php if ($ebooks === []) : ?>
                    <tr><td colspan="7">Belum ada e-book.</td></tr>
                <?php endif; ?>
                <?php foreach ($ebooks as $ebook) : ?>
                    <?php $isMissing = $ebook->file !== '' && PrivateFiles::path($ebook->file) === null; ?>
                    <tr>
                        <td><strong><?php echo esc_html($ebook->title); ?></strong><br><?php echo esc_html(implode(', ', array_filter([$ebook->category()->name ?? 'Umum', $ebook->subject]))); ?></td>
                        <td><?php echo esc_html($ebook->kind->label()); ?></td>
                        <td><?php echo esc_html($ebook->priceLabel()); ?></td>
                        <td><?php echo $ebook->lynkUrl !== '' ? 'Lynk.id' : 'Situs ini'; ?></td>
                        <td><?php echo esc_html(number_format_i18n($owners[$ebook->id] ?? 0)); ?></td>
                        <td><?php echo $ebook->isPublished ? 'Terbit' : 'Draf'; ?><?php echo $isMissing ? '<br><span class="rl-badge">Filenya hilang, unggah lagi</span>' : ''; ?></td>
                        <td><a class="button" href="<?php echo esc_url(Menu::url(self::SLUG, ['tampil' => $ebook->isReadingOnly() ? 'tulis' : 'ubah', 'id' => $ebook->id])); ?>">Ubah</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <form class="card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <h2>Diskon e-book untuk member</h2>
            <p>Dalam persen, berlaku untuk e-book yang dijual lewat situs ini. Isi 0 bila tidak ada diskon.</p>
            <input type="hidden" name="action" value="rl_ebook_discount">
            <?php wp_nonce_field('rl_ebook_discount'); ?>
            <?php foreach (['premium' => Tier::Premium, 'pro' => Tier::Pro] as $key => $tier) : ?>
                <p><label for="rl-diskon-<?php echo esc_attr($key); ?>"><?php echo esc_html($tier->label()); ?></label><br>
                    <input class="small-text" type="number" min="0" max="<?php echo esc_attr((string) Pricing::HIGHEST); ?>" id="rl-diskon-<?php echo esc_attr($key); ?>" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr((string) Pricing::percentFor($tier)); ?>"> %</p>
            <?php endforeach; ?>
            <button class="button button-primary">Simpan diskon</button>
        </form>
        <p class="description">
            <?php echo esc_html('File e-book disimpan di: ' . PrivateFiles::folder() . '. ' . (PrivateFiles::isInsideSite()
                ? 'Hosting ini tidak mengizinkan folder di luar situs, jadi nama filenya diacak dan aksesnya ditutup.'
                : 'Folder ini berada di luar situs, jadi ikutkan sendiri saat membuat cadangan atau pindah hosting.')); ?>
        </p>
        <?php
    }

    private static function form(?Ebook $ebook): void
    {
        $post = $ebook === null ? null : get_post($ebook->id);
        echo '<h1>' . ($ebook === null ? 'Tambah e-book' : 'Ubah e-book') . '</h1>';
        $old = Notice::show();
        $value = static fn (string $key, string|int|null $saved): string => (string) ($old[$key] ?? $saved);
        $cover = $ebook === null ? false : get_the_post_thumbnail_url($ebook->id, 'medium');
        ?>
        <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="rl-form-soal">
            <input type="hidden" name="action" value="rl_ebook_save">
            <input type="hidden" name="id" value="<?php echo esc_attr((string) ($ebook->id ?? 0)); ?>">
            <?php wp_nonce_field('rl_ebook_' . ($ebook->id ?? 0)); ?>
            <div class="rl-baris">
                <p><label for="rl-title">Judul</label>
                    <input type="text" id="rl-title" name="title" required maxlength="190" value="<?php echo esc_attr($value('title', $ebook->title ?? '')); ?>"></p>
                <p><label for="rl-term_id">Untuk ujian</label>
                    <?php
                    wp_dropdown_categories([
                        'taxonomy' => CategoryTaxonomy::NAME, 'name' => 'term_id', 'id' => 'rl-term_id', 'hide_empty' => false, 'hierarchical' => true, 'depth' => 2,
                        'selected' => (int) $value('term_id', $ebook?->category()?->id), 'show_option_none' => 'Umum', 'option_none_value' => 0,
                    ]);
                    ?></p>
            </div>
            <div class="rl-baris">
                <p><label for="rl-kind">Jenis</label>
                    <select id="rl-kind" name="kind">
                        <?php foreach (EbookKind::cases() as $kind) : ?>
                            <option value="<?php echo esc_attr($kind->value); ?>"<?php selected($value('kind', $ebook->kind->value ?? 'ebook'), $kind->value); ?>><?php echo esc_html($kind->label()); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small>Artikel boleh terbit tanpa file.</small></p>
                <p><label for="rl-subject">Mata pelajaran atau topik</label>
                    <input type="text" id="rl-subject" name="subject" maxlength="60" placeholder="Contoh: Matematika kelas X" value="<?php echo esc_attr($value('subject', $ebook->subject ?? '')); ?>">
                    <small>Boleh dikosongkan.</small></p>
            </div>
            <p><label for="rl-summary">Ringkasan</label>
                <textarea id="rl-summary" name="summary" rows="2" maxlength="300"><?php echo esc_textarea($value('summary', $ebook->summary ?? '')); ?></textarea>
                <small>Satu atau dua kalimat. Tampil di bawah judul dan di hasil pencarian Google.</small></p>
            <p><label for="rl-content">Tulisan atau deskripsi</label></p>
            <?php wp_editor($value('content', $post->post_content ?? ''), 'rl-content', ['textarea_name' => 'content', 'media_buttons' => true, 'textarea_rows' => 18]); ?>
            <p><label for="rl-contents">Daftar isi</label>
                <textarea id="rl-contents" name="contents" rows="8"><?php echo esc_textarea($value('contents', implode("\n", $ebook->contents ?? []))); ?></textarea>
                <small>Satu bab per baris, tanpa nomor.</small></p>

            <h2>Harga dan penjualan</h2>
            <div class="rl-baris">
                <p><label for="rl-price">Harga (Rp)</label>
                    <input type="text" id="rl-price" name="price" inputmode="numeric" required value="<?php echo esc_attr($value('price', $ebook->price ?? 0)); ?>">
                    <small>Biarkan 0 untuk berbagi gratis: siapa saja bisa mengunduh tanpa akun.</small></p>
                <p><label for="rl-sale_price">Harga diskon (Rp)</label>
                    <input type="text" id="rl-sale_price" name="sale_price" inputmode="numeric" value="<?php echo esc_attr($value('sale_price', $ebook?->salePrice)); ?>">
                    <small>Kosongkan bila tidak ada diskon.</small></p>
                <p><label for="rl-pages">Jumlah halaman</label>
                    <input id="rl-pages" name="pages" type="number" min="0" max="9999" value="<?php echo esc_attr($value('pages', $ebook->pages ?? '')); ?>"></p>
            </div>
            <p><label for="rl-lynk_url">Tautan Lynk.id</label>
                <input class="large-text" id="rl-lynk_url" name="lynk_url" type="url" placeholder="https://lynk.id/..." value="<?php echo esc_attr($value('lynk_url', $ebook->lynkUrl ?? '')); ?>">
                <small>Bila diisi, tombol beli membuka Lynk.id. Bila kosong, pembelian memakai Midtrans di situs ini.</small></p>
            <p><label><input type="checkbox" name="pro_free" value="1"<?php checked($old === [] ? ($ebook->isFreeForPro ?? false) : isset($old['pro_free'])); ?>> Member Pro boleh mengunduhnya tanpa membayar, selama paketnya aktif</label></p>

            <h2>File</h2>
            <p><label for="rl-file">File e-book, PDF atau EPUB</label>
                <?php if ($ebook !== null && $ebook->file !== '') : ?>
                    <small><?php echo esc_html(PrivateFiles::path($ebook->file) === null ? 'File yang lama tidak ditemukan di server. Unggah lagi.' : "Sekarang: {$ebook->fileName}. Unggah file baru untuk menggantinya."); ?></small><br>
                <?php endif; ?>
                <input type="file" id="rl-file" name="file" accept=".pdf,.epub"><br>
                <small>Paling besar <?php echo esc_html((string) size_format(wp_max_upload_size())); ?>. File ini tidak punya alamat publik.</small></p>
            <p><label for="rl-preview">Contoh halaman, PDF</label>
                <?php if ($ebook !== null && $ebook->previewUrl() !== '') : ?>
                    <a href="<?php echo esc_url($ebook->previewUrl()); ?>" target="_blank" rel="noopener">Buka contoh sekarang</a>
                    <label><input type="checkbox" name="hapus_contoh" value="1"> Lepas contoh ini</label><br>
                <?php endif; ?>
                <input type="file" id="rl-preview" name="preview" accept=".pdf"><br>
                <small>Terbuka untuk semua orang, jadi isi beberapa halaman saja.</small></p>
            <p><label for="rl-cover">Gambar sampul</label>
                <?php if ($cover !== false) : ?>
                    <img src="<?php echo esc_url($cover); ?>" alt="Sampul sekarang" width="120"><br>
                    <label><input type="checkbox" name="hapus_sampul" value="1"> Pakai sampul bawaan</label><br>
                <?php endif; ?>
                <input type="file" id="rl-cover" name="cover" accept="image/png,image/jpeg,image/webp"><br>
                <small>Tegak dengan perbandingan 3 banding 4, misalnya 900 x 1200. Bila kosong, situs membuat sampul dari judulnya.</small></p>

            <p><label for="rl-status">Status</label>
                <select id="rl-status" name="status">
                    <?php foreach (['draft' => 'Draf', 'publish' => 'Terbit'] as $status => $label) : ?>
                        <option value="<?php echo esc_attr($status); ?>"<?php selected($value('status', $ebook?->isPublished ? 'publish' : 'draft'), $status); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select></p>
            <p class="submit"><button class="button button-primary">Simpan e-book</button>
                <?php if ($ebook?->isPublished) : ?>
                    <a class="button" href="<?php echo esc_url($ebook->url); ?>">Lihat di situs</a>
                <?php endif; ?>
                <a class="button" href="<?php echo esc_url(Menu::url(self::SLUG)); ?>">Kembali</a></p>
        </form>
        <?php if ($ebook !== null) : ?>
            <form class="card" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <h2>Pemilik</h2>
                <p>Pembelian di situs ini tercatat sendiri. Untuk pembeli dari Lynk.id, masukkan email akunnya di sini.</p>
                <input type="hidden" name="action" value="rl_ebook_owner">
                <input type="hidden" name="id" value="<?php echo esc_attr((string) $ebook->id); ?>">
                <?php wp_nonce_field("rl_ebook_owner_{$ebook->id}"); ?>
                <p><label for="rl-email">Email akun</label><br><input class="regular-text" type="email" id="rl-email" name="email" required></p>
                <button class="button button-primary" name="task" value="beri">Beri e-book</button>
                <button class="button" name="task" value="cabut">Cabut</button>
            </form>
        <?php endif; ?>
        <?php
    }

    private static function hasUpload(string $key): bool
    {
        return is_int($_FILES[$key]['error'] ?? null) && $_FILES[$key]['error'] !== UPLOAD_ERR_NO_FILE;
    }

    /** @param array<string, string> $types */
    private static function media(string $key, array $types): int|\WP_Error
    {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        return media_handle_upload($key, 0, [], ['test_form' => false, 'mimes' => $types]);
    }

    /** @param array<string, mixed> $query */
    private static function go(array $query): never
    {
        wp_safe_redirect(Menu::url(self::SLUG, $query));
        exit;
    }
}
