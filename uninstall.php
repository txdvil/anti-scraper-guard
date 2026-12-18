<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'asg_options' );
delete_option( 'asg_log' );
delete_option( 'asg_ai_hits' );
delete_option( 'asg_db_ver' );

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_asg\\_%' OR option_name LIKE '\\_transient\\_timeout\\_asg\\_%'" ); // phpcs:ignore
