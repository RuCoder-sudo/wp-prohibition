<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'wp_prohibition_settings' );
delete_option( 'wp_prohibition_log' );
