<?php
/**
 * Plugin Name:       RUANG LULUS Core
 * Description:       Data, hak akses, akun siswa, kategori ujian, dan dashboard admin RUANG LULUS.
 * Version:           0.12.0
 * Requires at least: 7.0
 * Requires PHP:      8.4
 * Author:            RUANG LULUS
 * Text Domain:       ruang-lulus-core
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

define('RL_CORE_FILE', __FILE__);
define('RL_CORE_DIR', __DIR__);

// Autoloader: kelas RuangLulus\Core\Account\Mailer berada di src/Account/Mailer.php.
spl_autoload_register(static function (string $class): void {
    $prefix = 'RuangLulus\\Core\\';

    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $path = RL_CORE_DIR . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($path)) {
        require $path;
    }
});

require RL_CORE_DIR . '/functions.php';

register_activation_hook(__FILE__, [RuangLulus\Core\Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [RuangLulus\Core\Plugin::class, 'deactivate']);

add_action('plugins_loaded', [RuangLulus\Core\Plugin::class, 'boot']);
