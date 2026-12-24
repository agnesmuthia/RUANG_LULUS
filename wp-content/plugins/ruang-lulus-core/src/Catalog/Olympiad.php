<?php

declare(strict_types=1);

namespace RuangLulus\Core\Catalog;

/** Ruang OSN. Setiap jenjang punya dua jenis kategori: tahap seleksi (OSN-K, OSN-P, OSN Nasional) dan bidang lomba. */
final class Olympiad
{
    public const string ROOT = 'osn';

    public static function root(): ?Category
    {
        $id = (int) (get_option('rl_seeded_categories', [])[self::ROOT] ?? 0);

        return $id > 0 ? Catalog::find($id) : null;
    }

    /** @return list<Category> OSN SD, OSN SMP, dan OSN SMA. */
    public static function levels(): array
    {
        $root = self::root();

        return $root === null ? [] : Catalog::childrenOf($root->id);
    }

    /** Jenjang dari sebuah kategori OSN, atau null bila kategorinya bukan bagian dari OSN atau masih di ruang utamanya. */
    public static function levelOf(Category $category): ?Category
    {
        $path = [...Catalog::ancestorsOf($category), $category];

        return $path[0]->id === self::root()?->id ? $path[1] ?? null : null;
    }

    public static function includes(Category $category): bool
    {
        return (Catalog::ancestorsOf($category)[0] ?? $category)->id === self::root()?->id;
    }

    public static function isStage(Category $category): bool
    {
        return preg_match('/^OSN(-| Nasional$)/', $category->name) === 1;
    }
}
