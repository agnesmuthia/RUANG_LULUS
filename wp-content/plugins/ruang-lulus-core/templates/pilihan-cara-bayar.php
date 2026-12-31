<?php

/** @var array{methods: list<\RuangLulus\Core\Payments\PaymentMethod>} $data */

declare(strict_types=1);

use RuangLulus\Core\Front\FormState;

defined('ABSPATH') || exit;

$methods = $data['methods'];
?>
<fieldset class="rl-pilihan-bayar">
    <legend style="white-space:nowrap">Cara bayar</legend>
    <?php foreach ($methods as $index => $method) : ?>
        <label>
            <input type="radio" name="cara" value="<?php echo esc_attr($method->value); ?>" required<?php checked(FormState::old('cara') === '' ? $index === 0 : FormState::old('cara') === $method->value); ?>>
            <span><strong><?php echo esc_html($method->label()); ?></strong><small><?php echo esc_html($method->help()); ?></small></span>
        </label>
    <?php endforeach; ?>
</fieldset>
