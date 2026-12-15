<?php
/**
 * Plugin Name:       Prexies Galleries
 * Description:       Game-day photo galleries for every Prexies team: galleries, sports, jersey tagging from Lightroom keywords, chunked bulk uploads, on-demand download sizes and a REST API for the Little Prexies theme.
 * Version:           0.5.11
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Chris Crawford Design
 * License:           GPL-2.0-or-later
 * Text Domain:       prexies-galleries
 */

namespace Prexies\Galleries;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.5.11';
const CPT     = 'prexies_gallery';
const FILE    = __FILE__;

define( 'PREXIES_GALLERIES_DIR', plugin_dir_path( __FILE__ ) );
define( 'PREXIES_GALLERIES_URL', plugin_dir_url( __FILE__ ) );

require_once __DIR__ . '/includes/content.php';
require_once __DIR__ . '/includes/urls.php';
require_once __DIR__ . '/includes/media.php';
require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/rest.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/requests.php';
require_once __DIR__ . '/includes/contact-email.php';
require_once __DIR__ . '/includes/storage.php';
require_once __DIR__ . '/includes/images.php';
require_once __DIR__ . '/includes/watermark.php';
require_once __DIR__ . '/includes/stats.php';
require_once __DIR__ . '/includes/hero.php';
require_once __DIR__ . '/includes/ai.php';
require_once __DIR__ . '/includes/seo.php';
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/cli.php';
}

register_activation_hook( __FILE__, __NAMESPACE__ . '\\activate' );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );
