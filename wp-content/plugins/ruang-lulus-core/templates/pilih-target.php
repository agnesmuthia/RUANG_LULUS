<?php

/** @var array<string, mixed> $data */

declare(strict_types=1);


use RuangLulus\Core\Account\Profile;
use RuangLulus\Core\Catalog\Catalog;

defined('ABSPATH') || exit;

$selected = array_column($data['targets'], 'id');
?>
<fieldset class="rl-pilih" data-rl-maks="<?php echo esc_attr((string) Profile::MAX_TARGETS); ?>">
    <legend>Ujian yang kamu siapkan <small>pilih sampai <?php echo esc_html((string) Profile::MAX_TARGETS); ?></small></legend>
    <?php foreach (Catalog::rooms() as $room) : ?>
        <div class="rl-pilih-ruang">
            <h3><?php echo esc_html($room->name); ?></h3>
            <div>
                <?php foreach (Catalog::childrenOf($room->id) as $exam) : ?>
                    <label>
                        <input type="checkbox" name="targets[]" value="<?php echo esc_attr((string) $exam->id); ?>"
                            <?php checked(in_array($exam->id, $selected, true)); ?>>
                        <span><?php echo esc_html($exam->name); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</fieldset>
