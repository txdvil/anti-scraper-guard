<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'asg_options' );
delete_option( 'asg_log' );

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_asg\\_%' OR option_name LIKE '\\_transient\\_timeout\\_asg\\_%'" ); // phpcs:ignore
