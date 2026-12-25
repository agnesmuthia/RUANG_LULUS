<?php

declare(strict_types=1);

namespace RuangLulus\Core\Ads;

/** Pengaturan iklan. Bawaannya mati. */
final class AdSettings
{
    private const string OPTION = 'rl_ads';
    private const array DEFAULTS = ['enabled' => 0, 'preview' => 0, 'client' => '', 'slot' => ''];

    /** @return array{enabled: int, preview: int, client: string, slot: string} */
    public static function all(): array
    {
        return array_merge(self::DEFAULTS, (array) get_option(self::OPTION, []));
    }

    /** Benar bila iklan sudah dinyalakan dan kode AdSense-nya lengkap. */
    public static function isOn(): bool
    {
        ['enabled' => $enabled, 'client' => $client, 'slot' => $slot] = self::all();

        return $enabled && $client !== '' && $slot !== '';
    }

    /**
     * Admin boleh menempel seluruh kode dari AdSense. Yang disimpan hanya nomornya.
     *
     * @param array<string, mixed> $input
     */
    public static function save(array $input): void
    {
        $client = preg_match('/pub-(\d{16})(?!\d)/', (string) ($input['client'] ?? ''), $match) === 1 ? "ca-pub-{$match[1]}" : '';
        $slot = preg_match('/(?:data-ad-slot="|^)(\d{8,12})(?:"|$)/', trim((string) ($input['slot'] ?? '')), $match) === 1 ? $match[1] : '';

        update_option(self::OPTION, [
            'enabled' => empty($input['enabled']) || $client === '' || $slot === '' ? 0 : 1,
            'preview' => empty($input['preview']) ? 0 : 1,
            'client' => $client,
            'slot' => $slot,
        ]);
    }

    /** Isi /ads.txt, tanda bahwa hanya akun AdSense ini yang boleh menjual iklan di situs. */
    public static function adsTxt(): string
    {
        $client = self::all()['client'];

        return $client === '' ? '' : 'google.com, ' . substr($client, 3) . ", DIRECT, f08c47fec0942fa0\n";
    }
}
