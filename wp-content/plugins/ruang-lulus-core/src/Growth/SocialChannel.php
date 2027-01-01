<?php

declare(strict_types=1);

namespace RuangLulus\Core\Growth;

/** Saluran tempat tautan dibagikan. Nilainya ditaruh di alamat sebagai ?dari=, supaya asal pengunjung terlihat. */
enum SocialChannel: string
{
    public const string PARAM = 'dari';

    case WhatsApp = 'wa';
    case Instagram = 'ig';
    case TikTok = 'tiktok';
    case Facebook = 'fb';
    case X = 'x';
    case Threads = 'threads';
    case Newsletter = 'email';

    public function label(): string
    {
        return match ($this) {
            self::WhatsApp => 'WhatsApp',
            self::Instagram => 'Instagram',
            self::TikTok => 'TikTok',
            self::Facebook => 'Facebook',
            self::X => 'X (Twitter)',
            self::Threads => 'Threads',
            self::Newsletter => 'Newsletter email',
        };
    }

    public function tag(string $url): string
    {
        return add_query_arg(self::PARAM, $this->value, $url);
    }

    /** Alamat tombol bagikan. Kosong untuk aplikasi yang hanya bisa ditempeli teks salinan. */
    public function shareUrl(string $text, string $url): string
    {
        return match ($this) {
            self::WhatsApp => 'https://wa.me/?text=' . rawurlencode($text),
            self::Facebook => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($url),
            self::X => 'https://twitter.com/intent/tweet?text=' . rawurlencode($text),
            self::Threads => 'https://www.threads.net/intent/post?text=' . rawurlencode($text),
            default => '',
        };
    }

    /** Petunjuk singkat cara memasang di saluran ini. */
    public function hint(): string
    {
        return match ($this) {
            self::WhatsApp => 'Kirim ke status, grup belajar, atau saluran. Jangan kirim berulang ke orang yang tidak meminta.',
            self::Instagram => 'Instagram tidak membuka tautan di keterangan. Salin tautannya ke bio atau stiker tautan di Story.',
            self::TikTok => 'Tautan di keterangan tidak bisa diklik. Salin ke bio bila akunmu sudah boleh memakainya, atau tulis alamatnya di video.',
            self::Facebook => 'Facebook mengambil judul dan gambar dari tautan. Tulisannya tempel sendiri setelah jendela terbuka.',
            self::X => 'Paling panjang 280 huruf.',
            self::Threads => 'Tambahkan pendapat atau pertanyaan di depan supaya orang mau menjawab.',
            self::Newsletter => 'Dipakai otomatis di email newsletter.',
        };
    }

    /** Teks siap salin. Tautannya sudah bertanda saluran. */
    public function caption(string $title, string $description, string $url, string $topic): string
    {
        $link = $this->tag($url);
        $tags = '#RuangLulus #LatihanSoal' . ($topic !== '' ? " #{$topic}" : '');
        $short = static fn (string $text, int $length): string => mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)) . '…' : $text;

        return match ($this) {
            self::WhatsApp => "*{$title}*\n\n{$description}\n\nBuka di sini:\n{$link}",
            self::Instagram => "{$title}\n\n{$description}\n\nSimpan dulu, kerjakan nanti. Tautannya ada di bio.\n\n{$tags} #BelajarBareng",
            self::TikTok => "{$title}. Tautan di bio. {$tags} #BelajarDiTikTok",
            self::Facebook => "{$title}\n\n{$description}\n\n{$link}",
            self::X => $short($title, 280 - 24 - mb_strlen($tags) - 2) . "\n{$link}\n{$tags}",
            self::Threads => "{$title}\n\n" . $short($description, 200) . "\n\n{$link}",
            self::Newsletter => "{$title}\n\n{$description}\n\n{$link}",
        };
    }

    /** @return list<self> Saluran yang bisa dipilih untuk dibagikan. */
    public static function social(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $channel): bool => $channel !== self::Newsletter));
    }
}
