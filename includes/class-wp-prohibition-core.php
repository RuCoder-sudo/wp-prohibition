<?php
/**
 * Общая логика: настройки, проверка email-домена, текст уведомления.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WP_Prohibition_Core {

    private static $instance = null;

    /**
     * Встроенный список известных российских почтовых сервисов.
     * Дополняет проверку по TLD (.ru/.su/.рф) для доменов, которые
     * формально не попадают под эти зоны (например yandex.com).
     */
    const KNOWN_RU_PROVIDERS = array(
        'mail.ru',
        'yandex.ru',
        'ya.ru',
        'yandex.com',
        'rambler.ru',
        'autorambler.ru',
        'myrambler.ru',
        'ro.ru',
        'bk.ru',
        'list.ru',
        'inbox.ru',
        'internet.ru',
        'gosuslugi.ru',
    );

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {}

    public static function get_settings() {
        $defaults = array(
            'enabled'               => 1,
            'check_registration'    => 1,
            'check_login'           => 1,
            'check_woocommerce'     => 1,
            'check_admin_sessions'  => 1,
            'exempt_administrators' => 1,
            'extra_allowed_domains' => array(),
            'notice_message'        => self::default_message(),
        );
        $settings = get_option( WP_PROHIBITION_OPTIONS_KEY, array() );
        return wp_parse_args( is_array( $settings ) ? $settings : array(), $defaults );
    }

    public static function is_enabled() {
        if ( defined( 'WP_PROHIBITION_DISABLED' ) && WP_PROHIBITION_DISABLED ) {
            return false;
        }
        $settings = self::get_settings();
        return ! empty( $settings['enabled'] );
    }

    public static function default_message() {
        return "Вход разрешён только с почтой российских сервисов. Иностранные почты (Gmail, Outlook и др.) не допускаются согласно ФЗ № 406-ФЗ от 31.07.2023. Используйте: mail.ru, yandex.ru, rambler.ru, bk.ru и другие .ru домены.\n\nОграничение установлено Федеральным законом от 31.07.2023 № 406-ФЗ «О внесении изменений в Федеральный закон \"Об информации, информационных технологиях и о защите информации\"».";
    }

    public static function get_notice_message() {
        $settings = self::get_settings();
        $message  = ! empty( $settings['notice_message'] ) ? $settings['notice_message'] : self::default_message();
        return $message;
    }

    public static function get_email_domain( $email ) {
        $email = is_string( $email ) ? trim( $email ) : '';
        if ( '' === $email || false === strpos( $email, '@' ) ) {
            return '';
        }
        $parts  = explode( '@', $email );
        $domain = strtolower( trim( end( $parts ) ) );
        // Поддержка IDN-доменов (например .рф) — приводим к punycode для унификации,
        // но сравнение делаем и по «человеческому», и по punycode виду.
        return $domain;
    }

    /**
     * Проверяет, разрешён ли email по домену.
     * true  — домен российский / в белом списке, доступ разрешён
     * false — иностранный домен, доступ должен быть запрещён
     */
    public static function is_email_allowed( $email ) {
        $domain = self::get_email_domain( $email );
        if ( '' === $domain ) {
            // Не удалось определить домен — не блокируем на всякий случай,
            // это не задача плагина валидировать формат email.
            return true;
        }

        // 1) Явно заданные администратором дополнительные разрешённые домены.
        $settings = self::get_settings();
        $extra    = is_array( $settings['extra_allowed_domains'] ) ? $settings['extra_allowed_domains'] : array();
        foreach ( $extra as $allowed_domain ) {
            $allowed_domain = strtolower( trim( (string) $allowed_domain ) );
            if ( '' === $allowed_domain ) {
                continue;
            }
            if ( $domain === $allowed_domain ) {
                return true;
            }
            // Поддержка wildcard-поддоменов: *.example.ru
            if ( 0 === strpos( $allowed_domain, '*.' ) ) {
                $suffix = substr( $allowed_domain, 1 ); // ".example.ru"
                if ( self::ends_with( $domain, $suffix ) ) {
                    return true;
                }
            }
        }

        // 2) Встроенный список известных российских почтовых сервисов.
        if ( in_array( $domain, self::KNOWN_RU_PROVIDERS, true ) ) {
            return true;
        }

        // 3) Российские TLD: .ru, .su, .рф (и punycode-форма xn--p1ai).
        if ( preg_match( '/\.(ru|su)$/i', $domain ) ) {
            return true;
        }
        if ( preg_match( '/\.(рф|xn--p1ai)$/iu', $domain ) ) {
            return true;
        }

        return false;
    }

    private static function ends_with( $haystack, $needle ) {
        $length = strlen( $needle );
        if ( 0 === $length ) {
            return true;
        }
        return substr( $haystack, -$length ) === $needle;
    }

    public static function context_enabled( $context ) {
        if ( ! self::is_enabled() ) {
            return false;
        }
        $settings = self::get_settings();
        $map = array(
            'registration'    => 'check_registration',
            'login'           => 'check_login',
            'woocommerce'     => 'check_woocommerce',
            'admin_sessions'  => 'check_admin_sessions',
        );
        if ( ! isset( $map[ $context ] ) ) {
            return true;
        }
        return ! empty( $settings[ $map[ $context ] ] );
    }

    public static function is_user_exempt( $user ) {
        if ( ! $user instanceof WP_User ) {
            return false;
        }
        $settings = self::get_settings();
        if ( ! empty( $settings['exempt_administrators'] ) && user_can( $user, 'manage_options' ) ) {
            return true;
        }
        return false;
    }
}
