<?php

/** @var array{questionId: int, isSaved: bool} $data */

declare(strict_types=1);

defined('ABSPATH') || exit;
?>
<p class="rl-simpan">
    <button type="button" data-rl-simpan="<?php echo esc_attr((string) $data['questionId']); ?>" aria-pressed="<?php echo $data['isSaved'] ? 'true' : 'false'; ?>"><?php echo $data['isSaved'] ? 'Tersimpan' : 'Simpan soal'; ?></button>
    <span role="status"></span>
</p>
