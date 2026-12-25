<?php
/**
 * Plugin Name:       SeraVerra AI GEO Readiness
 * Plugin URI:        https://seraverra.com
 * Description:       Run Seraverra's free crawler-access check from inside wp-admin: can AI assistants read your site? Wraps the Seraverra scan API; sends only the address you check.
 * Version:           0.3.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Seraverra
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       seraverra-ai-geo-readiness
 */

/**
 * File: seraverra-ai-readiness/seraverra-ai-readiness.php
 * Developer: Kuang Z.
 * Co-developers: Parker M., Simon C.
 *
 * Change history:
 *   2026-11-30  Created.
 *   2026-12-16  Directory review fixes: home path, named sitemap, external-services disclosure.
 *   2026-12-18  Directory review fixes: admin escaping, wp_parse_url, wp_strip_all_tags, text domain.
 *   2026-12-19  0.3.2 rebuilt on the directory-review fixes.
 *   2026-12-22  0.3.3: the purchase link carries nothing of the site (#993043).
 */

if (!defined('ABSPATH')) { exit; }

define('SERAVERRA_PLUGIN_VERSION', '0.3.3');

require_once plugin_dir_path(__FILE__) . 'includes/class-seraverra-api.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-seraverra-local.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-seraverra-deference.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-seraverra-sitemap.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-seraverra-upkeep.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-seraverra-admin.php';

add_action('plugins_loaded', array('Seraverra_Admin', 'init'));
