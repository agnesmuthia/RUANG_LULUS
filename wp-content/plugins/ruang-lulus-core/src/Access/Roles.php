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
        add_role(self::STUDENT, 'Siswa', ['read' => true]);
        add_role(self::QUESTION_MANAGER, 'Question Manager', ['read' => true, 'upload_files' => true]);
        add_role(self::SUPPORT, 'Customer Support', ['read' => true]);

        foreach (self::matrix() as $roleName => $capabilities) {
            $role = get_role($roleName);

            foreach ($capabilities as $capability) {
                $role?->add_cap($capability->value);
            }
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
