<?php
/**
 * Страница настроек в админке WordPress.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WP_Prohibition_Admin {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'admin_menu',            array( $this, 'add_menu' ) );
        add_action( 'admin_post_wp_prohibition_save_settings', array( $this, 'handle_save_settings' ) );
        add_action( 'admin_post_wp_prohibition_clear_log',     array( $this, 'handle_clear_log' ) );
        add_filter( 'plugin_action_links_' . WP_PROHIBITION_PLUGIN_BASENAME, array( $this, 'add_plugin_links' ) );
    }

    public function add_plugin_links( $links ) {
        $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=wp-prohibition' ) ) . '">Настройки</a>';
        array_unshift( $links, $settings_link );
        return $links;
    }

    public function add_menu() {
        add_menu_page(
            'WP Prohibition',
            'WP Prohibition',
            'manage_options',
            'wp-prohibition',
            array( $this, 'render_settings_page' ),
            'dashicons-shield',
            80
        );
    }

    public function handle_save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Недостаточно прав.' );
        }
        check_admin_referer( 'wp_prohibition_save_settings' );

        $settings = WP_Prohibition_Core::get_settings();

        $settings['enabled']               = isset( $_POST['enabled'] ) ? 1 : 0;
        $settings['check_registration']    = isset( $_POST['check_registration'] ) ? 1 : 0;
        $settings['check_login']           = isset( $_POST['check_login'] ) ? 1 : 0;
        $settings['check_woocommerce']     = isset( $_POST['check_woocommerce'] ) ? 1 : 0;
        $settings['check_admin_sessions']  = isset( $_POST['check_admin_sessions'] ) ? 1 : 0;
        $settings['exempt_administrators'] = isset( $_POST['exempt_administrators'] ) ? 1 : 0;

        $raw_domains = isset( $_POST['extra_allowed_domains'] ) ? wp_unslash( $_POST['extra_allowed_domains'] ) : '';
        $lines       = preg_split( '/[\r\n,]+/', $raw_domains );
        $domains     = array();
        foreach ( (array) $lines as $line ) {
            $line = strtolower( trim( sanitize_text_field( $line ) ) );
            if ( '' !== $line ) {
                $domains[] = $line;
            }
        }
        $settings['extra_allowed_domains'] = array_values( array_unique( $domains ) );

        $notice = isset( $_POST['notice_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notice_message'] ) ) : '';
        $settings['notice_message'] = '' !== $notice ? $notice : WP_Prohibition_Core::default_message();

        update_option( WP_PROHIBITION_OPTIONS_KEY, $settings );

        wp_safe_redirect( add_query_arg( array( 'page' => 'wp-prohibition', 'updated' => '1' ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_clear_log() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Недостаточно прав.' );
        }
        check_admin_referer( 'wp_prohibition_clear_log' );
        WP_Prohibition_Logger::clear();
        wp_safe_redirect( add_query_arg( array( 'page' => 'wp-prohibition', 'log_cleared' => '1' ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $settings = WP_Prohibition_Core::get_settings();
        $log      = WP_Prohibition_Logger::get_entries( 50 );
        ?>
        <div class="wrap">
            <h1>WP Prohibition — блокировка иностранных почт</h1>

            <?php if ( isset( $_GET['updated'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p>Настройки сохранены.</p></div>
            <?php endif; ?>
            <?php if ( isset( $_GET['log_cleared'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p>Журнал очищен.</p></div>
            <?php endif; ?>

            <div class="wp-prohibition-card" style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:20px;margin-top:16px;max-width:900px;">
                <h2 style="margin-top:0;">Правовое основание</h2>
                <p>Ограничение на регистрацию/вход с иностранных почтовых сервисов установлено Федеральным законом от 31.07.2023 № 406-ФЗ «О внесении изменений в Федеральный закон "Об информации, информационных технологиях и о защите информации"». Разрешены домены: mail.ru, yandex.ru, rambler.ru, bk.ru и другие домены .ru / .su / .рф.</p>
            </div>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px;max-width:900px;">
                <?php wp_nonce_field( 'wp_prohibition_save_settings' ); ?>
                <input type="hidden" name="action" value="wp_prohibition_save_settings">

                <div class="wp-prohibition-card" style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:20px;">
                    <h2 style="margin-top:0;">Основные настройки</h2>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row">Модуль включён</th>
                            <td><label><input type="checkbox" name="enabled" value="1" <?php checked( $settings['enabled'], 1 ); ?>> Включить проверку почтовых доменов</label></td>
                        </tr>
                        <tr>
                            <th scope="row">Где проверять</th>
                            <td>
                                <label style="display:block;margin-bottom:6px;"><input type="checkbox" name="check_registration" value="1" <?php checked( $settings['check_registration'], 1 ); ?>> Регистрация (стандартная WordPress)</label>
                                <label style="display:block;margin-bottom:6px;"><input type="checkbox" name="check_login" value="1" <?php checked( $settings['check_login'], 1 ); ?>> Вход (wp-login.php, /wp-admin/, кастомные формы через wp_signon)</label>
                                <label style="display:block;margin-bottom:6px;"><input type="checkbox" name="check_woocommerce" value="1" <?php checked( $settings['check_woocommerce'], 1 ); ?>> WooCommerce (регистрация и вход в личный кабинет)</label>
                                <label style="display:block;"><input type="checkbox" name="check_admin_sessions" value="1" <?php checked( $settings['check_admin_sessions'], 1 ); ?>> Жёсткая проверка уже открытых сессий при заходе в /wp-admin/</label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Администраторы</th>
                            <td>
                                <label><input type="checkbox" name="exempt_administrators" value="1" <?php checked( $settings['exempt_administrators'], 1 ); ?>> Не проверять пользователей с правами администратора (рекомендуется — защита от случайной блокировки владельца сайта)</label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Дополнительные разрешённые домены</th>
                            <td>
                                <textarea name="extra_allowed_domains" rows="5" class="large-text" placeholder="company.com&#10;*.example.ru"><?php echo esc_textarea( implode( "\n", (array) $settings['extra_allowed_domains'] ) ); ?></textarea>
                                <p class="description">По одному домену на строку. Поддерживается wildcard для поддоменов: <code>*.example.ru</code>.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Текст уведомления</th>
                            <td>
                                <textarea name="notice_message" rows="5" class="large-text"><?php echo esc_textarea( $settings['notice_message'] ); ?></textarea>
                                <p class="description">Этот текст показывается пользователю при отказе в регистрации или входе.</p>
                            </td>
                        </tr>
                    </table>
                </div>

                <p class="submit"><button type="submit" class="button button-primary">Сохранить настройки</button></p>
            </form>

            <div class="wp-prohibition-card" style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:20px;margin-top:16px;max-width:900px;">
                <h2 style="margin-top:0;">Журнал заблокированных попыток (последние 50)</h2>
                <?php if ( empty( $log ) ) : ?>
                    <p>Пока не было заблокированных попыток.</p>
                <?php else : ?>
                    <table class="widefat striped">
                        <thead>
                            <tr>
                                <th>Дата/время</th>
                                <th>Где</th>
                                <th>Email</th>
                                <th>Домен</th>
                                <th>IP</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ( $log as $entry ) : ?>
                            <tr>
                                <td><?php echo esc_html( $entry['time'] ); ?></td>
                                <td><?php echo esc_html( $entry['context'] ); ?></td>
                                <td><?php echo esc_html( $entry['email'] ); ?></td>
                                <td><?php echo esc_html( $entry['domain'] ); ?></td>
                                <td><?php echo esc_html( $entry['ip'] ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px;">
                        <?php wp_nonce_field( 'wp_prohibition_clear_log' ); ?>
                        <input type="hidden" name="action" value="wp_prohibition_clear_log">
                        <button type="submit" class="button">Очистить журнал</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="wp-prohibition-card" style="background:#fff;border:1px solid #ccd0d4;border-radius:6px;padding:20px;margin-top:16px;max-width:900px;">
                <h3 style="margin-bottom:4px;">История версий</h3>
                <h4 style="margin-bottom:4px;">v1.0.0</h4>
                <ul style="margin-left:20px;list-style:disc;">
                    <li>Первый релиз: блокировка регистрации и входа (включая WooCommerce и /wp-admin/) с почтовых доменов, не относящихся к российским сервисам, согласно ФЗ № 406-ФЗ от 31.07.2023.</li>
                </ul>
            </div>
        </div>
        <?php
    }
}
