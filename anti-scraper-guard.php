<?php
/**
 * Plugin Name:       Anti Scraper Guard
 * Description:       Mempersulit pencurian artikel lewat RSS, REST API, bot scraper, bot AI, dan copy-paste. Plus IndexNow dan watermark gambar otomatis.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            txdvil
 * Plugin URI:        https://github.com/txdvil/anti-scraper-guard
 * Update URI:        https://github.com/txdvil/anti-scraper-guard
 * License:           GPL-2.0-or-later
 * Text Domain:       anti-scraper-guard
 */

defined( 'ABSPATH' ) || exit;

define( 'ASG_VERSION', '1.1.0' );
define( 'ASG_FILE', __FILE__ );
define( 'ASG_DIR', plugin_dir_path( __FILE__ ) );
define( 'ASG_URL', plugin_dir_url( __FILE__ ) );

require_once ASG_DIR . 'includes/class-asg-options.php';
require_once ASG_DIR . 'includes/class-asg-log.php';
require_once ASG_DIR . 'includes/class-asg-feed.php';
require_once ASG_DIR . 'includes/class-asg-rest.php';
require_once ASG_DIR . 'includes/class-asg-bots.php';
require_once ASG_DIR . 'includes/class-asg-ailog.php';
require_once ASG_DIR . 'includes/class-asg-copy.php';
require_once ASG_DIR . 'includes/class-asg-indexnow.php';
require_once ASG_DIR . 'includes/class-asg-watermark.php';
require_once ASG_DIR . 'includes/class-asg-updater.php';

ASG_Options::maybe_upgrade();
ASG_Updater::init();

if ( is_admin() ) {
	require_once ASG_DIR . 'includes/class-asg-admin.php';
	ASG_Admin::init();
}

ASG_Feed::init();
ASG_Rest::init();
ASG_Bots::init();
ASG_AiLog::init();
ASG_Copy::init();
ASG_IndexNow::init();
ASG_Watermark::init();

register_activation_hook( __FILE__, function () {
	// Log tidak perlu di-autoload di setiap request.
	add_option( ASG_Log::KEY, array(), '', 'no' );
	add_option( ASG_AiLog::KEY, array(), '', 'no' );
	if ( false === get_option( ASG_Options::KEY ) ) {
		add_option( ASG_Options::KEY, ASG_Options::defaults() );
	}
} );
