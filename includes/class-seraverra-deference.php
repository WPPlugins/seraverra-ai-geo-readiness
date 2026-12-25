<?php
/**
 * #991381 (adopting the #990456 read): LLMS.TXT SERVING DEFERENCE.
 * When an SEO suite already serves /llms.txt, this plugin stands
 * its own serving down instead of competing for the address
 * (defer, never fight). It reads and detects; it never serves in
 * competition. The robots arm is unaffected.
 *
 * How each suite serves llms.txt, read from its own source by the
 * #990456 read (2026-11-15, read only; no suite code ran):
 *   Yoast SEO 28.8     option wpseo['enable_llms_txt'] === true (off
 *                      by default); writes a PHYSICAL llms.txt at
 *                      the site root, refreshed by a weekly cron.
 *   All in One SEO 5.0.5.1 (Lite)  option aioseo_options, a JSON
 *                      string, sitemap.llms.enable === true (off by
 *                      default); writes a PHYSICAL llms.txt beside
 *                      wp-content.
 *   Rank Math 1.0.282  module 'llms-txt' in option rank_math_modules
 *                      (off by default); serves through the rewrite
 *                      '^llms\.txt$' => 'index.php?llms_txt=1', the
 *                      same pattern as this plugin's, so which one
 *                      answers is rule-order luck. This is the case
 *                      deference cures.
 *   SEOPress 10.4 free carries no llms.txt serving code; the feature
 *                      is in SEOPress PRO, whose source was not
 *                      available to the read. It is detected only
 *                      through the generic check below (another
 *                      ^llms\.txt$ rewrite rule).
 *
 * Pure: plain values in, plain arrays out. The admin class gathers
 * the live values (constants + options) and reads state() from here.
 *
 * @package SeraverraAIReadiness
 *
 * File: seraverra-ai-readiness/includes/class-seraverra-deference.php
 * Developer: Kuang Z.
 * Co-developers: Parker M., Simon C.
 *
 * Change history:
 *   2026-11-30  Created.
 *   2026-12-20  Screen text and messages made translatable
 */

if (!defined('ABSPATH')) { exit; }

class Seraverra_Deference {

    const OWN_RULE = 'index.php?seraverra_llms=1';

    /**
     * Yoast's switch: the wpseo option array, enable_llms_txt === true.
     *
     * Changed: 2026-11-30 created.
     */
    public static function yoast_on($active, $wpseo) {
        return (bool) $active && is_array($wpseo) && isset($wpseo['enable_llms_txt']) && $wpseo['enable_llms_txt'] === true;
    }

    /**
     * All in One SEO's switch: aioseo_options is a JSON string.
     *
     * Changed: 2026-11-30 created.
     */
    public static function aioseo_on($active, $options) {
        if (!$active) { return false; }
        $o = is_string($options) ? json_decode($options, true) : $options;
        return is_array($o) && isset($o['sitemap']['llms']['enable']) && $o['sitemap']['llms']['enable'] === true;
    }

    /**
     * Rank Math's switch: 'llms-txt' among the active modules.
     *
     * Changed: 2026-11-30 created.
     */
    public static function rankmath_on($active, $modules) {
        return (bool) $active && is_array($modules) && in_array('llms-txt', $modules, true);
    }

    /** Another rewrite rule answering /llms.txt that is not this
      * plugin's own. $rules: the stored rewrite_rules option.
     *
     * Changed: 2026-11-30 created.
     */
    public static function other_rule($rules) {
        if (!is_array($rules)) { return null; }
        foreach ($rules as $regex => $target) {
            if (preg_match('/^\^?llms\\\\?\.txt\$?$/', (string) $regex) && (string) $target !== self::OWN_RULE) { return (string) $target; }
        }
        return null;
    }

    /**
     * Who else serves /llms.txt, if anyone. $ctx: yoast, aioseo,
     * rankmath (bools, from the switches above), other_rule
     * (string|null). Returns array('defer' => bool, 'by' => name|null,
     * 'how' => 'file'|'rewrite'|null). A physical llms.txt with no
     * suite behind it is not deference: the plugin already names
     * that state (the platform serves the file).
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 "another plugin" translatable.
     */
    public static function state($ctx) {
        if (!empty($ctx['yoast']))    { return array('defer' => true, 'by' => 'Yoast SEO', 'how' => 'file'); }
        if (!empty($ctx['aioseo']))   { return array('defer' => true, 'by' => 'All in One SEO', 'how' => 'file'); }
        if (!empty($ctx['rankmath'])) { return array('defer' => true, 'by' => 'Rank Math', 'how' => 'rewrite'); }
        if (!empty($ctx['other_rule'])) { return array('defer' => true, 'by' => __('another plugin', 'seraverra-ai-geo-readiness'), 'how' => 'rewrite'); }
        return array('defer' => false, 'by' => null, 'how' => null);
    }
}
