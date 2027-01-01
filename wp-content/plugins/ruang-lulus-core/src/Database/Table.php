<?php

declare(strict_types=1);

namespace RuangLulus\Core\Database;

/** Nama semua tabel khusus. Selalu pakai Table::Questions->name(), jangan menulis nama tabel manual. */
enum Table: string
{
    case Sources = 'sources';
    case Questions = 'questions';
    case QuestionOptions = 'question_options';
    case QuestionRevisions = 'question_revisions';
    case Exams = 'exams';
    case ExamSections = 'exam_sections';
    case Attempts = 'attempts';
    case AttemptAnswers = 'attempt_answers';
    case Bookmarks = 'bookmarks';
    case Experience = 'experience';
    case Badges = 'badges';
    case Plans = 'plans';
    case PlanScopes = 'plan_scopes';
    case Entitlements = 'entitlements';
    case Orders = 'orders';
    case Library = 'library';
    case Vouchers = 'vouchers';
    case Campaigns = 'campaigns';
    case CampaignDays = 'campaign_days';
    case Traffic = 'traffic';
    case Subscribers = 'subscribers';
    case GuardianConsents = 'guardian_consents';
    case RateLimits = 'rate_limits';
    case Requests = 'requests';
    case AssistantUses = 'assistant_uses';
    case AssistantAnswers = 'assistant_answers';
    case AuditLog = 'audit_log';

    public function name(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'rl_' . $this->value;
    }
}
