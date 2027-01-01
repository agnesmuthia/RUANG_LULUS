<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

use RuangLulus\Core\Admin\ArticleWriterPage;
use RuangLulus\Core\Store\Ebook;
use RuangLulus\Core\Store\EbookRepository;

/** Bagian di bawah artikel: e-book hadiah, tombol bagikan, dan formulir newsletter. */
final class ArticleExtras
{
    public static function register(): void
    {
        add_shortcode('rl_newsletter', static fn (): string => self::newsletterForm());
    }

    /** E-book gratis yang dipilih penulis, atau yang ujiannya sama. */
    public static function giftFor(Ebook $article): ?Ebook
    {
        $isGift = static fn (?Ebook $gift): bool => $gift !== null && $gift->isPublished && $gift->isFree() && ! $gift->isReadingOnly() && $gift->id !== $article->id;
        $chosen = (int) get_post_meta($article->id, ArticleWriterPage::GIFT, true);
        $gift = $chosen > 0 ? EbookRepository::find($chosen) : null;

        if ($isGift($gift)) {
            return $gift;
        }

        $category = $article->category()?->id;
        $free = array_values(array_filter(EbookRepository::published(), $isGift));

        return array_find($free, static fn (Ebook $gift): bool => $gift->category()?->id === $category)
            ?? array_find($free, static fn (Ebook $gift): bool => $gift->category() === null);
    }

    public static function shareButtons(string $title, string $url): string
    {
        $links = '';

        foreach ([SocialChannel::WhatsApp, SocialChannel::Facebook, SocialChannel::X, SocialChannel::Threads] as $channel) {
            $links .= sprintf(
                '<a class="rl-btn garis" href="%s" target="_blank" rel="noopener">%s</a>',
                esc_url($channel->shareUrl("{$title}\n{$channel->tag($url)}", $channel->tag($url))),
                esc_html($channel->label()),
            );
        }

        return '<div class="rl-bagikan"><p>Bagikan ke teman belajarmu</p>' . $links
            . '<button type="button" class="rl-btn garis" data-rl-salin="' . esc_attr(SocialChannel::WhatsApp->tag($url)) . '">Salin tautan</button></div>';
    }

    public static function newsletterForm(): string
    {
        static $number = 0;
        $id = 'rl-kabar-' . ++$number;

        return '<form class="rl-kabar" data-rl-kabar>'
            . '<h2>Kabar belajar lewat email</h2>'
            . '<p>Artikel baru, e-book gratis, dan pengingat jadwal. Bisa berhenti kapan saja.</p>'
            . '<label for="' . $id . '">Alamat email</label>'
            . '<div><input type="email" id="' . $id . '" name="email" required maxlength="190" autocomplete="email"><button class="rl-btn">Berlangganan</button></div>'
            . '<p class="rl-kabar-jebakan" aria-hidden="true"><label>Kosongkan <input type="text" name="situs" tabindex="-1" autocomplete="off"></label></p>'
            . '<label class="rl-kabar-setuju"><input type="checkbox" name="dewasa" required> Saya berusia 18 tahun atau lebih dan setuju alamat ini dipakai untuk mengirim kabar'
            . (get_privacy_policy_url() !== '' ? ' (<a href="' . esc_url(get_privacy_policy_url()) . '">Kebijakan Privasi</a>)' : '') . '.</label>'
            . '<p class="rl-kabar-jawaban" role="status"></p>'
            . '<noscript><p>Formulir ini memerlukan JavaScript.</p></noscript>'
            . '</form>';
    }
}
