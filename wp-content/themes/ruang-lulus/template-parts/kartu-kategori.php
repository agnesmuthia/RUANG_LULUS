<?php

/** @var array{category: RuangLulus\Core\Catalog\Category, show_path?: bool} $args */

declare(strict_types=1);

$category = $args['category'];
$path = implode(' / ', array_column(rl_category_ancestors($category), 'name'));
$summary = ! empty($args['show_path']) ? $path : rl_theme_children_summary($category, 4);
?>
<li>
    <a href="<?php echo esc_url($category->url); ?>">
        <h3><?php echo esc_html($category->name); ?></h3>
        <?php if ($summary !== '') : ?>
            <p><?php echo esc_html($summary); ?></p>
        <?php endif; ?>
        <?php rl_theme_status($category); ?>
    </a>
</li>
