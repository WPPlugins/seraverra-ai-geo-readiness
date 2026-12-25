<?php
/**
 * #990101 (item 5): the plugin inspects its OWN install locally —
 * robots.txt and llms.txt read from the site's own files (or, for
 * robots, the content WordPress generates, through its filter) —
 * with NO fetch of any kind, so this read cannot false-fire the
 * way a network check can. It answers two plain questions for the
 * owner: are AI crawlers allowed in, and is there an llms.txt?
 *
 * #990280: the same local knowledge GENERATES the two files — the
 * robots.txt and llms.txt builders. Generation is pure: the site's
 * own data goes in as a plain array (site_data() collects it from
 * WordPress), the file text comes out. Serving is decided here
 * too, and the decision is the honest one: where WordPress's own
 * mechanisms serve (the robots_txt filter, a rewrite at /llms.txt)
 * the plugin serves generated content without writing anything;
 * where a physical file stands, the platform serves the file and
 * the plugin says so instead of pretending otherwise.
 *
 * #991325: the inspection recognises the plugin's OWN served
 * state beside the physical layer — when the generated pair
 * stands applied, a file the plugin itself serves reads as
 * present here, in the Free Tools surface's own words, so the
 * two surfaces can no longer contradict each other on one screen.
 *
 * @package SeraverraAIReadiness
 *
 * File: seraverra-ai-readiness/includes/class-seraverra-local.php
 * Developer: Kuang Z.
 * Co-developers: Parker M., Simon C.
 *
 * Change history:
 *   2026-11-30  Created.
 *   2026-12-16  Directory review fixes: home path, named sitemap, external-services disclosure.
 *   2026-12-18  Directory review fixes: admin escaping, wp_parse_url, wp_strip_all_tags, text domain.
 *   2026-12-19  0.3.2 rebuilt on the directory-review fixes.
 */

if (!defined('ABSPATH')) { exit; }

class Seraverra_Local {

    /** The product's AI-crawler set — TEN, the canonical list of
     *  record (the scan worker's AI_CRAWLERS, #954: the same array
     *  the scanner tests and the portal robots tool names). The
     *  names are carried as data with that list as their source, so
     *  the read and the builders judge by one set (#990280; the
     *  read's earlier five-name watched subset is superseded).
     *  SETTLED #991638 (2026-11-30): re-verified name-for-name
     *  against the worker's AI_CRAWLERS of record (scan-api main)
     *  and the scanner's AI_CRAWLERS/MATRIX_BOTS — the same ten.
     *  Meta-ExternalAgent, carried by a copy-side list, stands in
     *  no tested-crawler list of record (#954 census) and is not
      * added; ChatGPT-User stands in all of them and stays.
     *
     * Changed: 2026-11-30 created.
     */
    public static function watched_crawlers() {
        return array('GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'PerplexityBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'FacebookBot', 'cohere-ai');
    }

    /** #991374 (the directory review, 2026-11-29): the home root —
     * where the site's public robots.txt and llms.txt physically
     * stand. get_home_path() resolves it; ABSPATH can be the install
     * directory instead when WordPress sits in its own directory, so
     * it remains only as the fallback for contexts that never loaded
      * the function.
     *
     * Changed: 2026-12-16 created; directory review fixes: home path, named sitemap, external-services disclosure.
     * Changed: 2026-12-19 0.3.2 rebuilt on the directory-review fixes.
     */
    private static function home_root() {
        // get_home_path() lives in wp-admin/includes/file.php, which
        // WordPress does not load for cron or front-end requests, so
        // load it here so the monthly upkeep reads the same root.
        if (!function_exists('get_home_path') && defined('ABSPATH') && file_exists(ABSPATH . 'wp-admin/includes/file.php')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        return function_exists('get_home_path') ? get_home_path() : ABSPATH;
    }

    /**
     * Inspect the install rooted at $base (the home path by default).
     * Returns the render model; never throws, never fetches.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-16 directory review fixes: home path, named sitemap, external-services disclosure.
     */
    public static function inspect($base = null) {
        if ($base === null) { $base = self::home_root(); }
        $base = rtrim((string) $base, '/') . '/';

        $robots_file = $base . 'robots.txt';
        $robots_source = 'file';
        if (is_readable($robots_file)) {
            $robots = (string) file_get_contents($robots_file);
        } else {
            // #991325: the plugin's OWN served state stands beside
            // the physical layer. When the generated robots stands
            // applied, the plugin itself serves it through the
            // robots_txt filter (filter_robots_txt) — the check
            // judges those exact served bytes and names the plugin
            // as the source. A site that asks search engines away
            // is never overridden (the filter passes through
            // there), so the applied content counts as served
            // only on a public site.
            $stored_robots = self::stored_option('seraverra_generated_robots');
            $public = true;
            if (function_exists('get_option')) { $public = (bool) get_option('blog_public'); }
            if ($stored_robots !== '' && $public) {
                $robots_source = 'plugin';
                $robots = $stored_robots;
            } else {
                $robots_source = 'generated';
                $robots = self::generated_robots();
            }
        }
        $blocked = self::blocked_crawlers($robots);

        $llms_file = $base . 'llms.txt';
        if (is_readable($llms_file) && filesize($llms_file) > 0) {
            $llms_present = true;
            $llms_source = 'file';
            $llms_bytes = (int) filesize($llms_file);
        } else {
            // #991325: no physical file — the plugin answers
            // /llms.txt itself through its rewrite when generated
            // content stands applied (serve_llms); that served
            // state is presence, in the serving layer's own terms.
            $stored_llms = self::stored_option('seraverra_generated_llms');
            $llms_present = $stored_llms !== '';
            $llms_source = $llms_present ? 'virtual' : 'none';
            $llms_bytes = $llms_present ? strlen($stored_llms) : 0;
        }

        return array(
            'robots_source'  => $robots_source,
            'blocked'        => $blocked,
            'llms_present'   => $llms_present,
            'llms_source'    => $llms_source,
            'llms_bytes'     => $llms_bytes,
        );
    }

    /** A stored plugin option as a string ('' when unset) — the
     *  applied generated contents live in the options, which is
     *  where the serving layer reads them from too. Guarded like
      * site_data(): outside a WP boot the value reads absent.
     *
     * Changed: 2026-11-30 created.
     */
    private static function stored_option($key) {
        if (!function_exists('get_option')) { return ''; }
        $v = get_option($key, '');
        return is_string($v) ? $v : '';
    }

    /** WordPress's generated robots.txt when no physical file
     *  exists: the core default, passed through the robots_txt
      * filter so filter-based overrides count.
     *
     * Changed: 2026-11-30 created.
     */
    private static function generated_robots() {
        $public = true;
        if (function_exists('get_option')) {
            $public = (bool) get_option('blog_public');
        }
        $out = $public
            ? "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n"
            : "User-agent: *\nDisallow: /\n";
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('robots_txt', $out, $public);
            if (is_string($filtered) && $filtered !== '') { $out = $filtered; }
        }
        return $out;
    }

    /**
     * Which watched crawlers does this robots content block from
     * the whole site? A crawler is blocked when its own group — or
     * the wildcard group it inherits — carries "Disallow: /".
     *
     * Changed: 2026-11-30 created.
     */
    public static function blocked_crawlers($robots) {
        $groups = array(); $current = array();
        foreach (preg_split('/\r\n|\r|\n/', (string) $robots) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if ($line === '') { $current = array(); continue; }
            if (preg_match('/^user-agent\s*:\s*(.+)$/i', $line, $m)) {
                $current[] = strtolower(trim($m[1]));
                if (!isset($groups[end($current)])) { $groups[end($current)] = array(); }
                continue;
            }
            if (preg_match('/^disallow\s*:\s*(\/.*)$/i', $line, $m)) {
                foreach ($current as $agent) { $groups[$agent][] = trim($m[1]); }
            }
        }
        $blocked = array();
        foreach (self::watched_crawlers() as $name) {
            $rules = array_merge(
                isset($groups[strtolower($name)]) ? $groups[strtolower($name)] : array(),
                isset($groups['*']) ? $groups['*'] : array()
            );
            if (in_array('/', $rules, true)) { $blocked[] = $name; }
        }
        return $blocked;
    }

    /** The install's current robots content and where it came
     *  from ('file' | 'generated') — the read inspect() reports,
     *  factored out so the builder merges over exactly the same
      * bytes the read judges.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-16 directory review fixes: home path, named sitemap, external-services disclosure.
     */
    public static function current_robots($base = null) {
        if ($base === null) { $base = self::home_root(); }
        $base = rtrim((string) $base, '/') . '/';
        $file = $base . 'robots.txt';
        if (is_readable($file)) { return array('content' => (string) file_get_contents($file), 'source' => 'file'); }
        return array('content' => self::generated_robots(), 'source' => 'generated');
    }

    /**
     * #990280: build the site's robots.txt. The ten AI crawlers get
     * explicit Allow groups of their own (the product's posture:
     * AI assistants are let in). Everything the site already says
     * about anyone else is preserved verbatim — non-AI groups and
     * global lines stand exactly as written; a stale group naming
     * an AI crawler is replaced by the builder's group, never
     * merged into ambiguity. Sitemap lines: one counts wherever
     * it stands — inside a group the merge keeps, it stands in
     * place; in a global record or a group the merge replaces,
     * it is collected and re-emitted after the AI block, never
     * dropped and never duplicated; the site's line is added
     * only when none stands anywhere. Generating over generated
     * output changes nothing (idempotent — #990451: a Sitemap
     * line the builder itself added must not trade places with
     * the AI block on the next pass, and the add decision is
     * whole-input, as the mirror suite's in-group case proved).
     *
     * Changed: 2026-11-30 created.
     */
    public static function generate_robots($existing, $site) {
        $ai = array_map('strtolower', self::watched_crawlers());
        // #991381: the scanner's own group is the builder's too —
        // a group naming Seraverra is replaced by the builder's
        // group below, never kept as foreign beside a fresh one.
        // (The watched ten the read judges by does not change.)
        $owned = array_merge($ai, array('seraverra'));
        $kept = array(); $sitemaps = array(); $has_sitemap = false;
        foreach (self::robots_records((string) $existing) as $rec) {
            $rec_sitemaps = array();
            foreach (explode("\n", $rec['raw']) as $line) {
                if (preg_match('/^\s*sitemap\s*:/i', $line)) { $rec_sitemaps[] = trim($line); }
            }
            if ($rec_sitemaps) { $has_sitemap = true; }
            if ($rec['agents'] === array()) {
                // Global record: its Sitemap lines move to the
                // builder's tail; the rest stands in place.
                $rest = array();
                foreach (explode("\n", $rec['raw']) as $line) {
                    if (preg_match('/^\s*sitemap\s*:/i', $line)) { continue; }
                    $rest[] = $line;
                }
                $rest = trim(implode("\n", $rest), "\n");
                if (trim($rest) !== '') { $kept[] = $rest; }
                $sitemaps = array_merge($sitemaps, $rec_sitemaps);
                continue;
            }
            $non_ai = array();
            foreach ($rec['agents'] as $a) { if (!in_array(strtolower($a), $owned, true)) { $non_ai[] = $a; } }
            if (count($non_ai) === count($rec['agents'])) { $kept[] = $rec['raw']; continue; }   // no AI agent named: untouched — its Sitemap lines stand in place
            if ($non_ai) { $kept[] = self::robots_record_without($rec, $owned); continue; }   // mixed group: the non-AI agents keep their rules — and their Sitemap lines
            // a group naming only AI crawlers is the builder's to replace —
            // its Sitemap lines are rescued to the tail, never dropped with it
            $sitemaps = array_merge($sitemaps, $rec_sitemaps);
        }
        $out = '';
        foreach ($kept as $raw) { $out .= rtrim($raw, "\n") . "\n\n"; }
        $out .= "# AI crawlers - allowed in by the Seraverra AI Readiness plugin\n";
        // #991381: our own scanner stands first, named openly —
        // the file we generate says who Seraverra's scanner is.
        $out .= "User-agent: Seraverra\nAllow: /\n\n";
        foreach (self::watched_crawlers() as $name) { $out .= "User-agent: $name\nAllow: /\n\n"; }
        if (!$has_sitemap && !empty($site['sitemap'])) { $sitemaps[] = 'Sitemap: ' . $site['sitemap']; }
        foreach ($sitemaps as $line) { $out .= $line . "\n"; }
        return rtrim($out, "\n") . "\n";
    }

    /** Split robots content into blank-line records, each with its
      * agent names and first line (comments disregarded for both).
     *
     * Changed: 2026-11-30 created.
     */
    private static function robots_records($content) {
        $records = array();
        foreach (preg_split('/\n\s*\n/', str_replace("\r\n", "\n", $content)) as $chunk) {
            $chunk = trim($chunk, "\n");
            if (trim($chunk) === '') { continue; }
            $agents = array(); $head = '';
            foreach (explode("\n", $chunk) as $line) {
                $t = trim(preg_replace('/#.*$/', '', $line));
                if ($head === '' && $t !== '') { $head = $t; }
                if (preg_match('/^user-agent\s*:\s*(.+)$/i', $t, $m)) { $agents[] = trim($m[1]); }
            }
            $records[] = array('raw' => $chunk, 'agents' => $agents, 'head' => $head);
        }
        return $records;
    }

    /**
     * A record with the named agents' User-agent lines removed.
     *
     * Changed: 2026-11-30 created.
     */
    private static function robots_record_without($rec, $lower_agents) {
        $lines = array();
        foreach (explode("\n", $rec['raw']) as $line) {
            $t = trim(preg_replace('/#.*$/', '', $line));
            if (preg_match('/^user-agent\s*:\s*(.+)$/i', $t, $m) && in_array(strtolower(trim($m[1])), $lower_agents, true)) { continue; }
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }

    /**
     * #990280: build the site's llms.txt from its own data — the
     * llms.txt shape (an H1, a summary blockquote, link sections)
     * carrying the site's name, description and published content.
     * Sections with nothing in them are omitted, never emptied.
     *
     * Changed: 2026-11-30 created.
     */
    public static function generate_llms($site) {
        $name = self::one_line(isset($site['name']) ? $site['name'] : '');
        $out = '# ' . ($name !== '' ? $name : 'This site') . "\n";
        $desc = self::one_line(isset($site['description']) ? $site['description'] : '');
        if ($desc !== '') { $out .= "\n> $desc\n"; }
        if (!empty($site['home'])) { $out .= "\nSite: " . $site['home'] . "\n"; }
        foreach (array('pages' => 'Pages', 'posts' => 'Posts') as $key => $label) {
            if (empty($site[$key]) || !is_array($site[$key])) { continue; }
            $out .= "\n## $label\n\n";
            foreach ($site[$key] as $item) {
                $title = str_replace(array('[', ']', "\n", "\r"), '', self::one_line(isset($item['title']) ? $item['title'] : ''));
                $url = isset($item['url']) ? trim((string) $item['url']) : '';
                if ($title === '' || $url === '') { continue; }
                $d = self::one_line(isset($item['description']) ? $item['description'] : '');
                if (strlen($d) > 200) { $d = substr($d, 0, 197) . '...'; }
                $out .= "- [$title]($url)" . ($d !== '' ? ": $d" : '') . "\n";
            }
        }
        return rtrim($out, "\n") . "\n";
    }

    /**
     * Text as one plain line: tags stripped and whitespace collapsed.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-18 directory review fixes: admin escaping, wp_parse_url, wp_strip_all_tags, text domain.
     */
    private static function one_line($s) {
        return trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $s)));
    }

    /**
     * How each file would be served on this install: 'filter' —
     * WordPress serves the plugin's robots content through the
     * robots_txt filter (no physical file stands); 'virtual' —
     * the plugin answers /llms.txt itself through its rewrite;
     * 'file' — a physical file stands and the platform serves it,
     * so the plugin's generated content cannot take its place.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-16 directory review fixes: home path, named sitemap, external-services disclosure.
     */
    public static function serve_state($base = null) {
        if ($base === null) { $base = self::home_root(); }
        $base = rtrim((string) $base, '/') . '/';
        return array(
            'robots' => is_readable($base . 'robots.txt') ? 'file' : 'filter',
            'llms'   => is_readable($base . 'llms.txt') ? 'file' : 'virtual',
        );
    }

    /** The robots content to serve: the applied generated content
     *  when it stands, otherwise WordPress's own (pass-through —
      * the plugin changes nothing it was not asked to change).
     *
     * Changed: 2026-11-30 created.
     */
    public static function served_robots($stored, $fallback) {
        return (is_string($stored) && $stored !== '') ? $stored : $fallback;
    }

    /** The llms.txt content to serve, or null to let the request
      * fall through untouched when nothing was ever applied.
     *
     * Changed: 2026-11-30 created.
     */
    public static function served_llms($stored) {
        return (is_string($stored) && $stored !== '') ? $stored : null;
    }

    /**
     * The site's own data for generation, collected from WordPress
     * itself — the plugin already knows its site, so no field ever
     * asks the owner for it. Every read is guarded: outside a WP
     * boot (the test harness) the array simply comes back sparse.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-16 directory review fixes: home path, named sitemap, external-services disclosure.
     */
    public static function site_data() {
        $site = array('name' => '', 'description' => '', 'home' => '', 'sitemap' => '', 'pages' => array(), 'posts' => array());
        if (function_exists('get_bloginfo')) {
            $site['name'] = (string) get_bloginfo('name');
            $site['description'] = (string) get_bloginfo('description');
        }
        if (function_exists('home_url')) {
            $site['home'] = home_url('/');
            // #991374: the sitemap WordPress itself names — a fixed
            // /wp-sitemap.xml guess can point at a sitemap that does
            // not stand when an SEO suite serves a different one.
            $site['sitemap'] = function_exists('get_sitemap_url') ? (string) get_sitemap_url('index') : home_url('/wp-sitemap.xml');
        }
        if (function_exists('get_pages')) {
            foreach ((array) get_pages(array('post_status' => 'publish', 'sort_column' => 'menu_order,post_title')) as $p) {
                $site['pages'][] = array('title' => (string) $p->post_title, 'url' => function_exists('get_permalink') ? (string) get_permalink($p) : '', 'description' => self::one_line(isset($p->post_excerpt) ? $p->post_excerpt : ''));
            }
        }
        if (function_exists('get_posts')) {
            foreach ((array) get_posts(array('numberposts' => 20, 'post_status' => 'publish')) as $p) {
                $site['posts'][] = array('title' => (string) $p->post_title, 'url' => function_exists('get_permalink') ? (string) get_permalink($p) : '', 'description' => self::one_line(isset($p->post_excerpt) ? $p->post_excerpt : ''));
            }
        }
        return $site;
    }
}
