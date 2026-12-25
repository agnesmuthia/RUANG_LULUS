<?php

declare(strict_types=1);

namespace RuangLulus\Core\Access;

/** Lima role: Administrator dan Editor bawaan WordPress, ditambah tiga role khusus. */
final class Roles
{
    public const string STUDENT = 'rl_student';
    public const string QUESTION_MANAGER = 'rl_question_manager';
    public const string SUPPORT = 'rl_support';

    public static function install(): void
    {
        add_role(self::STUDENT, 'Member', ['read' => true]);
        self::rename(self::STUDENT, 'Member');
        add_role(self::QUESTION_MANAGER, 'Question Manager', ['read' => true, 'upload_files' => true]);
        add_role(self::SUPPORT, 'Customer Support', ['read' => true]);

        foreach (self::matrix() as $roleName => $capabilities) {
            $role = get_role($roleName);

            foreach ($capabilities as $capability) {
                $role?->add_cap($capability->value);
            }
        }
    }

    /** add_role tidak mengubah nama role yang sudah ada. Kode role tetap sama supaya akun lama tidak berubah. */
    private static function rename(string $role, string $name): void
    {
        $roles = wp_roles();

        if (($roles->roles[$role]['name'] ?? $name) !== $name) {
            $roles->roles[$role]['name'] = $name;
            $roles->role_names[$role] = $name;
            update_option($roles->role_key, $roles->roles, true);
        }
    }

    /** @return array<string, list<Capability>> */
    private static function matrix(): array
    {
        return [
            'administrator' => Capability::cases(),
            'editor' => [
                Capability::ViewDashboard,
                Capability::ManageCategories,
                Capability::ManageSources,
                Capability::ManageQuestions,
                Capability::VerifyContent,
            ],
            // Pembuat soal tidak bisa memverifikasi soalnya sendiri.
            self::QUESTION_MANAGER => [
                Capability::ViewDashboard,
                Capability::ManageSources,
                Capability::ManageQuestions,
            ],
            self::SUPPORT => [
                Capability::ViewDashboard,
                Capability::ViewMembers,
                Capability::SupportMembers,
            ],
        ];
    }
}
