<?php
/**
 * Блокировка регистрации с иностранной почтой.
 *
 * Два уровня защиты:
 * 1) "Мягкий" — стандартные фильтры registration_errors /
 *    woocommerce_registration_errors, которые красиво показывают
 *    ошибку в самой форме до создания пользователя.
 * 2) "Жёсткий" (страховка) — хук user_register, который срабатывает
 *    ВСЕГДА при создании нового пользователя, независимо от того, какой
 *    плагин/тема/форма его создала (все они в итоге вызывают
 *    wp_insert_user()). Если пользователь с недопустимым доменом всё же
 *    был создан (например, кастомной формой, которая не проверяет
 *    registration_errors) — плагин немедленно удаляет его и блокирует
 *    выполнение запроса с уведомлением.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WP_Prohibition_Registration {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_filter( 'registration_errors',            array( $this, 'check_registration_errors' ), 10, 3 );
        add_filter( 'woocommerce_registration_errors', array( $this, 'check_registration_errors' ), 10, 3 );
        add_action( 'user_register',                  array( $this, 'safety_net_after_insert' ), 1 );
    }

    public function check_registration_errors( $errors, $sanitized_user_login, $user_email ) {
        if ( ! WP_Prohibition_Core::context_enabled( 'registration' ) ) {
            return $errors;
        }
        if ( ! WP_Prohibition_Core::is_email_allowed( $user_email ) ) {
            if ( ! $errors instanceof WP_Error ) {
                $errors = new WP_Error();
            }
            $errors->add( 'wp_prohibition_foreign_email', WP_Prohibition_Core::get_notice_message() );
            WP_Prohibition_Logger::log( 'registration', $user_email, 'domain_not_allowed' );
        }
        return $errors;
    }

    /**
     * Страховочный хук: если пользователя с недопустимым доменом всё же
     * создали (минуя фильтры выше), удаляем его и жёстко останавливаем запрос.
     */
    public function safety_net_after_insert( $user_id ) {
        if ( ! WP_Prohibition_Core::context_enabled( 'registration' ) ) {
            return;
        }
        if ( defined( 'WP_CLI' ) && WP_CLI ) {
            return; // не мешаем административным операциям через CLI
        }

        $user = get_userdata( $user_id );
        if ( ! $user || WP_Prohibition_Core::is_user_exempt( $user ) ) {
            return;
        }
        if ( WP_Prohibition_Core::is_email_allowed( $user->user_email ) ) {
            return;
        }

        WP_Prohibition_Logger::log( 'registration_safety_net', $user->user_email, 'created_then_blocked' );

        // Удаляем только что созданного пользователя, чтобы регистрация
        // не осталась "наполовину успешной".
        if ( ! function_exists( 'wp_delete_user' ) ) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        wp_delete_user( $user_id );

        wp_die(
            esc_html( WP_Prohibition_Core::get_notice_message() ),
            esc_html__( 'Регистрация запрещена', 'wp-prohibition' ),
            array( 'response' => 403, 'back_link' => true )
        );
    }
}
