<?php

/**
 * Gambar lencana. Bentuk dasarnya pintu, sama seperti logo.
 *
 * @var array{badge: RuangLulus\Core\Rewards\Badge} $data
 */

declare(strict_types=1);

use RuangLulus\Core\Rewards\Badge;

defined('ABSPATH') || exit;

$badge = $data['badge'];
$text = match ($badge) {
    Badge::Hundred => '100',
    Badge::FiveHundred => '500',
    Badge::TwoThousand => '2rb',
    Badge::ThreeDays => '3',
    Badge::SevenDays => '7',
    Badge::ThirtyDays => '30',
    Badge::TenExams => '10',
    default => '',
};
$shape = match ($badge) {
    Badge::FirstStep => 'M20 46V30l12-8 12 8v16M28 46V36h8v10',
    Badge::ThreeDays, Badge::SevenDays, Badge::ThirtyDays => 'M18 22h28M24 17v8M40 17v8',
    Badge::FirstExam, Badge::TenExams => 'M27 16h10M32 16v5',
    Badge::Passed => 'M20 34l8 8 16-18',
    Badge::Repaired => 'M44 26a14 14 0 1 0 2 12M46 18v9h-9',
    Badge::Challenger => 'M24 50V18M24 20h19l-5 7 5 7H24',
    default => 'M22 48h20',
};
?>
<svg class="rl-lencana-gambar" viewBox="0 0 64 72" width="64" height="72" aria-hidden="true">
    <path class="dasar" d="M0 32a32 32 0 0 1 64 0v28a12 12 0 0 1-12 12H12A12 12 0 0 1 0 60z"/>
    <?php if ($badge === Badge::FirstExam) : ?>
        <path class="garis" d="M32 21a14 14 0 1 0 .01 0M32 28v7l5 4"/>
    <?php endif; ?>
    <path class="garis" d="<?php echo esc_attr($shape); ?>"/>
    <?php if ($text !== '') : ?>
        <text x="32" y="<?php echo in_array($badge, [Badge::Hundred, Badge::FiveHundred, Badge::TwoThousand], true) ? 42 : 46; ?>" text-anchor="middle"><?php echo esc_html($text); ?></text>
    <?php endif; ?>
</svg>
