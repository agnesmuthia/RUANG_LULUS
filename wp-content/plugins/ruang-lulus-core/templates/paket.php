<?php

/**
 * Satu kartu paket. Bila bisa dikerjakan, seluruh kartunya adalah tombol yang langsung memulai simulasi.
 *
 * @var array{exam: object, userId: int, loginUrl: string, isRunning: bool, subject?: string} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Access\Capability;
use RuangLulus\Core\Access\MembershipAccess;
use RuangLulus\Core\Access\Tier;
use RuangLulus\Core\Exams\AttemptService;
use RuangLulus\Core\Exams\ExamStatus;
use RuangLulus\Core\Exams\FreePlan;
use RuangLulus\Core\Front\Pages;
use RuangLulus\Core\Front\View;
use RuangLulus\Core\Payments\Checkout;
use RuangLulus\Core\Payments\PaymentSettings;
use RuangLulus\Core\Support\Time;

defined('ABSPATH') || exit;

['exam' => $exam, 'userId' => $userId, 'loginUrl' => $loginUrl, 'isRunning' => $isRunning] = $data;

$tier = MembershipAccess::tierFor($userId, (int) $exam->term_id);
$required = Tier::tryFrom((int) $exam->min_tier) ?? Tier::Pro;
$isTeam = Capability::ManageQuestions->allowed();
$isDraft = $exam->status === ExamStatus::Draft->value;
$left = $userId > 0 && ! $isDraft ? FreePlan::simulationsLeft($userId, $tier) : null;
$free = (int) $exam->free_questions;
$isPartial = $free > 0 && ! $isDraft && ! $tier->covers(Tier::Premium);
$isScheduled = ! $isDraft && $exam->starts_at !== null && $exam->starts_at > Time::now();
$isLocked = ! $isDraft && ! $tier->covers($required);
// "Simulasi SKD CPNS Paket 1" tampil sebagai "Paket 1" dengan nama ujiannya di bawah.
preg_match('/^(.*?)\s*(Paket \d+)$/u', $exam->title, $parts);
// Bila satu daftar memuat banyak mata pelajaran atau jabatan, namanya yang menjadi judul kartu.
$subject = $data['subject'] ?? '';
$minutes = $isPartial ? AttemptService::freeMinutes($exam, (int) $exam->question_total) : (int) $exam->duration_minutes;
[$state, $action] = match (true) {
    $isDraft && ! $isTeam => ['tunggu', 'Segera hadir'],
    $isScheduled => ['tunggu', 'Dibuka ' . Time::show($exam->starts_at, 'l, j F Y, H.i')],
    $isLocked && PaymentSettings::isOpen() => ['terkunci', 'Buka dengan ' . $required->label()],
    $isLocked => ['terkunci', 'Khusus ' . ($required === Tier::Pro ? 'Pro' : 'Premium dan Pro')],
    $userId === 0 => ['masuk', 'Masuk untuk mulai'],
    $isRunning => ['mulai', 'Lanjutkan'],
    $left === 0 => ['tunggu', 'Jatah simulasi gratis tujuh hari ini sudah terpakai.'],
    $isDraft => ['mulai', 'Coba draf'],
    $isPartial => ['mulai', "Mulai {$free} soal gratis"],
    default => ['mulai', 'Mulai simulasi'],
};
$link = match ($state) {
    'masuk' => $loginUrl,
    'terkunci' => PaymentSettings::isOpen() ? Checkout::url($required, (int) $exam->term_id) : '',
    default => '',
};
$tag = $state === 'mulai' ? 'button' : ($link !== '' ? 'a' : 'div');
?>
<li class="is-<?php echo esc_attr($state); ?>">
    <?php if ($state === 'mulai') : ?>
        <form method="post" action="<?php echo esc_url(Pages::url('simulasi')); ?>">
            <?php View::action('mulai_simulasi'); ?>
            <input type="hidden" name="simulasi" value="<?php echo esc_attr($exam->id); ?>">
    <?php endif; ?>
    <<?php echo tag_escape($tag); ?> class="rl-paket-kartu"<?php echo $link !== '' ? ' href="' . esc_url($link) . '"' : ''; ?>>
        <strong><?php echo esc_html($subject !== '' ? $subject : $parts[2] ?? $exam->title); ?></strong>
        <span class="rl-paket-nama"><?php echo esc_html(implode(', ', array_filter([$subject !== '' ? $parts[2] ?? $exam->title : $parts[1] ?? '', $isDraft && $isTeam ? 'Draf' : '']))); ?></span>
        <span class="rl-paket-isi"><?php echo esc_html(($isPartial ? $free : $exam->question_total) . " soal, {$minutes} menit"); ?></span>
        <?php if ($free > 0 && ! $tier->covers(Tier::Premium)) : ?>
            <span class="rl-paket-sisa"><?php echo esc_html("{$free} soal pertama gratis, " . ($exam->question_total - $free) . ' soal lanjutannya untuk member.'); ?></span>
        <?php endif; ?>
        <b><?php echo esc_html($action); ?></b>
    </<?php echo tag_escape($tag); ?>>
    <?php echo $state === 'mulai' ? '</form>' : ''; ?>
</li>
