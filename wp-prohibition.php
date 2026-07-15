<?php
/**
 * Plugin Name:       WP Prohibition
 * Plugin URI:        https://рукодер.рф/wp-prohibition/
 * Description:       Запрещает регистрацию и вход на сайте WordPress (включая WooCommerce и /wp-admin/) с email иностранных почтовых сервисов согласно ФЗ № 406-ФЗ от 31.07.2023. Разрешены только российские почтовые домены (mail.ru, yandex.ru, rambler.ru, bk.ru и другие .ru/.su/.рф).
 * Version:           1.0.0
 * Author:            Сергей Солошенко (RuCoder)
 * Author URI:        https://рукодер.рф/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-prohibition
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Tested up to:      6.7
 * Requires PHP:      7.4
 * Network:           true
 *
 * -----------------------------------------------------------------------
 * Разработчик:        Сергей Солошенко | РуКодер
 * Специализация:      Веб-разработка с 2018 года | WordPress / Full Stack
 * Принцип работы:     «Сайт — как для себя»
 * -----------------------------------------------------------------------
 * Телефон / WhatsApp: +7 (985) 985-53-97
 * Email:              support@рукодер.рф
 * Telegram:           @RussCoder
 * Портфолио:          https://рукодер.рф
 * GitHub:             https://github.com/RuCoder-sudo
 * -----------------------------------------------------------------------
 *
 * Installation:
 * 1. Загрузите папку `wp-prohibition` в директорию `/wp-content/plugins/`
 * 2. Активируйте плагин через меню «Плагины» в WordPress
 *    (или «Сеть → Плагины» для сетевой активации на всех сайтах)
 * 3. Перейдите в «WP Prohibition → Настройки» и проверьте список разрешённых
 *    доменов и роли, которые исключены из проверки (по умолчанию — администраторы)
 * 4. При активации плагин автоматически добавляет домен email текущего
 *    администратора в список разрешённых — это защищает от случайной
 *    блокировки самого себя
 *
 * Аварийное отключение:
 * Если что-то пошло не так и доступ к сайту заблокирован — добавьте в
 * wp-config.php строку `define( 'WP_PROHIBITION_DISABLED', true );`
 * Плагин полностью отключится независимо от настроек в базе данных.
 *
 * FAQ:
 * Q: Почему администраторы по умолчанию не проверяются?
 * A: Чтобы исключить риск случайной блокировки владельца сайта. Проверку
 *    администраторов можно включить в настройках, если это осознанно нужно.
 *
 * Q: Что произойдёт с уже существующими пользователями с иностранной почтой?
 * A: Они не будут удалены, но не смогут войти на сайт (включая /wp-admin/),
 *    пока не сменят email на разрешённый домен, либо администратор не
 *    добавит их домен в список разрешённых исключений.
 *
 * Q: Работает ли блокировка для WooCommerce?
 * A: Да — блокируются как регистрация нового покупателя, так и вход в
 *    личный кабинет магазина.
 * -----------------------------------------------------------------------
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WP_PROHIBITION_VERSION',         '1.0.0' );
define( 'WP_PROHIBITION_PLUGIN_FILE',     __FILE__ );
define( 'WP_PROHIBITION_PLUGIN_DIR',      plugin_dir_path( __FILE__ ) );
define( 'WP_PROHIBITION_PLUGIN_URL',      plugin_dir_url( __FILE__ ) );
define( 'WP_PROHIBITION_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'WP_PROHIBITION_OPTIONS_KEY',     'wp_prohibition_settings' );
define( 'WP_PROHIBITION_LOG_KEY',         'wp_prohibition_log' );

require_once WP_PROHIBITION_PLUGIN_DIR . 'includes/class-wp-prohibition-core.php';
require_once WP_PROHIBITION_PLUGIN_DIR . 'includes/class-wp-prohibition-logger.php';
require_once WP_PROHIBITION_PLUGIN_DIR . 'includes/class-wp-prohibition-registration.php';
require_once WP_PROHIBITION_PLUGIN_DIR . 'includes/class-wp-prohibition-login.php';
require_once WP_PROHIBITION_PLUGIN_DIR . 'includes/class-wp-prohibition-admin.php';

function wp_prohibition_init() {
    if ( defined( 'WP_PROHIBITION_DISABLED' ) && WP_PROHIBITION_DISABLED ) {
        return;
    }
    WP_Prohibition_Core::instance();
    WP_Prohibition_Registration::instance();
    WP_Prohibition_Login::instance();
    if ( is_admin() || ( defined( 'WP_NETWORK_ADMIN' ) && WP_NETWORK_ADMIN ) ) {
        WP_Prohibition_Admin::instance();
    }
}
add_action( 'plugins_loaded', 'wp_prohibition_init' );

/**
 * При активации:
 * 1. Записываем настройки по умолчанию (если их ещё нет).
 * 2. Автоматически добавляем домен email текущего администратора в список
 *    разрешённых доменов — иначе есть риск заблокировать самого себя сразу
 *    после активации, если у администратора почта на иностранном сервисе.
 */
function wp_prohibition_activate() {
    $settings = get_option( WP_PROHIBITION_OPTIONS_KEY, array() );

    $defaults = array(
        'enabled'                => 1,
        'check_registration'     => 1,
        'check_login'            => 1,
        'check_woocommerce'      => 1,
        'check_admin_sessions'   => 1,
        'exempt_administrators'  => 1,
        'extra_allowed_domains'  => array(),
        'notice_message'         => WP_Prohibition_Core::default_message(),
    );
    $settings = wp_parse_args( $settings, $defaults );

    $current_user = wp_get_current_user();
    if ( $current_user && $current_user->exists() && ! empty( $current_user->user_email ) ) {
        $domain = WP_Prohibition_Core::get_email_domain( $current_user->user_email );
        if ( $domain && ! in_array( $domain, $settings['extra_allowed_domains'], true ) ) {
            $settings['extra_allowed_domains'][] = $domain;
        }
    }

    update_option( WP_PROHIBITION_OPTIONS_KEY, $settings );
}
register_activation_hook( WP_PROHIBITION_PLUGIN_FILE, 'wp_prohibition_activate' );

// WooCommerce HPOS совместимость
add_action( 'before_woocommerce_init', function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) &&
         method_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil', 'declare_compatibility' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables', WP_PROHIBITION_PLUGIN_FILE, true
        );
    }
} );
