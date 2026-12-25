<?php
/**
 * File: seraverra-ai-readiness/uninstall.php
 * Developer: Kuang Z.
 * Co-developers: Parker M., Simon C.
 *
 * Change history:
 *   2026-11-30  Created.
 */

/* Remove everything the plugin stored: the last-check transient,
   the API base option, and #990280's builder state (the generated
   files' content, the auto-fix toggle, the rewrite version mark).
   No file was ever written to disk, so nothing else remains. */
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }
delete_transient('seraverra_last_check');
delete_option('seraverra_api_base');
delete_option('seraverra_generated_robots');
delete_option('seraverra_generated_llms');
delete_option('seraverra_autofix');
delete_option('seraverra_files_version');
delete_option('seraverra_watch_last');
delete_option('seraverra_watch_report');
delete_option('seraverra_upkeep_report');
delete_option('seraverra_last_pass');
delete_option('seraverra_license_key');
delete_option('seraverra_license_state');
delete_option('seraverra_license_message');
