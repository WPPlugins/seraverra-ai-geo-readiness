<?php
/**
 * #991383 (adopting the #990283 read): the upkeep engine, in its
 * local form, as a FREE feature — Outreach's ruling: work the
 * plugin does locally on the owner's own site is free. The read's
 * paid framing does not adopt, and no piece of this engine talks
 * to the scan service (a future service re-check piece would be
 * Full, and would be a separate build).
 *
 * K1, the AI-access regression watch: after a content, settings
 * or plugin change, the site's own robots.txt / llms.txt are
 * re-read LOCALLY (Seraverra_Local::inspect, no fetch) and
 * compared with the last read. Anything that newly blocks a
 * watched AI crawler, or drops the llms file, is flagged. Under
 * the owner's Auto-fix toggle the plugin repairs what is its own
 * to repair (it regenerates and re-applies its own files) and
 * re-reads; whatever still fails has a cause outside the plugin,
 * which is named and left alone (defer, never fight). With the
 * toggle OFF it reports and waits.
 *
 * K4, the content-freshness monthly pass: once a month the pass
 * finds published content untouched beyond the stale age, and
 * keeps llms.txt and the robots Sitemap reference current
 * (toggle ON: regenerated and applied; OFF: the difference is
 * shown and waits for the click). Every pass leaves a plain
 * report for the owner of what it did.
 *
 * Outreach's two bounds stand in the wiring: upkeep refreshes
 * only a pair the owner has applied, under the toggle the owner
 * has set — it never starts serving on its own.
 *
 * Everything here that decides is pure: plain arrays in, plain
 * arrays out, so the suite runs it without a WordPress boot. The
 * WordPress wiring (hooks, cron, options) lives in the admin
 * class.
 *
 * @package SeraverraAIReadiness
 *
 * File: seraverra-ai-readiness/includes/class-seraverra-upkeep.php
 * Developer: Kuang Z.
 * Co-developers: Parker M., Simon C.
 *
 * Change history:
 *   2026-11-30  Created.
 *   2026-12-20  Screen text and messages made translatable
 */

if (!defined('ABSPATH')) { exit; }

class Seraverra_Upkeep {

    /** Default stale age for K4, in days. Filterable
     *  ('seraverra_stale_days'); the ticket names "a set age" and
     *  no figure, so the default is logged on #990283's face. */
    const STALE_DAYS = 365;

    /** The monthly pass runs when this long has passed since the
     *  last one. */
    const PASS_INTERVAL = 2592000; // 30 days, in seconds

    /** The watch's view of one local read: only what K1 judges.
     *  $virtual_llms: the plugin itself serves /llms.txt (stored
     *  content + its rewrite rule standing); the local read sees
      * only a physical file, so the served state is passed in.
     *
     * Changed: 2026-11-30 created.
     */
    public static function snapshot($inspect, $virtual_llms = false) {
        $blocked = isset($inspect['blocked']) && is_array($inspect['blocked']) ? array_values($inspect['blocked']) : array();
        sort($blocked);
        return array(
            'blocked'       => $blocked,
            'llms_present'  => !empty($inspect['llms_present']) || (bool) $virtual_llms,
            'robots_source' => isset($inspect['robots_source']) ? (string) $inspect['robots_source'] : 'generated',
        );
    }

    /**
     * K1: what got worse between two snapshots. A first read (no
     * previous) flags nothing: the watch judges change, and the
     * standing state is already on the page's local read.
     * Returns a list of findings, each array('kind', 'crawlers'?).
     *
     * Changed: 2026-11-30 created.
     */
    public static function regressions($previous, $current) {
        if (!is_array($previous)) { return array(); }
        $out = array();
        $newly = array_values(array_diff($current['blocked'], $previous['blocked']));
        if ($newly) { $out[] = array('kind' => 'newly_blocked', 'crawlers' => $newly); }
        if (!empty($previous['llms_present']) && empty($current['llms_present'])) {
            $out[] = array('kind' => 'llms_dropped');
        }
        return $out;
    }

    /**
     * Where a finding comes from, read from the install's own state,
     * so the owner is told the real cause and the plugin knows whether
     * it may act. $ctx: public (bool, blog_public), robots_file (bool,
     * a physical robots.txt stands), llms_file (bool), applied (bool,
     * the plugin serves its files), served_robots_blocked (list: what
     * the plugin's own stored robots blocks; always empty for the ten
     * by construction).
     *   'not_public'     the site asks search engines away; the plugin never overrides that
     *   'physical_file'  a file on disk answers first; the platform serves it
     *   'not_applied'    the plugin is not serving its files; applying them is the owner's click
     *   'other_plugin'   the plugin's own output allows the crawler, yet the read blocks it:
     *                    something later in the robots_txt filter rewrote it (defer)
     *   'plugin_state'   the plugin's own stored files are missing or stale: its own to repair
     *
     * Changed: 2026-11-30 created.
     */
    public static function cause($finding, $ctx) {
        if ($finding['kind'] === 'newly_blocked') {
            if (empty($ctx['public'])) { return 'not_public'; }
            if (!empty($ctx['robots_file'])) { return 'physical_file'; }
            if (empty($ctx['applied'])) { return 'not_applied'; }
            if (!empty($ctx['served_robots_blocked'])) { return 'plugin_state'; }
            return 'other_plugin';
        }
        // llms_dropped
        if (!empty($ctx['llms_file'])) { return 'physical_file'; }
        if (empty($ctx['applied'])) { return 'not_applied'; }
        return 'plugin_state';
    }

    /** Is this finding the plugin's own to repair? Only its own
     *  state: it never overrides a not-public site, never writes over
     *  a physical file, never starts serving without the owner's
      * apply, and never fights another plugin's filter.
     *
     * Changed: 2026-11-30 created.
     */
    public static function repairable($cause) {
        return $cause === 'plugin_state';
    }

    /**
     * K1 decision for one watch run: findings with causes, which to
     * repair now (toggle ON and repairable), and which wait.
     *
     * Changed: 2026-11-30 created.
     */
    public static function watch_plan($previous, $current, $ctx, $autofix) {
        $plan = array('findings' => array(), 'repair' => false);
        foreach (self::regressions($previous, $current) as $f) {
            $f['cause'] = self::cause($f, $ctx);
            $f['action'] = self::repairable($f['cause']) ? ($autofix ? 'repair' : 'wait') : 'report';
            if ($f['action'] === 'repair') { $plan['repair'] = true; }
            $plan['findings'][] = $f;
        }
        return $plan;
    }

    /** After a repair, the second read settles each finding: fixed,
      * or still standing (then reported, never retried in a loop).
     *
     * Changed: 2026-11-30 created.
     */
    public static function settle($plan, $after) {
        foreach ($plan['findings'] as $i => $f) {
            if ($f['action'] !== 'repair') { continue; }
            if ($f['kind'] === 'newly_blocked') {
                $left = array_values(array_intersect($f['crawlers'], $after['blocked']));
                $plan['findings'][$i]['result'] = $left ? 'still_blocked' : 'repaired';
                if ($left) { $plan['findings'][$i]['still'] = $left; }
            } else {
                $plan['findings'][$i]['result'] = !empty($after['llms_present']) ? 'repaired' : 'still_missing';
            }
        }
        return $plan;
    }

    // ── K4: the monthly pass ────────────────────────────────────

    /**
     * Days without an update before a page counts as stale, filterable.
     *
     * Changed: 2026-11-30 created.
     */
    public static function stale_days() {
        $days = self::STALE_DAYS;
        if (function_exists('apply_filters')) { $days = (int) apply_filters('seraverra_stale_days', $days); }
        return $days > 0 ? $days : self::STALE_DAYS;
    }

    /**
     * Is the monthly pass due?
     *
     * Changed: 2026-11-30 created.
     */
    public static function pass_due($last_pass, $now) {
        return !is_numeric($last_pass) || ((int) $now - (int) $last_pass) >= self::PASS_INTERVAL;
    }

    /**
     * Published content untouched beyond the stale age. $items: list
     * of array('title','url','modified' => unix seconds). Oldest first.
     *
     * Changed: 2026-11-30 created.
     */
    public static function stale_content($items, $now, $days) {
        $limit = (int) $now - ((int) $days * 86400);
        $out = array();
        foreach ((array) $items as $it) {
            if (!isset($it['modified']) || !is_numeric($it['modified'])) { continue; }
            if ((int) $it['modified'] < $limit) {
                $out[] = array('title' => (string) $it['title'], 'url' => (string) $it['url'],
                    'days' => (int) floor(((int) $now - (int) $it['modified']) / 86400));
            }
        }
        usort($out, function ($a, $b) { return $b['days'] - $a['days']; });
        return $out;
    }

    /** The links an llms.txt lists, as a set (for the report's
      * added/removed counts).
     *
     * Changed: 2026-11-30 created.
     */
    public static function llms_links($llms) {
        preg_match_all('/^- \[[^\]]*\]\(([^)\s]+)\)/m', (string) $llms, $m);
        return array_values(array_unique($m[1]));
    }

    /**
     * The sitemap addresses named in a robots.txt.
     *
     * Changed: 2026-11-30 created.
     */
    public static function sitemap_lines($robots) {
        preg_match_all('/^\s*sitemap\s*:\s*(\S+)/im', (string) $robots, $m);
        return $m[1];
    }

    /**
     * K4: the pass's plan from the stored (served) files and freshly
     * generated ones. Toggle ON: apply; OFF: show and wait. Nothing
     * applies when the owner has never applied the files (the toggle
     * never starts serving by itself).
     *
     * Changed: 2026-11-30 created.
     */
    public static function pass_plan($stored, $fresh, $applied, $autofix) {
        $old = self::llms_links(isset($stored['llms']) ? $stored['llms'] : '');
        $new = self::llms_links($fresh['llms']);
        $plan = array(
            'llms_changed'    => isset($stored['llms']) ? $stored['llms'] !== $fresh['llms'] : true,
            'robots_changed'  => isset($stored['robots']) ? $stored['robots'] !== $fresh['robots'] : true,
            'links_added'     => count(array_diff($new, $old)),
            'links_removed'   => count(array_diff($old, $new)),
            'sitemaps'        => self::sitemap_lines($fresh['robots']),
        );
        $changed = $plan['llms_changed'] || $plan['robots_changed'];
        if (!$applied) { $plan['action'] = 'not_applied'; }
        elseif (!$changed) { $plan['action'] = 'current'; }
        else { $plan['action'] = $autofix ? 'apply' : 'wait'; }
        return $plan;
    }

    /** The owner's report: plain sentences, one per thing the
     *  pass did or found. $report: array('ran_at', 'pass' =>
     *  pass_plan result, 'stale' => list). Watch findings are not
     *  the pass's to state — the card reads them from the watch
      * report alone (#991383 defect cure).
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 sentences translatable, with plural forms.
     */
    public static function report_lines($report) {
        $lines = array();
        $p = isset($report['pass']) ? $report['pass'] : null;
        if ($p) {
            if ($p['action'] === 'apply') {
                $what = array();
                if ($p['links_added']) {
                    /* translators: %d: number of pages. */
                    $what[] = sprintf(_n('%d page added', '%d pages added', $p['links_added'], 'seraverra-ai-geo-readiness'), $p['links_added']);
                }
                if ($p['links_removed']) {
                    /* translators: %d: number of pages. */
                    $what[] = sprintf(_n('%d page removed', '%d pages removed', $p['links_removed'], 'seraverra-ai-geo-readiness'), $p['links_removed']);
                }
                $lines[] = $what
                    ? sprintf(
                        /* translators: %s: what changed, such as "2 pages added". */
                        __('Updated your llms.txt and robots.txt (%s).', 'seraverra-ai-geo-readiness'),
                        implode(', ', $what)
                    )
                    : __('Updated your llms.txt and robots.txt.', 'seraverra-ai-geo-readiness');
            } elseif ($p['action'] === 'wait') {
                $lines[] = __('Your llms.txt or robots.txt is out of date. Auto-fix is off, so nothing was changed. Use "Regenerate both files" on the Free Tools tab to update them.', 'seraverra-ai-geo-readiness');
            } elseif ($p['action'] === 'current') {
                $lines[] = __('Your llms.txt and robots.txt are up to date. Nothing needed changing.', 'seraverra-ai-geo-readiness');
            } else {
                $lines[] = __('Your AI files are not set up yet, so the monthly pass changed nothing.', 'seraverra-ai-geo-readiness');
            }
            if ($p['action'] !== 'not_applied') {
                $lines[] = $p['sitemaps']
                    ? sprintf(
                        /* translators: %s: sitemap addresses. */
                        __('Your robots.txt points to your sitemap: %s.', 'seraverra-ai-geo-readiness'),
                        implode(', ', $p['sitemaps'])
                    )
                    : __('Your robots.txt does not name a sitemap.', 'seraverra-ai-geo-readiness');
            }
        }
        $stale = isset($report['stale']) ? $report['stale'] : array();
        if ($stale) {
            $lines[] = sprintf(
                /* translators: 1: number of pages, 2: day limit, 3: title of the oldest page, 4: its age in days. */
                _n(
                    '%1$d published page has not been updated in over %2$d days. The oldest: %3$s (%4$s days).',
                    '%1$d published pages have not been updated in over %2$d days. The oldest: %3$s (%4$s days).',
                    count($stale),
                    'seraverra-ai-geo-readiness'
                ),
                count($stale),
                (int) $report['stale_days'],
                $stale[0]['title'],
                (string) $stale[0]['days']
            );
        } elseif ($p) {
            $lines[] = sprintf(
                /* translators: %d: day limit. */
                __('No published page is older than %d days without an update.', 'seraverra-ai-geo-readiness'),
                (int) $report['stale_days']
            );
        }
        // Watch findings are NOT folded here (#991383 defect cure,
        // Outreach's FAIL 2026-11-27): the card reads them from the
        // watch report alone, so a finding is stated once — the
        // fold stated it again from the pass-time snapshot.
        return $lines;
    }

    /**
     * One plain sentence per watch finding, naming its cause.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 sentences translatable, with plural forms.
     */
    public static function finding_line($f) {
        $who = $f['kind'] === 'newly_blocked'
            ? sprintf(
                /* translators: %s: AI crawler names. */
                _n('%s is now blocked by your robots.txt', '%s are now blocked by your robots.txt', count($f['crawlers']), 'seraverra-ai-geo-readiness'),
                implode(', ', $f['crawlers'])
            )
            : __('Your llms.txt is no longer there', 'seraverra-ai-geo-readiness');
        $why = array(
            'not_public'    => __('because your site is set to ask search engines not to index it (Settings, Reading). This plugin never overrides that setting.', 'seraverra-ai-geo-readiness'),
            'physical_file' => __('because a file on your server now answers first. This plugin does not write over files on your server.', 'seraverra-ai-geo-readiness'),
            'not_applied'   => __('and this plugin is not serving your AI files. Apply them on the Free Tools tab.', 'seraverra-ai-geo-readiness'),
            'other_plugin'  => __('because another plugin changes your robots.txt after this one. This plugin does not fight other plugins; check that plugin\'s settings.', 'seraverra-ai-geo-readiness'),
            'plugin_state'  => __('because this plugin\'s own files were out of date.', 'seraverra-ai-geo-readiness'),
        );
        $s = $who . ' ' . (isset($why[$f['cause']]) ? $why[$f['cause']] : '');
        if (isset($f['result'])) {
            $s .= ' ' . ($f['result'] === 'repaired' ? __('Fixed automatically.', 'seraverra-ai-geo-readiness') : __('The automatic fix did not clear it.', 'seraverra-ai-geo-readiness'));
        } elseif ($f['action'] === 'wait') {
            $s .= ' ' . __('Auto-fix is off, so nothing was changed. Use "Regenerate both files" on the Free Tools tab to fix it.', 'seraverra-ai-geo-readiness');
        }
        return trim($s);
    }
}
