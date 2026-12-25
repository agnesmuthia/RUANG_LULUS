<?php

declare(strict_types=1);

namespace RuangLulus\Core\Knowledge;

use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Catalog\CategoryTaxonomy;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Support\Settings;
use WP_Post;

/**
 * Batas baca materi. Bawaannya semua materi terbuka (Pengaturan > Materi). Bila pengaturan itu dimatikan, isi setelah tanda "Selengkapnya" (<!--more-->) hanya dikirim ke member,
 * dan tulisan bertanda "Khusus member" terkunci seluruhnya. Materi SKB CPNS punya pengaturan sendiri dan selalu terkunci seluruhnya. Pemeriksaannya di server, termasuk untuk RSS dan REST API.
 */
final class LessonAccess
{
    public const string META = 'rl_member_only';

    /** Bidang yang seluruh materinya khusus Premium dan Pro. */
    private const array MEMBER_FIELDS = ['asn/cpns/skb'];

    private const string MARKER = '/<!--\s*wp:more.*?-->\s*<!--more.*?-->\s*<!--\s*\/wp:more\s*-->|<!--more.*?-->/s';

    public static function register(): void
    {
        // Dipasang paling awal supaya bagian terkunci tidak sempat diproses, lalu ajakannya ditambahkan paling akhir.
        add_filter('the_content', self::trim(...), 0);
        add_filter('the_content', self::appendOffer(...), PHP_INT_MAX);
        add_filter('get_the_excerpt', self::excerpt(...), 0, 2);
        add_action('add_meta_boxes_' . Article::NAME, self::addBox(...));
        add_action('save_post_' . Article::NAME, self::save(...));
        add_action('template_redirect', self::protectFromCache(...), 1);
    }

    /** 'gratis', 'sebagian', atau 'member'. */
    public static function kind(WP_Post $post): string
    {
        return match (true) {
            self::inMemberField($post) => 'member',
            (bool) Settings::get('lessons_open') => 'gratis',
            (bool) get_post_meta($post->ID, self::META, true) => 'member',
            preg_match(self::MARKER, $post->post_content) === 1 => 'sebagian',
            default => 'gratis',
        };
    }

    /** Benar bila materi ini berada di bidang yang khusus member, misalnya SKB CPNS. */
    public static function inMemberField(WP_Post $post): bool
    {
        $terms = wp_get_object_terms($post->ID, CategoryTaxonomy::NAME, ['fields' => 'ids']);

        return is_array($terms) && array_any($terms, self::isMemberField(...));
    }

    public static function isMemberField(int $termId): bool
    {
        return array_intersect([$termId, ...get_ancestors($termId, CategoryTaxonomy::NAME, 'taxonomy')], self::memberFieldIds()) !== [];
    }

    /** @return list<int> Dibaca dari daftar bawaan, jadi tetap terkunci walau kategorinya disembunyikan. */
    public static function memberFieldIds(): array
    {
        if (! Settings::get('skb_members')) {
            return [];
        }

        $seeded = (array) get_option('rl_seeded_categories', []);

        return array_values(array_filter(array_map(static fn (string $key): int => (int) ($seeded[$key] ?? 0), self::MEMBER_FIELDS)));
    }

    public static function isLocked(WP_Post $post): bool
    {
        if (self::kind($post) === 'gratis' || current_user_can('edit_post', $post->ID)) {
            return false;
        }

        $terms = wp_get_object_terms($post->ID, CategoryTaxonomy::NAME, ['fields' => 'ids']);

        return ! array_any(
            is_array($terms) && $terms !== [] ? $terms : [0],
            static fn (int $termId): bool => MembershipAccess::can(get_current_user_id(), $termId, Tier::Premium),
        );
    }

    /** Isi materi untuk ditampilkan bersama materi lain, sebatas yang boleh dibaca pengunjung ini. */
    public static function html(WP_Post $lesson): string
    {
        global $post;

        $previous = $post;
        $post = $lesson;
        setup_postdata($lesson);
        $html = (string) apply_filters('the_content', $lesson->post_content);
        $post = $previous;

        if ($previous instanceof WP_Post) {
            setup_postdata($previous);
        }

        // Judul materinya sudah h2, jadi judul bagian di dalamnya turun satu tingkat.
        return (string) preg_replace(['/<(\/?)h3\b/i', '/<(\/?)h2\b/i'], ['<$1h4', '<$1h3'], $html);
    }

    /** Bagian yang boleh dibaca semua orang. */
    private static function freePart(WP_Post $post): string
    {
        return self::kind($post) === 'member' ? '' : (string) preg_split(self::MARKER, $post->post_content, 2)[0];
    }

    private static function lockedLesson(?WP_Post $post): ?WP_Post
    {
        return $post?->post_type === Article::NAME && self::isLocked($post) ? $post : null;
    }

    private static function trim(string $content): string
    {
        $post = self::lockedLesson(get_post());

        return $post === null ? $content : self::freePart($post);
    }

    private static function appendOffer(string $content): string
    {
        $post = self::lockedLesson(get_post());

        if ($post === null) {
            return $content;
        }

        return is_singular(Article::NAME) && ! is_feed()
            ? $content . View::render('materi-terkunci', [
                'isPartial' => self::kind($post) === 'sebagian',
                'excerpt' => $post->post_excerpt,
                'count' => 1,
                'termId' => (int) (wp_get_object_terms($post->ID, CategoryTaxonomy::NAME, ['fields' => 'ids'])[0] ?? 0),
            ])
            : $content;
    }

    /** Tanpa ringkasan buatan penulis, WordPress mengambilnya dari isi. Untuk materi, yang diambil hanya bagian gratisnya. */
    private static function excerpt(string $excerpt, ?WP_Post $post = null): string
    {
        if ($excerpt !== '' || $post?->post_type !== Article::NAME || self::kind($post) === 'gratis') {
            return $excerpt;
        }

        return wp_trim_words(excerpt_remove_blocks(strip_shortcodes(self::freePart($post))), 40) ?: 'Materi khusus member.';
    }

    private static function addBox(): void
    {
        add_meta_box('rl-akses', 'Akses', static function (WP_Post $post): void {
            if (self::inMemberField($post)) {
                echo '<p><strong>Materi ini khusus Premium dan Pro</strong>, karena kategorinya SKB CPNS. Pengaturannya ada di RUANG LULUS, Pengaturan.</p>';

                return;
            }

            wp_nonce_field('rl_lesson_access', 'rl_lesson_access');

            if (Settings::get('lessons_open')) {
                echo '<p>Semua materi sedang terbuka untuk semua orang. Batas di bawah ini baru berlaku bila pengaturannya diubah di RUANG LULUS, Pengaturan.</p>';
            }

            printf(
                '<p><label><input type="checkbox" name="%s" value="1"%s> Khusus member</label></p>'
                . '<p>Untuk membuka sebagian saja, biarkan kosong lalu sisipkan blok <strong>More</strong> (Selengkapnya) di tempat batasnya. Semua setelah blok itu hanya tampil untuk member.</p>',
                esc_attr(self::META),
                checked((bool) get_post_meta($post->ID, self::META, true), true, false),
            );
        }, Article::NAME, 'side', 'high');
    }

    private static function save(int $postId): void
    {
        $nonce = sanitize_text_field(wp_unslash($_POST['rl_lesson_access'] ?? ''));

        if (wp_verify_nonce($nonce, 'rl_lesson_access') && current_user_can('edit_post', $postId) && ! wp_is_post_revision($postId)) {
            update_post_meta($postId, self::META, isset($_POST[self::META]) ? '1' : '');
        }
    }

    /** Halaman yang dibuka member tidak boleh tersimpan di cache lalu tampil ke pengunjung lain. */
    private static function protectFromCache(): void
    {
        if (is_user_logged_in() && (Pages::is('materi') || is_tax(CategoryTaxonomy::NAME) || is_singular(Article::NAME))) {
            defined('DONOTCACHEPAGE') || define('DONOTCACHEPAGE', true);
            nocache_headers();
        }
    }
}
