<?php

/** Tombol asisten di bawah pembahasan satu soal. @var array{questionId: int, isMissed: bool} $data */

declare(strict_types=1);

use RuangLulus\Core\Assistant\AssistantTask;

defined('ABSPATH') || exit;

$tasks = array_filter([AssistantTask::Explain, $data['isMissed'] ? AssistantTask::Mistake : null, AssistantTask::Similar]);
?>
<div class="rl-asisten-soal" data-rl-asisten data-soal="<?php echo esc_attr((string) $data['questionId']); ?>">
    <p><strong>Tanya asisten AI</strong></p>
    <div>
        <?php foreach ($tasks as $task) : ?>
            <button type="button" data-bantuan="<?php echo esc_attr($task->value); ?>"><?php echo esc_html($task->label()); ?></button>
        <?php endforeach; ?>
    </div>
    <div class="rl-asisten-jawab" data-jawab role="status"></div>
</div>
