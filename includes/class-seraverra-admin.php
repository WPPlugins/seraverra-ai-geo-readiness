<?php
/**
 * Seraverra admin layer: one wp-admin page, "AI Readiness".
 * Capability: manage_options. The check runs through admin-ajax
 * with a nonce; the last model is kept in a transient so the page
 * renders the result on revisit without re-spending the API's
 * daily free budget.
 *
 * File: seraverra-ai-readiness/includes/class-seraverra-admin.php
 * Developer: Kuang Z.
 * Co-developers: Parker M., Simon C.
 *
 * Change history:
 *   2026-11-30  Created.
 *   2026-12-16  Directory review fixes: home path, named sitemap, external-services disclosure.
 *   2026-12-18  Directory review fixes: admin escaping, wp_parse_url, wp_strip_all_tags, text domain.
 *   2026-12-18  Escaped output spacing made byte-identical; construction note added.
 *   2026-12-18  Allowed HTML keeps the id on buttons and spans.
 *   2026-12-19  0.3.2 rebuilt on the directory-review fixes.
 *   2026-12-20  Screen text and messages made translatable
 *   2026-12-20  Fixed values moved to constants
 */

if (!defined('ABSPATH')) { exit; }

class Seraverra_Admin {

    const PAGE_SLUG = 'seraverra-ai-readiness';

    /** The tags and attributes the composed renderers emit — the
     *  wp_kses allowlist for their echo seats. Every variable inside
     *  the renderers is escaped at construction; this list is the
     *  census of the markup itself (2026-12-17, #991374 cure round). */
    const ALLOWED_HTML = array(
        'a' => array('href' => true, 'class' => true, 'target' => true, 'rel' => true),
        'form' => array('method' => true, 'action' => true, 'class' => true, 'id' => true),
        'input' => array('type' => true, 'name' => true, 'value' => true, 'id' => true, 'class' => true, 'autocomplete' => true, 'placeholder' => true, 'checked' => true, 'readonly' => true, 'disabled' => true),
        'textarea' => array('name' => true, 'id' => true, 'class' => true, 'rows' => true, 'cols' => true, 'readonly' => true),
        'button' => array('type' => true, 'class' => true, 'name' => true, 'value' => true, 'id' => true),
        'label' => array('for' => true, 'class' => true),
        'span' => array('class' => true, 'aria-hidden' => true, 'id' => true),
        'div' => array('class' => true, 'id' => true),
        'p' => array('class' => true),
        'h1' => array('class' => true), 'h2' => array('class' => true),
        'h3' => array('class' => true), 'h4' => array('class' => true),
        'strong' => array('class' => true), 'em' => array('class' => true),
        'code' => array('class' => true),
        'ul' => array('class' => true), 'li' => array('class' => true),
        'table' => array('class' => true), 'thead' => array(), 'tbody' => array(),
        'tr' => array('class' => true),
        'td' => array('class' => true, 'colspan' => true, 'rowspan' => true),
        'th' => array('class' => true, 'colspan' => true, 'rowspan' => true, 'scope' => true),
        'br' => array('class' => true),
    );
    const TRANSIENT = 'seraverra_last_check';
    const NONCE_ACTION = 'seraverra_run_check';
    const PASS_EVENT = 'seraverra_monthly_pass';
    /** The Seraverra website, base of every outbound link. */
    const SITE_URL = 'https://seraverra.com';
    /** Characters of the license key shown on screen. */
    const KEY_TAIL = 4;
    /** Highest score the full report gives. */
    const MAX_SCORE = 100;
    /** HTTP status for a request without permission. */
    const FORBIDDEN = 403;
    private static $watch_queued = false;

    /**
     * Registers every hook: the admin page, the check endpoint, file serving, the upkeep pass and its watchers.
     *
     * Changed: 2026-11-30 created.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('wp_ajax_seraverra_run_check', array(__CLASS__, 'ajax_run_check'));
        // #990280: the builders' serving + consent wiring.
        add_filter('robots_txt', array(__CLASS__, 'filter_robots_txt'), 20, 2);
        add_action('init', array(__CLASS__, 'llms_rewrite'));
        add_filter('query_vars', array(__CLASS__, 'llms_query_var'));
        add_action('template_redirect', array(__CLASS__, 'serve_llms'));
        add_action('admin_post_seraverra_apply_files', array(__CLASS__, 'apply_files'));
        add_action('admin_post_seraverra_activate_license', array(__CLASS__, 'activate_license'));
        add_action('save_post', array(__CLASS__, 'maybe_refresh'));
        // #991383 (K1): any content, settings or plugin change
        // queues one local re-read for the end of the request.
        foreach (array('save_post', 'deleted_post', 'update_option_blog_public', 'activated_plugin', 'deactivated_plugin', 'upgrader_process_complete') as $hook) {
            add_action($hook, array(__CLASS__, 'queue_watch'));
        }
        add_action('shutdown', array(__CLASS__, 'run_watch'));
        // #991383 (K4): the monthly pass, on WordPress's own scheduler.
        add_filter('cron_schedules', array(__CLASS__, 'cron_schedules'));
        add_action('init', array(__CLASS__, 'schedule_pass'));
        add_action(self::PASS_EVENT, array(__CLASS__, 'monthly_pass'));
    }

    /**
     * Adds the AI Readiness page to the admin menu.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function menu() {
        add_menu_page(
            __('AI Readiness — Seraverra', 'seraverra-ai-geo-readiness'),
            __('AI Readiness', 'seraverra-ai-geo-readiness'),
            'manage_options',
            self::PAGE_SLUG,
            array(__CLASS__, 'render_page'),
            'dashicons-search',
            76
        );
    }

    /**
     * Loads the page's style and script on this plugin's page only.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function assets($hook) {
        if ($hook !== 'toplevel_page_' . self::PAGE_SLUG) { return; }
        wp_enqueue_style('seraverra-admin', plugins_url('assets/css/admin.css', dirname(__FILE__)), array(), SERAVERRA_PLUGIN_VERSION);
        wp_enqueue_script('seraverra-admin', plugins_url('assets/js/admin.js', dirname(__FILE__)), array(), SERAVERRA_PLUGIN_VERSION, true);
        wp_localize_script('seraverra-admin', 'SeraverraCheck', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce(self::NONCE_ACTION),
            'i18n'    => array(
                'failedTitle'  => __('The check could not be run', 'seraverra-ai-geo-readiness'),
                'failedText'   => __('The check could not be run.', 'seraverra-ai-geo-readiness'),
                'networkText'  => __('Your site could not reach the check service. Please try again.', 'seraverra-ai-geo-readiness'),
            ),
        ));
    }

    /**
     * AJAX endpoint: runs the free or full check for an address and returns the rendered result.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function ajax_run_check() {
        if (!current_user_can('manage_options')) { wp_send_json_error(array('message' => __('You do not have permission to run the check.', 'seraverra-ai-geo-readiness')), self::FORBIDDEN); }
        check_ajax_referer(self::NONCE_ACTION, 'nonce');
        $url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
        if ($url === '') { wp_send_json_error(array('message' => __('Enter a website address to check.', 'seraverra-ai-geo-readiness'))); }
        $model = null;
        if (self::full_unlocked()) {
            $key = (string) get_option('seraverra_license_key', '');
            if ($key !== '') {
                $full = Seraverra_API::run_full_report($url, $key, home_url('/'));
                if ($full['state'] === 'license') {
                    // #991384: the server judges this license not
                    // active (lapsed, or bound to another site).
                    // Correct the stored state from the answer and
                    // run the free check, so the page tells one
                    // story; the License card shows the same state
                    // and the server's words.
                    $known = array('invalid', 'expired', 'wrong_site');
                    update_option('seraverra_license_state', in_array($full['license_state'], $known, true) ? $full['license_state'] : 'invalid');
                    if (!empty($full['message'])) { update_option('seraverra_license_message', $full['message']); }
                } else {
                    $model = $full;
                }
            }
        }
        if ($model === null) { $model = Seraverra_API::run_check($url); }
        $model['checked_at'] = time();
        $model['requested_url'] = $url;
        set_transient(self::TRANSIENT, $model, DAY_IN_SECONDS);
        wp_send_json_success(array('html' => self::result_html($model)));
    }

    /**
     * Renders the admin page with its Free Scan and Free Tools tabs.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-18 directory review fixes: admin escaping, wp_parse_url, wp_strip_all_tags, text domain.
     * Changed: 2026-12-19 0.3.2 rebuilt on the directory-review fixes.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function render_page() {
        if (!current_user_can('manage_options')) { return; }
        // #990280: two tabs in the product's own names — Free Scan
        // (this page as it has always rendered) and Free Tools (the
        // local builders). WordPress's nav-tab idiom, plain links.
        $tab = (isset($_GET['tab']) && sanitize_key(wp_unslash($_GET['tab'])) === 'tools') ? 'tools' : 'scan'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
        ?>
        <div class="wrap seraverra-wrap">
            <h1><?php esc_html_e('AI Readiness — Seraverra', 'seraverra-ai-geo-readiness'); ?></h1>
            <h2 class="nav-tab-wrapper">
                <a href="<?php echo esc_url(admin_url('admin.php?page=' . self::PAGE_SLUG)); ?>" class="nav-tab<?php echo $tab === 'scan' ? ' nav-tab-active' : ''; ?>"><?php esc_html_e('Free Scan', 'seraverra-ai-geo-readiness'); ?></a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=' . self::PAGE_SLUG . '&tab=tools')); ?>" class="nav-tab<?php echo $tab === 'tools' ? ' nav-tab-active' : ''; ?>"><?php esc_html_e('Free Tools', 'seraverra-ai-geo-readiness'); ?></a>
            </h2>
            <?php if ($tab === 'tools') { echo wp_kses(self::tools_html(), self::ALLOWED_HTML); } else { echo wp_kses(self::scan_html(), self::ALLOWED_HTML); } ?>
        </div>
        <?php
    }

    /** The Free Scan tab: the page exactly as it rendered before
      * the tabs — the check, its last result, the local read.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-18 directory review fixes: admin escaping, wp_parse_url, wp_strip_all_tags, text domain.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function scan_html() {
        $last = get_transient(self::TRANSIENT);
        $default_url = home_url('/');
        ob_start();
        ?>
            <p class="seraverra-intro"><?php esc_html_e('Can AI assistants read your site? This free check asks the Seraverra scan service to look at a site the way AI crawlers do — starting with whether they are allowed in at all. It is a free check, not a full scan.', 'seraverra-ai-geo-readiness'); ?></p>
            <div class="seraverra-run card">
                <label for="seraverra-url"><strong><?php esc_html_e('Website to check', 'seraverra-ai-geo-readiness'); ?></strong></label>
                <input type="url" id="seraverra-url" class="regular-text" value="<?php echo esc_url(is_array($last) && !empty($last['requested_url']) ? $last['requested_url'] : $default_url); ?>" />
                <button type="button" class="button button-primary" id="seraverra-run"><?php esc_html_e('Run the crawler-access check', 'seraverra-ai-geo-readiness'); ?></button>
                <span class="spinner" id="seraverra-spinner"></span>
                <p class="description"><?php esc_html_e('The free check sends only this address to the Seraverra scan service. If you run the full report with a license, it also sends this site\'s home address and your license key.', 'seraverra-ai-geo-readiness'); ?></p>
            </div>
            <div id="seraverra-result">
                <?php if (is_array($last)) { echo wp_kses(self::result_html($last), self::ALLOWED_HTML); } ?>
            </div>
            <?php echo wp_kses(self::local_html(), self::ALLOWED_HTML); ?>
            <p class="seraverra-foot"><?php
                echo wp_kses(sprintf(
                    /* translators: %s: link to the Seraverra website. */
                    __('Powered by %s — the full scan covers every check, explains each finding, and tracks your score over time.', 'seraverra-ai-geo-readiness'),
                    '<a href="' . esc_url(self::SITE_URL) . '" target="_blank" rel="noopener">Seraverra</a>'
                ), self::ALLOWED_HTML);
            ?></p>
        <?php
        return ob_get_clean();
    }

    // ── #990280: the Free Tools tab — the local builders ────────

    /**
     * The generated pair, built from this install's own data.
     *
     * Changed: 2026-11-30 created.
     */
    private static function build_files() {
        $cur = Seraverra_Local::current_robots();
        $site = Seraverra_Local::site_data();
        return array(
            'robots' => Seraverra_Local::generate_robots($cur['content'], $site),
            'llms'   => Seraverra_Local::generate_llms($site),
        );
    }

    /** Serving robots.txt: the applied generated content when it
     *  stands, through WordPress's own filter. A site that asks
      * search engines away (not public) is never overridden.
     *
     * Changed: 2026-11-30 created.
     */
    public static function filter_robots_txt($output, $public) {
        if (!$public) { return $output; }
        return Seraverra_Local::served_robots(get_option('seraverra_generated_robots', ''), $output);
    }

    /**
     * Adds the /llms.txt rewrite rule, flushing rules once per plugin version.
     *
     * Changed: 2026-11-30 created.
     */
    public static function llms_rewrite() {
        add_rewrite_rule('^llms\.txt$', 'index.php?seraverra_llms=1', 'top');
        if (get_option('seraverra_files_version') !== SERAVERRA_PLUGIN_VERSION) {
            flush_rewrite_rules(false);
            update_option('seraverra_files_version', SERAVERRA_PLUGIN_VERSION);
        }
    }

    /**
     * Registers the query variable the /llms.txt rule sets.
     *
     * Changed: 2026-11-30 created.
     */
    public static function llms_query_var($vars) { $vars[] = 'seraverra_llms'; return $vars; }

    /** #991381: who else serves /llms.txt, if anyone — the live
     *  values (suite constants + options) read into the pure
      * detector. When it defers, this plugin stands down.
     *
     * Changed: 2026-11-30 created.
     */
    public static function llms_deference() {
        return Seraverra_Deference::state(array(
            'yoast'      => Seraverra_Deference::yoast_on(defined('WPSEO_VERSION'), get_option('wpseo')),
            'aioseo'     => Seraverra_Deference::aioseo_on(defined('AIOSEO_VERSION') || defined('AIOSEO_FILE'), get_option('aioseo_options')),
            'rankmath'   => Seraverra_Deference::rankmath_on(defined('RANK_MATH_VERSION'), get_option('rank_math_modules')),
            'other_rule' => Seraverra_Deference::other_rule(get_option('rewrite_rules')),
        ));
    }

    /** Serving llms.txt at its own address, virtually — reached
     *  only when no physical llms.txt stands (the web server
      * answers for a physical file before WordPress ever runs).
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-18 allowed HTML keeps the id on buttons and spans.
     */
    public static function serve_llms() {
        if (!get_query_var('seraverra_llms')) { return; }
        if (self::llms_deference()['defer']) { return; } // #991381: another suite serves /llms.txt — stand down, never compete for the address.
        $body = Seraverra_Local::served_llms(get_option('seraverra_generated_llms', ''));
        if ($body === null) { return; }
        status_header(200);
        header('Content-Type: text/plain; charset=utf-8');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- verified construction (2026-12-17, #991374): this response is text/plain; the body reaches this echo only through Seraverra_Local::served_llms(), and it is composed by Seraverra_Local::generate_llms() from the site's own data only - every text value (site name, description, page/post titles and excerpts) passes one_line() there, which strips all tags and collapses whitespace, titles additionally lose their brackets and newlines, and the URLs are WordPress-generated permalinks and the home URL. No request or visitor value enters it, and escaping the composed body would entity-encode the served llms.txt file itself.
        echo $body;
        exit;
    }

    /** #991382: the install's sitemap facts, read inside WordPress
      * (no request to the site itself).
     *
     * Changed: 2026-11-30 created.
     */
    public static function sitemap_context() {
        $active = array();
        foreach (Seraverra_Sitemap::suites() as $slug => $suite) { if (defined($suite['constant'])) { $active[] = $slug; } }
        $core_enabled = false; $core_url = '';
        if (function_exists('wp_sitemaps_get_server')) {
            $server = wp_sitemaps_get_server();
            $core_enabled = $server && method_exists($server, 'sitemaps_enabled') ? (bool) $server->sitemaps_enabled() : false;
        }
        if (function_exists('get_sitemap_url')) { $core_url = (string) get_sitemap_url('index'); }
        return array('public' => (bool) get_option('blog_public'), 'core_enabled' => $core_enabled, 'core_url' => $core_url,
            'home' => home_url('/'), 'suites_active' => $active);
    }

    /**
     * The post types core's sitemap lists (its posts provider).
     *
     * Changed: 2026-11-30 created.
     */
    private static function core_sitemap_types() {
        if (!function_exists('wp_sitemaps_get_server')) { return array(); }
        $server = wp_sitemaps_get_server();
        if (!$server || !isset($server->registry)) { return array(); }
        $provider = $server->registry->get_provider('posts');
        return $provider ? array_keys((array) $provider->get_object_subtypes()) : array();
    }

    /** Published content of the site's public post types, with the
      * standing suite's per-item noindex where it keeps one in post meta.
     *
     * Changed: 2026-11-30 created.
     */
    private static function sitemap_items($standing) {
        $types = function_exists('get_post_types') ? array_values(array_diff(get_post_types(array('public' => true)), array('attachment'))) : array('post', 'page');
        $suites = Seraverra_Sitemap::suites();
        $meta = ($standing['suite'] && !empty($suites[$standing['suite']]['noindex_meta'])) ? $suites[$standing['suite']]['noindex_meta'] : null;
        $items = array();
        foreach ((array) get_posts(array('post_type' => $types, 'post_status' => 'publish', 'numberposts' => 500)) as $p) {
            $noindex = null;
            if ($meta !== null && Seraverra_Sitemap::meta_says_noindex($standing['suite'], get_post_meta($p->ID, $meta, true))) { $noindex = $standing['suite']; }
            $items[] = array('title' => (string) $p->post_title, 'url' => (string) get_permalink($p), 'type' => (string) $p->post_type, 'noindex' => $noindex);
        }
        return $items;
    }

    /**
     * #991382: the three sitemap checks, as the owner reads them.
     *
     * Changed: 2026-11-30 created.
     */
    public static function sitemap_read() {
        $standing = Seraverra_Sitemap::standing(self::sitemap_context());
        $robots = Seraverra_Local::current_robots();
        $check = Seraverra_Sitemap::robots_check($robots['content'], $standing);
        $ex = in_array($standing['state'], array('core', 'suite'), true)
            ? Seraverra_Sitemap::exclusions(self::sitemap_items($standing), $standing, self::core_sitemap_types()) : array();
        return array('standing' => $standing, 'robots' => $check, 'exclusions' => $ex,
            'lines' => Seraverra_Sitemap::report_lines($standing, $check, $ex, $standing['suite'] === 'aioseo'));
    }

    // ── #991383: the upkeep engine's WordPress wiring ───────────
    // Outreach's bounds, in code: upkeep acts only under the
    // owner's Auto-fix toggle, and only on a pair the owner has
    // applied — it never starts serving on its own. Everything
    // here is local; no piece calls the scan service.

    /**
     * Marks that content changed, so the watch runs once at the end of the request.
     *
     * Changed: 2026-11-30 created.
     */
    public static function queue_watch() { self::$watch_queued = true; }

    /** Automatic upkeep runs only with the owner's toggle ON —
      * the toggle alone (Auto-fix is free, #991376).
     *
     * Changed: 2026-11-30 created.
     */
    public static function automation_on() {
        return get_option('seraverra_autofix', '0') === '1';
    }

    /** Is the plugin serving its own llms.txt right now: stored
     *  content stands (serve_llms answers for it). An llms.txt
      * another suite serves counts as present too (#991381).
     *
     * Changed: 2026-11-30 created.
     */
    private static function virtual_llms() {
        return get_option('seraverra_generated_llms', '') !== '' || self::llms_deference()['defer'];
    }

    /**
     * The install's own facts the watch's cause rules read.
     *
     * Changed: 2026-11-30 created.
     */
    private static function watch_context() {
        $state = Seraverra_Local::serve_state();
        $stored = get_option('seraverra_generated_robots', '');
        return array(
            'public'                => (bool) get_option('blog_public'),
            'robots_file'           => $state['robots'] === 'file',
            'llms_file'             => $state['llms'] === 'file',
            'applied'               => $stored !== '' || get_option('seraverra_generated_llms', '') !== '',
            'served_robots_blocked' => $stored !== '' ? Seraverra_Local::blocked_crawlers($stored) : array(),
        );
    }

    /**
     * The current state of this install's robots.txt and llms.txt, read locally.
     *
     * Changed: 2026-11-30 created.
     */
    private static function read_snapshot() {
        return Seraverra_Upkeep::snapshot(Seraverra_Local::inspect(), self::virtual_llms());
    }

    /** Regenerate and re-apply the plugin's own pair (the repair
     *  the watch may make, and the monthly pass's apply). Called
      * only when a pair stands applied.
     *
     * Changed: 2026-11-30 created.
     */
    private static function store_files($files) {
        update_option('seraverra_generated_robots', $files['robots']);
        update_option('seraverra_generated_llms', $files['llms']);
    }

    /** K1, once per request after a change: re-read locally,
     *  compare with the last read, act only under the toggle and
     *  only on the plugin's own state, and keep the findings for
      * the owner.
     *
     * Changed: 2026-11-30 created.
     */
    public static function run_watch() {
        if (!self::$watch_queued) { return; }
        self::$watch_queued = false;
        $previous = get_option('seraverra_watch_last', null);
        $current = self::read_snapshot();
        $plan = Seraverra_Upkeep::watch_plan(is_array($previous) ? $previous : null, $current, self::watch_context(), self::automation_on());
        if ($plan['repair']) {
            self::store_files(self::build_files());
            $current = self::read_snapshot();
            $plan = Seraverra_Upkeep::settle($plan, $current);
        }
        update_option('seraverra_watch_last', $current, false);
        if ($plan['findings']) {
            update_option('seraverra_watch_report', array('at' => time(), 'watch' => $plan), false);
        }
    }

    /**
     * Adds the monthly schedule the upkeep pass runs on.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function cron_schedules($schedules) {
        $schedules['seraverra_monthly'] = array('interval' => Seraverra_Upkeep::PASS_INTERVAL, 'display' => __('Once a month (Seraverra upkeep)', 'seraverra-ai-geo-readiness'));
        return $schedules;
    }

    /**
     * Schedules the monthly upkeep pass if it is not already scheduled.
     *
     * Changed: 2026-11-30 created.
     */
    public static function schedule_pass() {
        if (!wp_next_scheduled(self::PASS_EVENT)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'seraverra_monthly', self::PASS_EVENT);
        }
    }

    /** The site's published content with its last-modified time,
      * for the stale-content finder.
     *
     * Changed: 2026-11-30 created.
     */
    private static function dated_content() {
        $items = array();
        foreach ((array) get_posts(array('post_type' => array('post', 'page'), 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => 'modified', 'order' => 'ASC')) as $p) {
            $items[] = array('title' => (string) $p->post_title, 'url' => (string) get_permalink($p), 'modified' => (int) strtotime($p->post_modified_gmt . ' UTC'));
        }
        return $items;
    }

    /** The K5 repair inside the pass (#991382's deferred arm):
     *  the plugin's OWN stored robots' Sitemap line, only under
      * the toggle and only when a pair stands applied.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-19 0.3.2 rebuilt on the directory-review fixes.
     */
    private static function fix_sitemap_line() {
        if (!self::automation_on()) { return false; }
        $cur = get_option('seraverra_generated_robots', '');
        if ($cur === '') { return false; }
        $standing = Seraverra_Sitemap::standing(self::sitemap_context());
        // The plugin's own Sitemap line is the one the generator wrote:
        // WordPress's sitemap address as get_sitemap_url() gives it.
        $ctx = self::sitemap_context();
        $own = $ctx['core_url'] !== '' ? $ctx['core_url'] : home_url('/wp-sitemap.xml');
        $new = Seraverra_Sitemap::fix_own_line($cur, $standing, $own);
        if ($new === $cur) { return false; }
        update_option('seraverra_generated_robots', $new);
        return true;
    }

    /** K4: the monthly pass. Keeps the pair current under the
     *  toggle (OFF: shows what is out of date and waits), finds
      * stale content, and leaves the owner a plain report.
     *
     * Changed: 2026-11-30 created.
     */
    public static function monthly_pass() {
        $stored = array('robots' => get_option('seraverra_generated_robots', ''), 'llms' => get_option('seraverra_generated_llms', ''));
        $applied = $stored['robots'] !== '' || $stored['llms'] !== '';
        $fresh = self::build_files();
        $plan = Seraverra_Upkeep::pass_plan($stored, $fresh, $applied, self::automation_on());
        if ($plan['action'] === 'apply') { self::store_files($fresh); }
        $sitemap_fixed = self::fix_sitemap_line();
        $days = Seraverra_Upkeep::stale_days();
        $report = array(
            'ran_at'        => time(),
            'pass'          => $plan,
            'stale'         => Seraverra_Upkeep::stale_content(self::dated_content(), time(), $days),
            'stale_days'    => $days,
            'sitemap'       => self::sitemap_read()['lines'],
            'sitemap_fixed' => $sitemap_fixed,
        );
        update_option('seraverra_upkeep_report', $report, false);
        update_option('seraverra_last_pass', time(), false);
        return $report;
    }

    /** The upkeep card (Free Tools tab): the last pass's report
      * and any standing watch findings, in plain sentences.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function upkeep_html() {
        $report = get_option('seraverra_upkeep_report', null);
        $watch = get_option('seraverra_watch_report', null);
        ob_start();
        ?>
        <div class="card">
            <h2><?php esc_html_e('Monthly upkeep', 'seraverra-ai-geo-readiness'); ?></h2>
            <p class="description"><?php esc_html_e('Once a month this plugin re-reads your own robots.txt and llms.txt, keeps an applied pair current under your Auto-fix setting, and notes published pages that have gone stale. It all happens on your own site — nothing is sent anywhere.', 'seraverra-ai-geo-readiness'); ?></p>
            <?php if (is_array($report)) : ?>
            <?php foreach (Seraverra_Upkeep::report_lines($report) as $line) : ?>
            <p><?php echo esc_html($line); ?></p>
            <?php endforeach; ?>
            <?php if (!empty($report['sitemap_fixed'])) : ?>
            <p><?php esc_html_e('Your robots.txt\'s Sitemap line now names the sitemap your site serves.', 'seraverra-ai-geo-readiness'); ?></p>
            <?php endif; ?>
            <?php else : ?>
            <p><?php esc_html_e('No monthly pass has run yet.', 'seraverra-ai-geo-readiness'); ?></p>
            <?php endif; ?>
            <?php if (is_array($watch) && !empty($watch['watch']['findings'])) : ?>
            <?php foreach ($watch['watch']['findings'] as $f) : ?>
            <p><?php echo esc_html(Seraverra_Upkeep::finding_line($f)); ?></p>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /** The consent form's handler: apply (generate + serve, and
     *  save the auto-fix toggle from the same form — it is the
     *  standing consent for automatic application), or remove
      * (stop serving; nothing was ever written to disk).
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function apply_files() {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('You do not have permission to do this.', 'seraverra-ai-geo-readiness')); }
        check_admin_referer('seraverra_apply_files');
        $intent = isset($_POST['intent']) ? sanitize_key(wp_unslash($_POST['intent'])) : 'apply';
        // #991376: Auto-fix stands on the owner's click alone —
        // keeping the files up to date is purely local processing,
        // free and Full alike; no license condition reads here.
        if ($intent === 'apply') { update_option('seraverra_autofix', isset($_POST['autofix']) ? '1' : '0'); }
        if ($intent === 'remove') {
            delete_option('seraverra_generated_robots');
            delete_option('seraverra_generated_llms');
            $notice = 'removed';
        } else {
            $files = self::build_files();
            update_option('seraverra_generated_robots', $files['robots']);
            update_option('seraverra_generated_llms', $files['llms']);
            $notice = 'applied';
        }
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE_SLUG . '&tab=tools&seraverra_notice=' . $notice));
        exit;
    }

    /** Under the toggle alone: when content changes, an already-
     *  applied pair refreshes itself — the tool does the work.
     *  The toggle never STARTS serving on its own; application is
      * the admin's click (or the toggle saved with that click).
     *
     * Changed: 2026-11-30 created.
     */
    public static function maybe_refresh($post_id) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) { return; }
        if (wp_is_post_revision($post_id)) { return; }
        if (get_option('seraverra_autofix', '0') !== '1') { return; }
        if (get_option('seraverra_generated_robots', '') === '') { return; }
        $files = self::build_files();
        update_option('seraverra_generated_robots', $files['robots']);
        update_option('seraverra_generated_llms', $files['llms']);
    }

    /** #990338: Full is unlocked only by an active license —
     *  the one gate the Full card and the findings lock read.
     *  (#991376: Auto-fix no longer reads it — local processing
      * stands on the owner's click.)
     *
     * Changed: 2026-11-30 created.
     */
    public static function full_unlocked() {
        return Seraverra_API::license_unlocked(get_option('seraverra_license_state', ''));
    }

    /** #990338: the activation click — the customer's one
     *  manual step after buying. Validation happens on the
     *  click only; the outcome (the state, and the endpoint's
     *  own words for a refusal) is stored so the page renders
     *  it without re-validating. A key is stored only when it
      * activates.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function activate_license() {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('You do not have permission to do this.', 'seraverra-ai-geo-readiness')); }
        check_admin_referer('seraverra_activate_license');
        $key = isset($_POST['license_key']) ? sanitize_text_field(wp_unslash($_POST['license_key'])) : '';
        if ($key === '') {
            update_option('seraverra_license_state', 'invalid');
            update_option('seraverra_license_message', 'Enter the license key from your Seraverra purchase.');
        } else {
            $model = Seraverra_API::validate_license($key, home_url('/'));
            update_option('seraverra_license_state', $model['state']);
            update_option('seraverra_license_message', $model['message'] !== null ? $model['message'] : '');
            if ($model['state'] === 'active') { update_option('seraverra_license_key', $key); }
        }
        wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE_SLUG . '&tab=tools&seraverra_notice=license'));
        exit;
    }

    /** #990338: the Full card — the $4/month offer and the
     *  license state under it. While locked: the buy link —
     *  plain, carrying nothing of this site (the directory
     *  review's cure: the key binds to this site at validation,
     *  where the readme discloses the transfer) — and the
     *  activation form. Once a key has
     *  validated: the active state, plainly. An unreachable
     *  validation (this server could not make the outgoing
     *  connection) is named as what it is — never a silent
      * failure, never a false unlock.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function license_html() {
        $state = get_option('seraverra_license_state', '');
        $message = get_option('seraverra_license_message', '');
        $key = get_option('seraverra_license_key', '');
        $buy = 'https://seraverra.com';
        ob_start();
        ?>
            <div class="card">
                <h2><?php esc_html_e('The full picture', 'seraverra-ai-geo-readiness'); ?></h2>
                <?php if (self::full_unlocked()) : ?>
                <p><strong><?php esc_html_e('Full is active on this site.', 'seraverra-ai-geo-readiness'); ?></strong> <?php
                if ($key !== '') {
                    echo esc_html(sprintf(
                        /* translators: %s: last characters of the license key. */
                        __('Your findings stand unlocked, Auto-fix is available, and monthly updates are included (license key ending %s).', 'seraverra-ai-geo-readiness'),
                        substr($key, -self::KEY_TAIL)
                    ));
                } else {
                    esc_html_e('Your findings stand unlocked, Auto-fix is available, and monthly updates are included.', 'seraverra-ai-geo-readiness');
                }
                ?></p>
                <?php else : ?>
                <p><?php echo wp_kses(__('The free tools keep your files right. Seraverra itself gives you the <strong>full score, every tool, and monthly updates — $4/month</strong>.', 'seraverra-ai-geo-readiness'), self::ALLOWED_HTML); ?> <a href="<?php echo esc_url($buy); ?>" target="_blank" rel="noopener"><?php esc_html_e('Get Full for this site', 'seraverra-ai-geo-readiness'); ?></a></p>
                <?php if ($state === 'unreachable') : ?>
                <p><?php echo wp_kses(__('<strong>We could not reach Seraverra to validate a key.</strong> This server could not make the outgoing connection — some hosts block it. Nothing was unlocked and nothing was changed; check that your hosting allows outgoing connections, then try again.', 'seraverra-ai-geo-readiness'), self::ALLOWED_HTML); ?></p>
                <?php elseif ($state !== '' && $message !== '') : ?>
                <p><strong><?php esc_html_e('That key did not activate:', 'seraverra-ai-geo-readiness'); ?></strong> <?php echo esc_html($message); ?></p>
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="seraverra_activate_license" />
                    <?php wp_nonce_field('seraverra_activate_license'); ?>
                    <p><label for="seraverra-license-key"><strong><?php esc_html_e('License key', 'seraverra-ai-geo-readiness'); ?></strong></label><br>
                    <input type="text" id="seraverra-license-key" name="license_key" class="regular-text" autocomplete="off" placeholder="<?php esc_attr_e('The key from your Seraverra purchase', 'seraverra-ai-geo-readiness'); ?>" /></p>
                    <p><button type="submit" class="button button-primary"><?php esc_html_e('Activate Full', 'seraverra-ai-geo-readiness'); ?></button></p>
                </form>
                <?php endif; ?>
            </div>
        <?php
        return ob_get_clean();
    }

    /**
     * The Free Tools tab: the generated robots.txt and llms.txt, how each is served, and the upkeep and license cards.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-18 directory review fixes: admin escaping, wp_parse_url, wp_strip_all_tags, text domain.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function tools_html() {
        $robots = get_option('seraverra_generated_robots', '');
        $llms = get_option('seraverra_generated_llms', '');
        $applied = $robots !== '' || $llms !== '';
        $autofix = get_option('seraverra_autofix', '0') === '1';
        $state = Seraverra_Local::serve_state();
        $notice = isset($_GET['seraverra_notice']) ? sanitize_key(wp_unslash($_GET['seraverra_notice'])) : '';
        ob_start();
        ?>
            <p class="seraverra-intro"><?php esc_html_e('Two files tell AI assistants how to read your site. This tool builds both from your own site — no address to type, nothing fetched — and serves them itself.', 'seraverra-ai-geo-readiness'); ?></p>
            <?php if ($notice === 'applied') : ?><div class="notice notice-success"><p><?php esc_html_e('Your AI files are generated and being served.', 'seraverra-ai-geo-readiness'); ?></p></div><?php endif; ?>
            <?php if ($notice === 'removed') : ?><div class="notice notice-info"><p><?php esc_html_e('The generated files are no longer served. Your site is back to its own robots.txt and no llms.txt from this plugin.', 'seraverra-ai-geo-readiness'); ?></p></div><?php endif; ?>
            <?php if (!$applied) : ?>
            <div class="card">
                <h2><?php esc_html_e('Your AI files are not set up yet', 'seraverra-ai-geo-readiness'); ?></h2>
                <p><?php echo wp_kses(__('One click does the whole setup: the plugin reads your site\'s name, pages and posts, creates your <strong>llms.txt</strong>, builds your <strong>robots.txt</strong> with every major AI crawler let in — merged with the rules you already have — and serves both files itself. Nothing is uploaded anywhere, and no file on your server is written.', 'seraverra-ai-geo-readiness'), self::ALLOWED_HTML); ?></p>
                <?php echo wp_kses(self::apply_form($autofix, __('Generate and serve my AI files', 'seraverra-ai-geo-readiness')), self::ALLOWED_HTML); ?>
            </div>
            <?php else : ?>
            <div class="card">
                <h2><?php esc_html_e('robots.txt', 'seraverra-ai-geo-readiness'); ?></h2>
                <?php if ($state['robots'] === 'filter') : ?>
                <p><?php echo wp_kses(__('<strong>Served by this plugin</strong> through WordPress — no file was written.', 'seraverra-ai-geo-readiness'), self::ALLOWED_HTML); ?></p>
                <?php else : ?>
                <p><?php echo wp_kses(__('<strong>A robots.txt file stands on this install.</strong> Your web server serves that file, so this plugin cannot override it. Replace the file\'s contents with the generated text below — or delete the file, and this plugin will serve it instead.', 'seraverra-ai-geo-readiness'), self::ALLOWED_HTML); ?></p>
                <?php endif; ?>
                <textarea readonly rows="14" class="large-text code"><?php echo esc_textarea($robots); ?></textarea>
            </div>
            <div class="card">
                <h2><?php esc_html_e('llms.txt', 'seraverra-ai-geo-readiness'); ?></h2>
                <?php $deference = self::llms_deference(); ?>
                <?php if ($deference['defer']) : ?>
                <p><?php
                echo wp_kses(sprintf(
                    /* translators: %s: name of the plugin that serves llms.txt. */
                    __('<strong>Served by %s.</strong> That plugin already serves your llms.txt, so this plugin stands down — the two do not compete for the same address. The generated text below is kept for comparison only.', 'seraverra-ai-geo-readiness'),
                    esc_html($deference['by'])
                ), self::ALLOWED_HTML);
                ?></p>
                <?php elseif ($state['llms'] === 'virtual') : ?>
                <p><?php echo wp_kses(__('<strong>Served by this plugin</strong> at <code>/llms.txt</code> — no file was written.', 'seraverra-ai-geo-readiness'), self::ALLOWED_HTML); ?></p>
                <?php else : ?>
                <p><?php echo wp_kses(__('<strong>An llms.txt file stands on this install.</strong> Your web server serves that file, so this plugin cannot override it. Replace the file\'s contents with the generated text below — or delete the file, and this plugin will serve it instead.', 'seraverra-ai-geo-readiness'), self::ALLOWED_HTML); ?></p>
                <?php endif; ?>
                <textarea readonly rows="14" class="large-text code"><?php echo esc_textarea($llms); ?></textarea>
            </div>
            <div class="card">
                <h2><?php esc_html_e('Keep them up to date', 'seraverra-ai-geo-readiness'); ?></h2>
                <?php echo wp_kses(self::apply_form($autofix, __('Regenerate both files', 'seraverra-ai-geo-readiness')), self::ALLOWED_HTML); ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="seraverra_apply_files" />
                    <input type="hidden" name="intent" value="remove" />
                    <?php wp_nonce_field('seraverra_apply_files'); ?>
                    <p><button type="submit" class="button"><?php esc_html_e('Stop serving the generated files', 'seraverra-ai-geo-readiness'); ?></button></p>
                </form>
            </div>
            <?php endif; ?>
            <?php echo wp_kses(self::upkeep_html(), self::ALLOWED_HTML); ?>
            <?php echo wp_kses(self::license_html(), self::ALLOWED_HTML); ?>
        <?php
        return ob_get_clean();
    }

    /**
     * The consent form: the auto-fix toggle + the apply button.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    private static function apply_form($autofix, $button_label) {
        ob_start();
        ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="seraverra_apply_files" />
                    <input type="hidden" name="intent" value="apply" />
                    <?php wp_nonce_field('seraverra_apply_files'); ?>
                    <p><label><input type="checkbox" name="autofix" value="1"<?php checked($autofix); ?> /> <?php echo wp_kses(__('<strong>Auto-fix:</strong> keep my AI files generated and up to date automatically when my content changes.', 'seraverra-ai-geo-readiness'), self::ALLOWED_HTML); ?></label></p>
                    <p><button type="submit" class="button button-primary"><?php echo esc_html($button_label); ?></button></p>
                </form>
        <?php
        return ob_get_clean();
    }

    /**
     * #990101 (item 5): the local inspection block — this site's
     * own robots.txt and llms.txt, read from the install itself
     * with no network visit, plus the pointer to the free tools.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function local_html() {
        $local = Seraverra_Local::inspect();
        ob_start();
        ?>
        <div class="card seraverra-local">
            <h2><?php esc_html_e('Your own site, checked locally', 'seraverra-ai-geo-readiness'); ?></h2>
            <p class="description"><?php esc_html_e('Read from this install\'s own files — nothing was fetched, so this part can never be a network mistake.', 'seraverra-ai-geo-readiness'); ?></p>
            <?php
            // #991325: the source words name who actually serves the
            // content — the plugin itself, in the Free Tools
            // surface's own words, when its generated pair stands
            // applied; WordPress's generated content only when that
            // is truly what stands.
            $robots_note = '';
            if ($local['robots_source'] === 'generated') { $robots_note = ' ' . __('(from the robots content WordPress generates — there is no robots.txt file)', 'seraverra-ai-geo-readiness'); }
            elseif ($local['robots_source'] === 'plugin') { $robots_note = ' ' . __('(served by this plugin through WordPress — no robots.txt file stands)', 'seraverra-ai-geo-readiness'); }
            ?>
            <?php if ($local['blocked']) : ?>
            <p><?php
                echo wp_kses(sprintf(
                    /* translators: 1: list of blocked AI crawlers, 2: where the robots content comes from, or empty. */
                    __('<strong>robots.txt blocks AI crawlers:</strong> %1$s are told to stay out of the whole site%2$s.', 'seraverra-ai-geo-readiness'),
                    esc_html(implode(', ', $local['blocked'])),
                    esc_html($robots_note)
                ), self::ALLOWED_HTML);
            ?></p>
            <?php else : ?>
            <p><?php
                echo wp_kses(sprintf(
                    /* translators: %s: where the robots content comes from, or empty. */
                    __('<strong>robots.txt:</strong> no AI crawler is blocked from the whole site%s.', 'seraverra-ai-geo-readiness'),
                    esc_html($robots_note)
                ), self::ALLOWED_HTML);
            ?></p>
            <?php endif; ?>
            <?php $deference = self::llms_deference(); ?>
            <?php if ($deference['defer']) : ?>
            <p><?php
                echo wp_kses(sprintf(
                    /* translators: %s: name of the plugin that serves llms.txt. */
                    __('<strong>llms.txt:</strong> present — served by %s; this plugin stands down so the two do not compete for the same address.', 'seraverra-ai-geo-readiness'),
                    esc_html($deference['by'])
                ), self::ALLOWED_HTML);
            ?></p>
            <?php elseif ($local['llms_present'] && $local['llms_source'] === 'virtual') : ?>
            <p><?php
                echo wp_kses(sprintf(
                    /* translators: %s: file size in bytes. */
                    __('<strong>llms.txt:</strong> present — served by this plugin at <code>/llms.txt</code> (%s bytes); no file was written.', 'seraverra-ai-geo-readiness'),
                    esc_html(number_format_i18n($local['llms_bytes']))
                ), self::ALLOWED_HTML);
            ?></p>
            <?php elseif ($local['llms_present']) : ?>
            <p><?php
                echo wp_kses(sprintf(
                    /* translators: %s: file size in bytes. */
                    __('<strong>llms.txt:</strong> present (%s bytes).', 'seraverra-ai-geo-readiness'),
                    esc_html(number_format_i18n($local['llms_bytes']))
                ), self::ALLOWED_HTML);
            ?></p>
            <?php else : ?>
            <p><?php echo wp_kses(__('<strong>llms.txt:</strong> not present on this install.', 'seraverra-ai-geo-readiness'), self::ALLOWED_HTML); ?></p>
            <?php endif; ?>
            <?php $sitemap = self::sitemap_read(); ?>
            <p><strong><?php esc_html_e('Sitemap:', 'seraverra-ai-geo-readiness'); ?></strong> <?php echo esc_html(implode(' ', $sitemap['lines'])); ?></p>
            <p><?php
                echo wp_kses(sprintf(
                    /* translators: 1: link to the robots.txt tool, 2: link to the llms.txt tool. */
                    __('For any site, the free tools live on our site: %1$s · %2$s.', 'seraverra-ai-geo-readiness'),
                    '<a href="' . esc_url(self::SITE_URL . '/robots-txt-generator') . '" target="_blank" rel="noopener">' . esc_html__('robots.txt checker & generator', 'seraverra-ai-geo-readiness') . '</a>',
                    '<a href="' . esc_url(self::SITE_URL . '/llms-txt-generator') . '" target="_blank" rel="noopener">' . esc_html__('llms.txt checker & generator', 'seraverra-ai-geo-readiness') . '</a>'
                ), self::ALLOWED_HTML);
            ?></p>
        </div>
        <?php
        return ob_get_clean();
    }

    /** Render one render-model. Every API string passes through esc_*. */
    /** #991384: the full report, rendered whole — every finding
     *  with its explanation and fix, the checks that passed, and
     *  the category scores. Behind the license exactly as the
     *  findings lock stands: this render is reached only from a
      * full model, which the check runs only when unlocked.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    private static function full_result_html($model, $when) {
        $cats = isset($model['categories']) ? $model['categories'] : array();
        ob_start();
        ?>
            <div class="card seraverra-result">
                <h2><?php
                    echo esc_html(sprintf(
                        /* translators: 1: address checked, 2: how long ago, or empty. */
                        __('Full report for %1$s%2$s', 'seraverra-ai-geo-readiness'),
                        esc_url($model['url']),
                        $when
                    ));
                ?></h2>
                <div class="seraverra-verdict">
                    <div class="seraverra-grade"><?php echo esc_html($model['grade']); ?></div>
                    <div class="seraverra-verdict-text">
                        <p><strong><?php
                            echo esc_html(sprintf(
                                /* translators: 1: score, 2: highest possible score, 3: letter grade. */
                                __('Your score: %1$s of %2$d — grade %3$s.', 'seraverra-ai-geo-readiness'),
                                (string) $model['score'],
                                self::MAX_SCORE,
                                $model['grade']
                            ));
                        ?></strong></p>
                        <p><?php
                            echo esc_html(sprintf(
                                /* translators: 1: checks passed, 2: checks run. */
                                __('%1$s of %2$s checks passed. This is the full report your license covers — every finding, explained.', 'seraverra-ai-geo-readiness'),
                                (string) $model['checks_passed'],
                                (string) $model['checks_total']
                            ));
                        ?></p>
                    </div>
                </div>
                <?php if (!empty($model['recommendation'])) : ?>
                <div class="seraverra-next">
                    <h3><?php esc_html_e('Your next step', 'seraverra-ai-geo-readiness'); ?></h3>
                    <p><?php echo esc_html($model['recommendation']); ?></p>
                </div>
                <?php endif; ?>
                <?php if ($cats) : ?>
                <table class="widefat striped seraverra-cats">
                    <thead><tr><th><?php esc_html_e('Category', 'seraverra-ai-geo-readiness'); ?></th><th><?php esc_html_e('Grade', 'seraverra-ai-geo-readiness'); ?></th><th><?php esc_html_e('Score', 'seraverra-ai-geo-readiness'); ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($cats as $c) : ?>
                        <tr><td><?php echo esc_html($c['label']); ?></td><td><?php if (!empty($c['not_checked'])) : ?><em><?php esc_html_e('Not checked —', 'seraverra-ai-geo-readiness'); ?> <?php echo esc_html($c['not_checked']); ?></em><?php else : ?><strong><?php echo esc_html($c['grade']); ?></strong><?php endif; ?></td><td><?php echo $c['score'] === null ? '' : esc_html((string) $c['score']); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
                <?php if (!empty($model['findings'])) : ?>
                <h3><?php esc_html_e('What to fix', 'seraverra-ai-geo-readiness'); ?></h3>
                <?php foreach ($model['findings'] as $f) : ?>
                <div class="seraverra-finding">
                    <h4><?php echo esc_html($f['title']); ?><?php if (!empty($f['impact'])) : ?> <span class="description"><?php
                        echo esc_html(sprintf(
                            /* translators: %s: impact level, such as high. */
                            __('(%s impact)', 'seraverra-ai-geo-readiness'),
                            $f['impact']
                        ));
                    ?></span><?php endif; ?></h4>
                    <?php if (!empty($f['why'])) : ?><p><?php echo esc_html($f['why']); ?></p><?php endif; ?>
                    <?php if (!empty($f['fix'])) : ?><p><strong><?php esc_html_e('Fix:', 'seraverra-ai-geo-readiness'); ?></strong> <?php echo esc_html($f['fix']); ?></p><?php endif; ?>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
                <?php if (!empty($model['passed'])) : ?>
                <h3><?php esc_html_e('Already right', 'seraverra-ai-geo-readiness'); ?></h3>
                <ul>
                <?php foreach ($model['passed'] as $p) : ?>
                    <li><?php echo esc_html($p['label']); ?></li>
                <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Renders one check result for its state: the result, blocked, limit reached, bad address or unavailable.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 screen text translatable; site link, score and key-tail lengths as constants.
     */
    public static function result_html($model) {
        $state = isset($model['state']) ? $model['state'] : 'unavailable';
        $when = !empty($model['checked_at']) ? ' · ' . sprintf(
            /* translators: %s: time since the check, such as 5 mins. */
            __('checked %s ago', 'seraverra-ai-geo-readiness'),
            human_time_diff((int) $model['checked_at'])
        ) : '';
        if ($state === 'ok' && !empty($model['full'])) { return self::full_result_html($model, $when); }
        ob_start();
        if ($state === 'ok') {
            $cats = isset($model['categories']) ? $model['categories'] : array();
            $crawler = null; $rest = array();
            foreach ($cats as $c) { if ($c['category'] === 'crawler_access') { $crawler = $c; } else { $rest[] = $c; } }
            ?>
            <div class="card seraverra-result">
                <h2><?php
                    echo esc_html(sprintf(
                        /* translators: 1: address checked, 2: how long ago, or empty. */
                        __('Result for %1$s%2$s', 'seraverra-ai-geo-readiness'),
                        esc_url($model['url']),
                        $when
                    ));
                ?></h2>
                <?php /* #990101 UX pass: one read gives (a) your state,
                         (b) what matters most, (c) your next step. */ ?>
                <div class="seraverra-verdict">
                    <div class="seraverra-grade"><?php echo esc_html($model['grade']); ?></div>
                    <div class="seraverra-verdict-text">
                        <p><strong><?php
                            echo esc_html(sprintf(
                                /* translators: %s: letter grade. */
                                __('Your state: overall free-check grade %s.', 'seraverra-ai-geo-readiness'),
                                $model['grade']
                            ));
                        ?></strong></p>
                        <?php if ($crawler) : ?>
                        <p><?php esc_html_e('Crawler access — whether AI crawlers are allowed in:', 'seraverra-ai-geo-readiness'); ?> <strong class="seraverra-cat-grade"><?php echo esc_html($crawler['grade']); ?></strong></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($model['top_finding'])) : $f = $model['top_finding']; ?>
                <div class="seraverra-finding">
                    <h3><?php
                    echo esc_html(sprintf(
                        /* translators: %s: title of the most important finding. */
                        __('What matters most: %s', 'seraverra-ai-geo-readiness'),
                        $f['title']
                    ));
                ?></h3>
                    <p><?php echo esc_html($f['why']); ?></p>
                    <p><strong><?php esc_html_e('Fix:', 'seraverra-ai-geo-readiness'); ?></strong> <?php echo esc_html($f['fix']); ?></p>
                </div>
                <?php endif; ?>
                <?php if (!empty($model['recommendation'])) : ?>
                <div class="seraverra-next">
                    <h3><?php esc_html_e('Your next step', 'seraverra-ai-geo-readiness'); ?></h3>
                    <p><?php echo esc_html($model['recommendation']); ?></p>
                </div>
                <?php endif; ?>
                <?php if ($rest) : ?>
                <table class="widefat striped seraverra-cats">
                    <thead><tr><th><?php esc_html_e('Category', 'seraverra-ai-geo-readiness'); ?></th><th><?php esc_html_e('Grade', 'seraverra-ai-geo-readiness'); ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($rest as $c) : ?>
                        <tr><td><?php echo esc_html($c['label']); ?></td><td><?php if (!empty($c['not_checked'])) : ?><em><?php esc_html_e('Not checked —', 'seraverra-ai-geo-readiness'); ?> <?php echo esc_html($c['not_checked']); ?></em><?php else : ?><strong><?php echo esc_html($c['grade']); ?></strong><?php endif; ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
                <?php if (!empty($model['locked'])) : $unlocked = self::full_unlocked(); ?>
                <div class="seraverra-locked">
                    <h3><?php echo $unlocked ? esc_html__('More findings', 'seraverra-ai-geo-readiness') : esc_html__('More findings — locked in the free check', 'seraverra-ai-geo-readiness'); ?></h3>
                    <ul>
                    <?php foreach ($model['locked'] as $f) : ?>
                        <li><?php if (!$unlocked) : ?><span aria-hidden="true">🔒</span> <?php endif; ?><?php echo esc_html($f['title']); ?><?php if (!empty($f['fix'])) : ?><br><strong><?php esc_html_e('Fix:', 'seraverra-ai-geo-readiness'); ?></strong> <?php echo esc_html($f['fix']); ?><?php endif; ?></li>
                    <?php endforeach; ?>
                    </ul>
                    <?php if (!$unlocked) : ?><p><?php esc_html_e('The full scan explains each of these in depth.', 'seraverra-ai-geo-readiness'); ?> <a href="<?php echo esc_url(self::SITE_URL); ?>" target="_blank" rel="noopener"><?php esc_html_e('See the full scan', 'seraverra-ai-geo-readiness'); ?></a></p><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php
        } elseif ($state === 'blocked') {
            ?>
            <div class="card seraverra-result seraverra-blocked">
                <h2><?php esc_html_e('Your site is refusing automated visits', 'seraverra-ai-geo-readiness'); ?></h2>
                <p><?php echo esc_html($model['message']); ?></p>
            </div>
            <?php
        } elseif ($state === 'retry_tomorrow') {
            ?>
            <div class="card seraverra-result">
                <h2><?php esc_html_e('Free check limit reached for today', 'seraverra-ai-geo-readiness'); ?></h2>
                <p><?php echo esc_html($model['message']); ?></p>
                <p><?php esc_html_e('This limit is about the free service, not about your site. Please run the check again tomorrow.', 'seraverra-ai-geo-readiness'); ?></p>
            </div>
            <?php
        } elseif ($state === 'input_error') {
            ?>
            <div class="card seraverra-result">
                <h2><?php esc_html_e('That address could not be checked', 'seraverra-ai-geo-readiness'); ?></h2>
                <p><?php echo esc_html($model['message']); ?></p>
            </div>
            <?php
        } else {
            ?>
            <div class="card seraverra-result">
                <h2><?php esc_html_e('The check is unavailable right now', 'seraverra-ai-geo-readiness'); ?></h2>
                <p><?php echo esc_html(isset($model['message']) ? $model['message'] : __('Please try again later.', 'seraverra-ai-geo-readiness')); ?></p>
            </div>
            <?php
        }
        return ob_get_clean();
    }
}
