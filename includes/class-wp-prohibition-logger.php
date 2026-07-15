<?php
/**
 * Простой журнал заблокированных попыток регистрации/входа.
 * Хранится в опции БД (без создания отдельной таблицы), с ограничением
 * по количеству записей, чтобы опция не разрасталась бесконечно.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WP_Prohibition_Logger {

    const MAX_ENTRIES = 300;

    public static function log( $context, $email, $reason = '' ) {
        $entries = get_option( WP_PROHIBITION_LOG_KEY, array() );
        if ( ! is_array( $entries ) ) {
            $entries = array();
        }

        $entries[] = array(
            'time'    => current_time( 'mysql' ),
            'context' => sanitize_text_field( $context ),
            'email'   => sanitize_text_field( $email ),
            'domain'  => WP_Prohibition_Core::get_email_domain( $email ),
            'ip'      => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
            'reason'  => sanitize_text_field( $reason ),
        );

        if ( count( $entries ) > self::MAX_ENTRIES ) {
            $entries = array_slice( $entries, -1 * self::MAX_ENTRIES );
        }

        update_option( WP_PROHIBITION_LOG_KEY, $entries, false );
    }

    public static function get_entries( $limit = 50 ) {
        $entries = get_option( WP_PROHIBITION_LOG_KEY, array() );
        if ( ! is_array( $entries ) ) {
            return array();
        }
        $entries = array_reverse( $entries );
        return array_slice( $entries, 0, $limit );
    }

    public static function get_count() {
        $entries = get_option( WP_PROHIBITION_LOG_KEY, array() );
        return is_array( $entries ) ? count( $entries ) : 0;
    }

    public static function clear() {
        delete_option( WP_PROHIBITION_LOG_KEY );
    }
}
