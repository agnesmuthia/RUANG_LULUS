<?php

declare(strict_types=1);

namespace RuangLulus\Core\Access;

/** Izin khusus plugin. Selalu periksa izin ini, bukan nama role. */
enum Capability: string
{
    case ViewDashboard = 'rl_view_dashboard';
    case ManageCategories = 'rl_manage_categories';
    case ManageSources = 'rl_manage_sources';
    case ManageQuestions = 'rl_manage_questions';
    case VerifyContent = 'rl_verify_content';
    case ViewMembers = 'rl_view_members';
    case SupportMembers = 'rl_support_members';
    case ManageSettings = 'rl_manage_settings';

    public function allowed(): bool
    {
        return current_user_can($this->value);
    }
}
