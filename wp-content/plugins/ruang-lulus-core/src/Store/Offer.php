<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Plans\Plan;

/** Tombol di halaman satu e-book, sesuai hak dan keadaan pengunjung. Hak unduhnya diperiksa lagi di Download. */
final readonly class Offer
{
    private function __construct(public string $label, public string $url, public string $note, public bool $isExternal = false)
    {
    }

    public static function for(Ebook $ebook, int $userId): self
    {
        $hasFile = PrivateFiles::path($ebook->file) !== null;

        return match (true) {
            $ebook->isReadingOnly() => new self('', '', ''),
            Library::canDownload($userId, $ebook) => $hasFile
                ? new self('Unduh e-book', Download::url($ebook), $ebook->isFree() ? '' : 'E-book ini sudah terbuka di akunmu.')
                : new self('', '', 'Filenya sedang disiapkan.'),
            $ebook->isFree() => $hasFile
                ? new self('Masuk untuk mengunduh', add_query_arg('lanjut', "ebook-{$ebook->slug}", Pages::url('masuk')), 'Gratis untuk semua akun.')
                : new self('', '', 'Filenya sedang disiapkan.'),
            $ebook->lynkUrl !== '' => new self('Beli di Lynk.id', $ebook->lynkUrl, 'Pembayaran dan pengiriman filenya dilakukan di Lynk.id.', true),
            $hasFile && PaymentSettings::canOrder() => new self('Beli e-book', Checkout::ebookUrl($ebook), 'Setelah pembayaranmu diperiksa, filenya tersimpan di akunmu.'),
            default => new self('', '', 'Pembelian belum dibuka.'),
        };
    }

    /** Contoh: "Rp18.000 untuk member Premium dan Rp15.000 untuk member Pro". Kosong bila tidak ada diskon member. */
    public static function memberNote(Ebook $ebook): string
    {
        if ($ebook->isFree() || $ebook->lynkUrl !== '') {
            return '';
        }

        $prices = array_filter(
            array_map(static fn (Tier $tier): array => [$tier, Pricing::due($ebook, $tier)], [Tier::Premium, Tier::Pro]),
            static fn (array $row): bool => $row[1] < $ebook->due() && ! ($ebook->isFreeForPro && $row[0] === Tier::Pro),
        );

        return implode(' dan ', array_filter([
            ...array_map(static fn (array $row): string => Plan::rupiah($row[1]) . " untuk member {$row[0]->label()}", $prices),
            $ebook->isFreeForPro ? 'gratis untuk member Pro' : '',
        ]));
    }
}
