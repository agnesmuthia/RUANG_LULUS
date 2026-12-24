<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Access\Roles;
use RuangLulus\Core\Catalog\Category;

/** Melengkapi menu Tools > Export/Erase Personal Data bawaan WordPress dengan data plugin ini. */
final class PrivacyTools
{
    public static function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', static function (array $exporters): array {
            $exporters['ruang-lulus'] = [
                'exporter_friendly_name' => 'RUANG LULUS',
                'callback' => self::export(...),
            ];

            return $exporters;
        });

        add_filter('wp_privacy_personal_data_erasers', static function (array $erasers): array {
            $erasers['ruang-lulus'] = [
                'eraser_friendly_name' => 'RUANG LULUS',
                'callback' => self::erase(...),
            ];

            return $erasers;
        });
    }

    /** @return array{data: list<array<string, mixed>>, done: bool} */
    private static function export(string $email): array
    {
        $user = get_user_by('email', $email);

        if (! $user) {
            return ['data' => [], 'done' => true];
        }

        $targets = array_map(static fn (Category $target): string => $target->name, Profile::targets($user->ID));

        return [
            'data' => [[
                'group_id' => 'ruang-lulus',
                'group_label' => 'RUANG LULUS',
                'item_id' => "siswa-{$user->ID}",
                'data' => [
                    ['name' => 'Tanggal lahir', 'value' => (string) get_user_meta($user->ID, 'rl_birth_date', true)],
                    ['name' => 'Status akun', 'value' => AccountStatus::of($user->ID)->label()],
                    ['name' => 'Email wali', 'value' => (string) GuardianConsents::find($user->ID)?->guardian_email],
                    ['name' => 'Target ujian', 'value' => implode(', ', $targets)],
                    ['name' => 'Target harian', 'value' => Profile::dailyGoal($user->ID) . ' soal'],
                ],
            ]],
            'done' => true,
        ];
    }

    /** @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool} */
    private static function erase(string $email): array
    {
        $user = get_user_by('email', $email);
        $isStudent = $user && in_array(Roles::STUDENT, $user->roles, true);

        if ($isStudent) {
            Registration::delete($user->ID);
        }

        return [
            'items_removed' => $isStudent,
            'items_retained' => false,
            'messages' => [],
            'done' => true,
        ];
    }
}
