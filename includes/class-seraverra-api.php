<?php
/**
 * Seraverra API client — wraps the existing scan API's anonymous
 * light preview: GET /api/teaser?url=<url> (handleTeaserLight).
 *
 * No credential is sent or stored, ever: the endpoint is anonymous
 * by design, and a public plugin must not ship a secret.
 *
 * Render model (the seam the admin layer consumes):
 *   array(
 *     'state'      => 'ok' | 'blocked' | 'retry_tomorrow' | 'input_error' | 'unavailable',
 *     'url'        => string,           // the URL as the API normalized it (ok/blocked)
 *     'grade'      => string|null,      // overall letter grade (ok)
 *     'categories' => array of array('category'=>string, 'label'=>string, 'grade'=>string),
 *     'top_finding'=> array('title','why','fix','category') | null,
 *     'locked'     => array of array('title','category'),
 *     'message'    => string|null,      // the API's own words, verbatim
 *     'error'      => string|null,      // the API's error code, verbatim
 *   )
 *
 * File: seraverra-ai-readiness/includes/class-seraverra-api.php
 * Developer: Kuang Z.
 * Co-developers: Parker M., Simon C.
 *
 * Change history:
 *   2026-11-30  Created.
 *   2026-12-18  Directory review fixes: admin escaping, wp_parse_url, wp_strip_all_tags, text domain.
 *   2026-12-20  Screen text and messages made translatable
 */

if (!defined('ABSPATH')) { exit; }

class Seraverra_API {

    // #991380: the shipped default is production. The staging
    // host's license endpoint sits behind Cloudflare Access, so
    // no customer's plugin could ever activate against it; the
    // option and the filter below still let staging builds
    // point home.
    const DEFAULT_BASE = 'https://api.seraverra.com';
    const TIMEOUT = 45;

    /**
     * The API base URL: an option, filterable for staging builds.
     *
     * Changed: 2026-11-30 created.
     */
    public static function base_url() {
        $base = function_exists('get_option') ? get_option('seraverra_api_base', self::DEFAULT_BASE) : self::DEFAULT_BASE;
        if (function_exists('apply_filters')) { $base = apply_filters('seraverra_api_base', $base); }
        return rtrim(is_string($base) && $base !== '' ? $base : self::DEFAULT_BASE, '/');
    }

    /**
     * Display name of a scan category.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 messages and category names translatable.
     */
    private static function category_label($category) {
        $labels = array(
            'crawler_access' => __('Crawler access', 'seraverra-ai-geo-readiness'),
            'metadata'       => __('Metadata', 'seraverra-ai-geo-readiness'),
            'structure'      => __('Structure', 'seraverra-ai-geo-readiness'),
            'faq'            => __('FAQ signals', 'seraverra-ai-geo-readiness'),
            'content'        => __('Content', 'seraverra-ai-geo-readiness'),
            'performance'    => __('Performance', 'seraverra-ai-geo-readiness'),
        );
        return isset($labels[$category]) ? $labels[$category] : ucwords(str_replace('_', ' ', (string) $category));
    }

    /**
     * Map a raw HTTP result onto the render model. Pure: no I/O, so
     * the suite exercises it directly against recorded fixtures.
     *
     * @param int         $status HTTP status, 0 on transport failure.
     * @param string|null $body   Response body.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 messages and category names translatable.
     */
    public static function model_from_response($status, $body) {
        $model = array(
            'state' => 'unavailable', 'url' => '', 'grade' => null,
            'categories' => array(), 'top_finding' => null, 'locked' => array(),
            'message' => null, 'error' => null,
        );
        $data = is_string($body) ? json_decode($body, true) : null;

        if ($status === 200 && is_array($data) && isset($data['teaser']) && is_array($data['teaser'])) {
            $t = $data['teaser'];
            $model['state'] = 'ok';
            $model['url'] = isset($t['url']) ? (string) $t['url'] : '';
            $model['grade'] = isset($t['grade']) ? (string) $t['grade'] : null;
            if (isset($t['categories']) && is_array($t['categories'])) {
                foreach ($t['categories'] as $c) {
                    if (!isset($c['category'])) { continue; }
                    $model['categories'][] = array(
                        'category'    => (string) $c['category'],
                        'label'       => self::category_label($c['category']),
                        'grade'       => isset($c['grade']) ? (string) $c['grade'] : '',
                        // #990101: a category the light path could not
                        // judge arrives with grade null + its reason.
                        'not_checked' => !empty($c['not_checked']) ? (string) $c['not_checked'] : null,
                    );
                }
            }
            if (isset($t['top_finding']) && is_array($t['top_finding'])) {
                $f = $t['top_finding'];
                $model['top_finding'] = array(
                    'title'    => isset($f['title']) ? (string) $f['title'] : '',
                    'why'      => isset($f['why']) ? (string) $f['why'] : '',
                    'fix'      => isset($f['fix']) ? (string) $f['fix'] : '',
                    'category' => isset($f['category']) ? (string) $f['category'] : '',
                );
            }
            // #990101: one plain next-step recommendation rides
            // the payload beside the findings.
            $model['recommendation'] = !empty($t['recommendation']) ? (string) $t['recommendation'] : null;
            if (isset($t['locked_findings']) && is_array($t['locked_findings'])) {
                foreach ($t['locked_findings'] as $f) {
                    if (!isset($f['title'])) { continue; }
                    $model['locked'][] = array(
                        'title'    => (string) $f['title'],
                        'category' => isset($f['category']) ? (string) $f['category'] : '',
                        // #990101: every finding carries its fix —
                        // the locked ones too.
                        'fix'      => isset($f['fix']) ? (string) $f['fix'] : '',
                    );
                }
            }
            return $model;
        }

        $error = (is_array($data) && isset($data['error'])) ? (string) $data['error'] : null;
        $message = (is_array($data) && isset($data['message'])) ? (string) $data['message'] : null;
        $model['error'] = $error;
        $model['message'] = $message;

        if ($error === 'fetch_blocked') {
            // A result, not a failure: the site refuses automated
            // visits, which is the crawler-access finding itself.
            $model['state'] = 'blocked';
        } elseif ($error === 'rate_limited' || $status === 429) {
            // Shared egress IPs share the daily budget: never render
            // this as a property of the checked site.
            $model['state'] = 'retry_tomorrow';
            if ($model['message'] === null) {
                $model['message'] = __('The free check limit for today has been reached. Please try again tomorrow.', 'seraverra-ai-geo-readiness');
            }
        } elseif ($error === 'invalid_url' || $error === 'fetch_failed' || $status === 400) {
            $model['state'] = 'input_error';
            if ($model['message'] === null) {
                $model['message'] = $error === 'invalid_url'
                    ? __('That does not look like a valid website address. Check it and try again.', 'seraverra-ai-geo-readiness')
                    : __('Could not load that site. Check the URL and try again.', 'seraverra-ai-geo-readiness');
            }
        } else {
            $model['state'] = 'unavailable';
            if ($model['message'] === null) {
                $model['message'] = __('The check service is unavailable right now. Please try again later.', 'seraverra-ai-geo-readiness');
            }
        }
        return $model;
    }

    /**
     * #990100: is this a plausible website address at all? A bare
     * word ("ptownbarpgh") has no TLD: it is not a site, and sending
     * it to the API only earns a fetch failure that renders as a
     * finding about a site that does not exist. Pure and local —
     * the host must be dotted (or an IP literal) with valid labels.
     * The API gates identically server-side; this keeps the
     * plugin's input_error honest without a round trip.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-18 directory review fixes: admin escaping, wp_parse_url, wp_strip_all_tags, text domain.
     */
    public static function is_plausible_url($url) {
        $s = trim((string) $url);
        if ($s === '') { return false; }
        if (!preg_match('#^https?://#i', $s)) { $s = 'https://' . $s; }
        $host = wp_parse_url($s, PHP_URL_HOST);
        if (!is_string($host) || $host === '') { return false; }
        $bare = trim($host, '[]');
        if (filter_var($bare, FILTER_VALIDATE_IP)) { return true; }
        if (strpos($host, '.') === false) { return false; }
        foreach (explode('.', $host) as $label) {
            if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/i', $label)) { return false; }
        }
        return true;
    }

    /**
     * Run the check for $url against the staging scan API.
     * Returns the render model; never throws.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 messages and category names translatable.
     */
    public static function run_check($url) {
        if (!self::is_plausible_url($url)) {
            // #990100: fire the input_error state locally — the same
            // model the API's 400 invalid_url maps to, with no
            // request sent.
            return self::model_from_response(400, '{"error":"invalid_url"}');
        }
        $endpoint = self::base_url() . '/api/teaser?url=' . rawurlencode((string) $url);
        $response = wp_remote_get($endpoint, array(
            'timeout'     => self::TIMEOUT,
            'redirection' => 3,
            'headers'     => array('Accept' => 'application/json'),
            'user-agent'  => 'Seraverra-WordPress-Plugin/' . (defined('SERAVERRA_PLUGIN_VERSION') ? SERAVERRA_PLUGIN_VERSION : '0.1.0'),
        ));
        if (is_wp_error($response)) {
            $model = self::model_from_response(0, null);
            $model['message'] = sprintf(
                /* translators: %s: the connection error. */
                __('The check could not reach the Seraverra service: %s', 'seraverra-ai-geo-readiness'),
                $response->get_error_message()
            );
            return $model;
        }
        return self::model_from_response((int) wp_remote_retrieve_response_code($response), wp_remote_retrieve_body($response));
    }

    /**
     * #990338: map a license-validation result onto its model.
     * Pure: no I/O, so the suite exercises it directly. States:
     * 'active' | 'invalid' | 'expired' | 'wrong_site' |
     * 'unavailable' (the endpoint's own word for a Seraverra-
     * side failure, reason attached) | 'unreachable'. The endpoint's own words ride in 'message'
     * verbatim for the states that carry them; 'unreachable'
     * (a transport failure, a non-200, an unparseable body, the
     * endpoint not configured) carries none — the admin layer
     * names that state in its own plain words, because it is a
     * fact about this server's connection, not about the key.
     *
     * Changed: 2026-11-30 created.
     */
    public static function license_model_from_response($status, $body) {
        $data = is_string($body) ? json_decode($body, true) : null;
        if (($status === 200 || $status === 400) && is_array($data) && isset($data['state'])) {
            if (!empty($data['valid']) && $data['state'] === 'active') {
                return array('state' => 'active', 'message' => null);
            }
            if (empty($data['valid']) && in_array($data['state'], array('invalid', 'expired', 'wrong_site', 'unavailable'), true)) {
                // The endpoint's words: 'message' on the shape as
                // built, 'reason' on the #990536 face's naming —
                // the plugin reads either, so the contract's field
                // name can settle on the endpoint's side alone.
                $words = isset($data['message']) ? $data['message'] : (isset($data['reason']) ? $data['reason'] : null);
                return array(
                    'state'   => $data['state'],
                    'message' => $words !== null ? (string) $words : null,
                );
            }
        }
        return array('state' => 'unreachable', 'message' => null);
    }

    /** #990338: is this stored license state the unlocked one?
      * The single gate every Full surface reads.
     *
     * Changed: 2026-11-30 created.
     */
    public static function license_unlocked($state) {
        return $state === 'active';
    }

    /**
     * #990338: validate a license key against Seraverra, on the
     * activation click. The plugin holds no Seraverra or Polar
     * credential — Seraverra's endpoint checks the key
     * server-side and binds it to this site. Never throws.
     *
     * Changed: 2026-11-30 created.
     */
    public static function validate_license($key, $site) {
        $response = wp_remote_post(self::base_url() . '/api/license/validate', array(
            'timeout'    => self::TIMEOUT,
            'headers'    => array('Content-Type' => 'application/json', 'Accept' => 'application/json'),
            'body'       => wp_json_encode(array('key' => (string) $key, 'site' => (string) $site)),
            'user-agent' => 'Seraverra-WordPress-Plugin/' . (defined('SERAVERRA_PLUGIN_VERSION') ? SERAVERRA_PLUGIN_VERSION : '0.1.0'),
        ));
        if (is_wp_error($response)) {
            return self::license_model_from_response(0, null);
        }
        return self::license_model_from_response((int) wp_remote_retrieve_response_code($response), wp_remote_retrieve_body($response));
    }

    /**
     * #991384 (adopting the #990739 read): the paid check — the
     * full report for a site, from POST /api/plugin/report with
     * the stored license key. North's ruling on his acceptance
     * walk (2026-11-17): a paying customer receives the full
     * report inside the plugin; the plugin is all they have, so
     * no account or dashboard is involved. Never throws.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 messages and category names translatable.
     */
    public static function run_full_report($url, $key, $site) {
        if (!self::is_plausible_url($url)) {
            // The same local input_error the free check fires.
            return self::full_model_from_response(400, '{"error":"invalid_url"}');
        }
        $response = wp_remote_post(self::base_url() . '/api/plugin/report', array(
            'timeout'    => self::TIMEOUT,
            'headers'    => array('Content-Type' => 'application/json', 'Accept' => 'application/json'),
            'body'       => wp_json_encode(array('key' => (string) $key, 'site' => (string) $site, 'url' => (string) $url)),
            'user-agent' => 'Seraverra-WordPress-Plugin/' . (defined('SERAVERRA_PLUGIN_VERSION') ? SERAVERRA_PLUGIN_VERSION : '0.1.0'),
        ));
        if (is_wp_error($response)) {
            $model = self::full_model_from_response(0, null);
            $model['message'] = sprintf(
                /* translators: %s: the connection error. */
                __('The check could not reach the Seraverra service: %s', 'seraverra-ai-geo-readiness'),
                $response->get_error_message()
            );
            return $model;
        }
        return self::full_model_from_response((int) wp_remote_retrieve_response_code($response), wp_remote_retrieve_body($response));
    }

    /**
     * Map a full-report HTTP result onto the render model. Pure:
     * no I/O, so the suite exercises it directly. States mirror
     * the free check's, plus 'license' — the server judged the
     * stored key not active, and the caller corrects the stored
     * license state from the answer.
     *
     * Changed: 2026-11-30 created.
     * Changed: 2026-12-20 messages and category names translatable.
     */
    public static function full_model_from_response($status, $body) {
        $model = array(
            'state' => 'unavailable', 'full' => true, 'url' => '', 'grade' => null, 'score' => null,
            'categories' => array(), 'findings' => array(), 'passed' => array(),
            'checks_total' => 0, 'checks_passed' => 0, 'recommendation' => null,
            'message' => null, 'error' => null, 'license_state' => null,
        );
        $data = is_string($body) ? json_decode($body, true) : null;

        if ($status === 200 && is_array($data) && isset($data['report']) && is_array($data['report'])) {
            $r = $data['report'];
            $model['state'] = 'ok';
            $model['url'] = isset($r['url']) ? (string) $r['url'] : '';
            $model['grade'] = isset($r['grade']) ? (string) $r['grade'] : null;
            $model['score'] = isset($r['score']) ? (int) $r['score'] : null;
            if (isset($r['categories']) && is_array($r['categories'])) {
                foreach ($r['categories'] as $c) {
                    if (!isset($c['category'])) { continue; }
                    $model['categories'][] = array(
                        'category'    => (string) $c['category'],
                        'label'       => self::category_label($c['category']),
                        'grade'       => isset($c['grade']) ? (string) $c['grade'] : '',
                        'score'       => isset($c['score']) ? (int) $c['score'] : null,
                        'not_checked' => !empty($c['not_checked']) ? (string) $c['not_checked'] : null,
                    );
                }
            }
            if (isset($r['findings']) && is_array($r['findings'])) {
                foreach ($r['findings'] as $f) {
                    if (!isset($f['title'])) { continue; }
                    $model['findings'][] = array(
                        'title'    => (string) $f['title'],
                        'why'      => isset($f['why']) ? (string) $f['why'] : '',
                        'fix'      => isset($f['fix']) ? (string) $f['fix'] : '',
                        'impact'   => isset($f['impact']) ? (string) $f['impact'] : '',
                        'category' => isset($f['category']) ? (string) $f['category'] : '',
                    );
                }
            }
            if (isset($r['passed']) && is_array($r['passed'])) {
                foreach ($r['passed'] as $p) {
                    if (!isset($p['label'])) { continue; }
                    $model['passed'][] = array(
                        'label'    => (string) $p['label'],
                        'category' => isset($p['category']) ? (string) $p['category'] : '',
                    );
                }
            }
            $model['checks_total'] = isset($r['checks_total']) ? (int) $r['checks_total'] : 0;
            $model['checks_passed'] = isset($r['checks_passed']) ? (int) $r['checks_passed'] : 0;
            $model['recommendation'] = !empty($r['recommendation']) ? (string) $r['recommendation'] : null;
            return $model;
        }

        $error = (is_array($data) && isset($data['error'])) ? (string) $data['error'] : null;
        $message = (is_array($data) && isset($data['message'])) ? (string) $data['message'] : null;
        if ($message === null && is_array($data) && isset($data['reason'])) { $message = (string) $data['reason']; }
        $model['error'] = $error;
        $model['message'] = $message;

        if ($error === 'license_not_active') {
            $model['state'] = 'license';
            $model['license_state'] = (is_array($data) && isset($data['state'])) ? (string) $data['state'] : 'invalid';
        } elseif ($error === 'license_unavailable') {
            $model['state'] = 'unavailable';
            if ($model['message'] === null) { $model['message'] = __('License validation is not available right now. Please try again later.', 'seraverra-ai-geo-readiness'); }
        } elseif ($error === 'fetch_blocked') {
            $model['state'] = 'blocked';
        } elseif ($error === 'rate_limited' || $status === 429) {
            $model['state'] = 'retry_tomorrow';
            if ($model['message'] === null) { $model['message'] = __('The daily full-report limit for this license has been reached. Please try again tomorrow.', 'seraverra-ai-geo-readiness'); }
        } elseif ($error === 'invalid_url' || $error === 'fetch_failed' || $error === 'site_unreachable' || $status === 400) {
            $model['state'] = 'input_error';
            if ($model['message'] === null) {
                $model['message'] = $error === 'invalid_url'
                    ? __('That does not look like a valid website address. Check it and try again.', 'seraverra-ai-geo-readiness')
                    : __('Could not load that site. Check the URL and try again.', 'seraverra-ai-geo-readiness');
            }
        } else {
            $model['state'] = 'unavailable';
            if ($model['message'] === null) { $model['message'] = __('The check service is unavailable right now. Please try again later.', 'seraverra-ai-geo-readiness'); }
        }
        return $model;
    }
}
