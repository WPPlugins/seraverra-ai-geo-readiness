<?php
/**
 * #991382 (adopting the #990456 K5 read): sitemap hygiene. Three
 * local checks, read inside WordPress with no request to the site
 * itself:
 *   1. which sitemap actually stands (core's, or an SEO suite's
 *      that switched core's off);
 *   2. whether robots.txt names THAT sitemap;
 *   3. which published content the standing sitemap leaves out,
 *      with the reason where WordPress can tell it locally.
 * Verify and report: exclusions and the sitemap itself belong
 * to the owner or the suite — reported, never changed. The one
 * repair (fix_own_line) touches only the plugin's OWN stored
 * robots, and runs only inside upkeep's monthly pass under the
 * owner's toggle (#991383's bounds).
 *
 * Pure: plain arrays in, plain arrays out. The WordPress reads
 * live in the admin class.
 *
 * Suite facts are read from each suite's own source (the #990456
 * read, 2026-11-15: Yoast SEO 28.8, Rank Math 1.0.282, All in One
 * SEO 5.0.5.1, SEOPress 10.4): each switches core sitemaps off
 * through wp_sitemaps_enabled and serves its own index at the
 * path below.
 *
 * @package SeraverraAIReadiness
 *
 * File: seraverra-ai-readiness/includes/class-seraverra-sitemap.php
 * Developer: Kuang Z.
 * Co-developers: Parker M., Simon C.
 *
 * Change history:
 *   2026-11-30  Created.
 *   2026-12-20  Screen text and messages made translatable
 */

if (!defined('ABSPATH')) { exit; }

class Seraverra_Sitemap {

    /** slug => name, the constant that marks it active, its index path,
     *  and how it stores a per-item noindex (post meta), or null where it
      * keeps that in its own table (named as not checked).
     *
     * Changed: 2026-11-30 created.
     */
    public static function suites() {
        return array(
            'yoast'    => array('name' => 'Yoast SEO',       'constant' => 'WPSEO_VERSION',      'path' => 'sitemap_index.xml', 'noindex_meta' => '_yoast_wpseo_meta-robots-noindex'),
            'rankmath' => array('name' => 'Rank Math',       'constant' => 'RANK_MATH_VERSION',  'path' => 'sitemap_index.xml', 'noindex_meta' => 'rank_math_robots'),
            'aioseo'   => array('name' => 'All in One SEO',  'constant' => 'AIOSEO_VERSION',     'path' => 'sitemap.xml',       'noindex_meta' => null),
            'seopress' => array('name' => 'SEOPress',        'constant' => 'SEOPRESS_VERSION',   'path' => 'sitemaps.xml',      'noindex_meta' => '_seopress_robots_index'),
        );
    }

    /**
     * Check 1: which sitemap stands. $ctx: public (bool), core_enabled
     * (bool, core sitemaps after every filter), core_url, home (with
     * trailing slash), suites_active (list of slugs, in suites() order).
     * Returns array('state' => 'core'|'suite'|'not_public'|'none',
     * 'url' => string|null, 'suite' => slug|null, 'name' => string|null).
     *
     * Changed: 2026-11-30 created.
     */
    public static function standing($ctx) {
        if (empty($ctx['public'])) { return array('state' => 'not_public', 'url' => null, 'suite' => null, 'name' => null); }
        if (!empty($ctx['core_enabled'])) { return array('state' => 'core', 'url' => (string) $ctx['core_url'], 'suite' => null, 'name' => 'WordPress'); }
        $suites = self::suites();
        foreach ((array) $ctx['suites_active'] as $slug) {
            if (isset($suites[$slug])) {
                return array('state' => 'suite', 'url' => rtrim((string) $ctx['home'], '/') . '/' . $suites[$slug]['path'], 'suite' => $slug, 'name' => $suites[$slug]['name']);
            }
        }
        return array('state' => 'none', 'url' => null, 'suite' => null, 'name' => null);
    }

    /**
     * The Sitemap lines a robots.txt carries, in order.
     *
     * Changed: 2026-11-30 created.
     */
    public static function robots_sitemaps($robots) {
        preg_match_all('/^\s*sitemap\s*:\s*(\S+)/im', (string) $robots, $m);
        return $m[1];
    }

    /**
     * Whether two addresses name the same page, ignoring scheme, case and a trailing slash.
     *
     * Changed: 2026-11-30 created.
     */
    private static function same_url($a, $b) {
        $n = function ($u) { return strtolower(rtrim(preg_replace('#^https?://#i', '', trim((string) $u)), '/')); };
        return $n($a) === $n($b);
    }

    /**
     * Check 2: does robots.txt name the standing sitemap?
     * 'ok'      a Sitemap line points at it
     * 'missing' no Sitemap line at all
     * 'stale'   Sitemap lines stand, none points at it
     * 'no_sitemap' nothing stands to name (not public / none)
     *
     * Changed: 2026-11-30 created.
     */
    public static function robots_check($robots, $standing) {
        $lines = self::robots_sitemaps($robots);
        if (empty($standing['url'])) { return array('state' => 'no_sitemap', 'lines' => $lines); }
        foreach ($lines as $l) { if (self::same_url($l, $standing['url'])) { return array('state' => 'ok', 'lines' => $lines); } }
        return array('state' => $lines ? 'stale' : 'missing', 'lines' => $lines);
    }

    /**
     * Check 3: published content the standing sitemap leaves out.
     * $items: array('title','url','type',
     *   'noindex' => slug|null (the suite that marked it noindex)).
     * $included_types: post types core's sitemap lists (core only).
     * Returns list of array('title','url','reason').
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 sentences translatable, with plural forms.
     */
    public static function exclusions($items, $standing, $included_types) {
        $out = array();
        $suites = self::suites();
        foreach ((array) $items as $it) {
            $reason = null;
            if ($standing['state'] === 'core') {
                // Core lists published items of the post types its posts
                // provider carries (public, viewable, not attachments,
                // after wp_sitemaps_post_types); it applies no password
                // filter (read from core's class-wp-sitemaps-posts.php).
                if (!in_array($it['type'], (array) $included_types, true)) { $reason = __('its post type is not in the WordPress sitemap', 'seraverra-ai-geo-readiness'); }
            }
            if ($reason === null && !empty($it['noindex']) && isset($suites[$it['noindex']])) {
                $reason = sprintf(
                    /* translators: %s: SEO plugin name. */
                    __('it is set to noindex in %s', 'seraverra-ai-geo-readiness'),
                    $suites[$it['noindex']]['name']
                );
            }
            if ($reason !== null) { $out[] = array('title' => (string) $it['title'], 'url' => (string) $it['url'], 'reason' => $reason); }
        }
        return $out;
    }

    /** Does a suite's stored robots meta say noindex? (Rank Math keeps
      * an array of directives; Yoast stores '1'; SEOPress stores 'yes'.)
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-21 unserialize with allowed_classes=false — the Rank Math meta is an
     *          array of strings; refusing object instantiation closes a PHP object-injection
     *          vector if that meta ever holds a crafted payload.
     */
    public static function meta_says_noindex($slug, $value) {
        if ($slug === 'rankmath') {
            if (is_string($value)) { $u = @unserialize($value, array('allowed_classes' => false)); if (is_array($u)) { $value = $u; } }
            return is_array($value) && in_array('noindex', $value, true);
        }
        if ($slug === 'yoast') { return (string) $value === '1'; }
        if ($slug === 'seopress') { return (string) $value === 'yes'; }
        return false;
    }

    /**
     * The one repair: the plugin's OWN served robots.txt Sitemap
     * line. $own_default is the line the builder adds from site
     * data (WordPress's wp-sitemap.xml). Where robots already
     * names the standing sitemap, nothing changes. Where the
     * builder's own default line stands but another sitemap is
     * the real one, that line is replaced. Where no Sitemap line
     * stands, the standing one is added. Any other Sitemap line
     * is the owner's and is left alone. Called only by upkeep's
     * monthly pass, under the owner's toggle, on the plugin's
     * own stored robots (#991383).
     *
     * Changed: 2026-11-30 created.
     */
    public static function fix_own_line($robots, $standing, $own_default) {
        $robots = (string) $robots;
        if (empty($standing['url'])) { return $robots; }
        $check = self::robots_check($robots, $standing);
        if ($check['state'] === 'ok') { return $robots; }
        if ($check['state'] === 'missing') { return rtrim($robots, "\n") . "\n\nSitemap: " . $standing['url'] . "\n"; }
        $out = array(); $replaced = false;
        foreach (explode("\n", $robots) as $line) {
            if (!$replaced && preg_match('/^\s*sitemap\s*:\s*(\S+)/i', $line, $m) && self::same_url($m[1], $own_default)) {
                $out[] = 'Sitemap: ' . $standing['url']; $replaced = true; continue;
            }
            $out[] = $line;
        }
        return implode("\n", $out);
    }

    /**
     * Plain sentences for the owner.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 sentences translatable, with plural forms.
     */
    public static function report_lines($standing, $robots_check, $exclusions, $aioseo_unchecked = false) {
        $lines = array();
        if ($standing['state'] === 'not_public') {
            $lines[] = __('Your site is set to ask search engines not to index it, so WordPress serves no sitemap. This plugin never overrides that setting.', 'seraverra-ai-geo-readiness');
            return $lines;
        }
        if ($standing['state'] === 'none') {
            $lines[] = __('No sitemap is switched on for this site. WordPress\'s own sitemap is off and no SEO plugin this tool knows serves one.', 'seraverra-ai-geo-readiness');
            return $lines;
        }
        $lines[] = $standing['state'] === 'suite'
            ? sprintf(
                /* translators: 1: sitemap address, 2: SEO plugin name. */
                __('Your sitemap is %1$s, served by %2$s.', 'seraverra-ai-geo-readiness'),
                $standing['url'],
                $standing['name']
            )
            : sprintf(
                /* translators: %s: sitemap address. */
                __('Your sitemap is %s, served by WordPress.', 'seraverra-ai-geo-readiness'),
                $standing['url']
            );
        if ($robots_check['state'] === 'ok') { $lines[] = __('Your robots.txt points to it.', 'seraverra-ai-geo-readiness'); }
        elseif ($robots_check['state'] === 'missing') { $lines[] = __('Your robots.txt does not name your sitemap.', 'seraverra-ai-geo-readiness'); }
        else {
            $lines[] = sprintf(
                /* translators: %s: sitemap addresses named in robots.txt. */
                __('Your robots.txt names a different sitemap (%s), not the one your site serves.', 'seraverra-ai-geo-readiness'),
                implode(', ', $robots_check['lines'])
            );
        }
        if ($exclusions) {
            $first = $exclusions[0];
            $lines[] = sprintf(
                /* translators: 1: number of items, 2: title of one item, 3: why it is left out. */
                _n(
                    '%1$d published item is left out of your sitemap. For example: %2$s, because %3$s.',
                    '%1$d published items are left out of your sitemap. For example: %2$s, because %3$s.',
                    count($exclusions),
                    'seraverra-ai-geo-readiness'
                ),
                count($exclusions),
                $first['title'],
                $first['reason']
            );
        } else {
            $lines[] = __('No published page or post is left out of your sitemap.', 'seraverra-ai-geo-readiness');
        }
        if ($aioseo_unchecked) { $lines[] = __('All in One SEO keeps its noindex settings in its own tables, so this check cannot see them.', 'seraverra-ai-geo-readiness'); }
        return $lines;
    }
}
