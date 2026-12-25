<?php

declare(strict_types=1);

namespace RuangLulus\Core\Store;

use RuntimeException;

/**
 * Tempat file e-book. Bila bisa, foldernya di luar folder situs, jadi tidak punya alamat web sama sekali.
 * Bila hosting tidak mengizinkan, file disimpan di uploads dengan nama acak dan aksesnya ditutup lewat .htaccess.
 */
final class PrivateFiles
{
    /** Akhiran yang boleh diunggah, dan byte pertama filenya. */
    private const array SIGNATURES = ['pdf' => '%PDF-', 'epub' => "PK\x03\x04"];

    public static function folder(): string
    {
        static $folder = null;

        if ($folder !== null) {
            return $folder;
        }

        $candidates = [
            defined('RL_PRIVATE_DIR') ? (string) constant('RL_PRIVATE_DIR') : '',
            dirname(untrailingslashit(ABSPATH)) . '/ruang-lulus-privat',
            wp_upload_dir()['basedir'] . '/ruang-lulus-privat',
        ];

        foreach (array_filter($candidates) as $candidate) {
            // open_basedir di sebagian hosting memberi peringatan untuk folder di luar situs. Kandidat berikutnya yang dipakai.
            if (@is_dir($candidate) || @wp_mkdir_p($candidate)) {
                if (@is_writable($candidate)) {
                    self::close($candidate);

                    return $folder = $candidate;
                }
            }
        }

        throw new RuntimeException('Folder e-book tidak bisa dibuat. Hubungi penyedia hosting tentang izin menulis folder.');
    }

    /** Benar bila foldernya masih di dalam folder situs. */
    public static function isInsideSite(): bool
    {
        return str_starts_with(trailingslashit(self::folder()), trailingslashit(untrailingslashit(ABSPATH)));
    }

    /**
     * @param array{name: string, tmp_name: string, size: int, error: int} $upload Satu isian $_FILES.
     * @return array{file: string, file_name: string, file_size: int}
     */
    public static function store(array $upload): array
    {
        if ($upload['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException(in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'File e-book terlalu besar. Batas server ini ' . size_format(wp_max_upload_size()) . '.'
                : 'File e-book belum terunggah. Coba lagi.');
        }

        $name = sanitize_file_name($upload['name']);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $signature = self::SIGNATURES[$extension] ?? '';

        if ($signature === '' || ! is_uploaded_file($upload['tmp_name']) || file_get_contents($upload['tmp_name'], length: strlen($signature)) !== $signature) {
            throw new RuntimeException('File e-book harus berupa PDF atau EPUB.');
        }

        $file = bin2hex(random_bytes(16)) . ".{$extension}";

        if (! move_uploaded_file($upload['tmp_name'], self::folder() . "/{$file}")) {
            throw new RuntimeException('File e-book tidak bisa disimpan di server.');
        }

        chmod(self::folder() . "/{$file}", 0640);

        return ['file' => $file, 'file_name' => $name, 'file_size' => (int) $upload['size']];
    }

    /** Alamat file di server, atau null bila filenya tidak ada, misalnya setelah pindah hosting tanpa folder ini. */
    public static function path(string $file): ?string
    {
        // Nama file dibuat sendiri. Bentuk lain ditolak supaya tidak bisa menunjuk ke file di luar folder ini.
        if (preg_match('/^[a-f0-9]{32}\.(pdf|epub)$/', $file) !== 1) {
            return null;
        }

        $path = self::folder() . "/{$file}";

        return is_file($path) ? $path : null;
    }

    public static function delete(string $file): void
    {
        $path = self::path($file);
        $path === null || wp_delete_file($path);
    }

    private static function close(string $folder): void
    {
        foreach (['.htaccess' => "Require all denied\n", 'index.php' => "<?php\n"] as $name => $content) {
            is_file("{$folder}/{$name}") || file_put_contents("{$folder}/{$name}", $content);
        }
    }
}
