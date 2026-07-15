<?php
/**
 * Блокировка входа с иностранной почтой.
 *
 * 1) Хук authenticate (высокий приоритет — после того, как WordPress
 *    уже нашёл пользователя по логину/паролю/email) перехватывает
 *    ЛЮБОЙ вход: стандартную wp-login.php, вход в /wp-admin/ (он тоже
 *    ведёт на wp-login.php), вход через WooCommerce «Мой аккаунт» и
 *    любую кастомную форму, использующую wp_signon()/wp_authenticate().
 *
 * 2) Хук admin_init — жёсткая проверка уже вошедших пользователей
 *    (например, если аккаунт с иностранной почтой был создан до
 *    установки плагина, или сессия открыта в другом браузере). При
 *    заходе в /wp-admin/ такой пользователь немедленно разлогинивается.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WP_Prohibition_Login {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_filter( 'authenticate', array( $this, 'check_authenticate' ), 30, 1 );
        add_action( 'admin_init',   array( $this, 'check_admin_session' ) );
    }

    public function check_authenticate( $user ) {
        if ( ! WP_Prohibition_Core::context_enabled( 'login' ) ) {
            return $user;
        }
        if ( ! ( $user instanceof WP_User ) ) {
            // Логин/пароль уже неверны, либо это WP_Error от предыдущих
            // фильтров — не подменяем сообщение, отдаём как есть.
            return $user;
        }
        if ( WP_Prohibition_Core::is_user_exempt( $user ) ) {
            return $user;
        }
        if ( WP_Prohibition_Core::is_email_allowed( $user->user_email ) ) {
            return $user;
        }

        WP_Prohibition_Logger::log( 'login', $user->user_email, 'domain_not_allowed' );

        return new WP_Error( 'wp_prohibition_foreign_email', WP_Prohibition_Core::get_notice_message() );
    }

    /**
     * Жёсткая блокировка /wp-admin/ для уже авторизованных пользователей
     * с недопустимым доменом почты (например, учётная запись создана до
     * установки плагина или включения этой проверки).
     */
    public function check_admin_session() {
        if ( ! WP_Prohibition_Core::context_enabled( 'admin_sessions' ) ) {
            return;
        }
        if ( wp_doing_ajax() ) {
            return; // не рвём фоновые admin-ajax запросы самого WP
        }

        $user = wp_get_current_user();
        if ( ! $user || ! $user->exists() ) {
            return;
        }
        if ( WP_Prohibition_Core::is_user_exempt( $user ) ) {
            return;
        }
        if ( WP_Prohibition_Core::is_email_allowed( $user->user_email ) ) {
            return;
        }

        WP_Prohibition_Logger::log( 'admin_session', $user->user_email, 'domain_not_allowed' );

        wp_logout();
        wp_die(
            esc_html( WP_Prohibition_Core::get_notice_message() ),
            esc_html__( 'Доступ запрещён', 'wp-prohibition' ),
            array( 'response' => 403, 'back_link' => true )
        );
    }
}
