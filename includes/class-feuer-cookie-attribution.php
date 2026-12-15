<?php
/**
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 */
/**
 * Consent-based first-session attribution. No raw URLs, query strings or click IDs
 * are stored. Only strict, short campaign labels and public DNS hostnames survive.
 */
if (! defined('ABSPATH')) { exit; }

final class Feuer_Cookie_Attribution {

    public static function token($value, $maximum = 64) {
        if (! is_string($value) || strlen($value) > $maximum || '' === $value) { return ''; }
        $token = strtolower(trim($value));
        if (! preg_match('/^[a-z0-9][a-z0-9._-]*$/D', $token)) { return ''; }
        // Long numeric identifiers, UUIDs and hashes are not campaign labels.
        if (preg_match('/[0-9]{11,}|[a-f0-9]{24,}|[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-/i', $token)) { return ''; }
        return $token;
    }

    public static function hostname($input) {
        if (! is_string($input) || strlen($input) > 250) { return ''; }
        $host = strtolower(trim($input));
        if (str_contains($host, '://')) {
            $parsed = parse_url($host, PHP_URL_HOST);
            $host = is_string($parsed) ? $parsed : '';
        }
        $host = rtrim($host, '.');
        // No path, port, credentials, IP literals or local/intranet hosts.
        if ('' === $host || filter_var($host, FILTER_VALIDATE_IP) || strlen($host) > 191
            || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/D', $host)) {
            return '';
        }
        return $host;
    }

    private static function suffix($host, $domain) {
        return $host === $domain || str_ends_with($host, '.' . $domain);
    }

    private static function match_host($host, $domains) {
        foreach ($domains as $domain) {
            if (self::suffix($host, $domain)) { return true; }
        }
        return false;
    }

    public static function channel_label($channel) {
        $labels = array(
            'direct' => 'Direkt / unbekannt',
            'organic_search' => 'Organische Suche',
            'social' => 'Soziale Netzwerke',
            'email' => 'E-Mail / Newsletter',
            'paid' => 'Bezahlte Kampagnen',
            'referral' => 'Verweisende Websites',
            'campaign' => 'Andere Kampagnen',
        );
        return $labels[(string) $channel] ?? 'Nicht zugeordnet';
    }

    public static function classify($source_input, $medium_input, $campaign_input, $ref_host_input, $site_host_input) {
        $source = self::token($source_input, 64);
        $medium = self::token($medium_input, 48);
        $campaign = self::token($campaign_input, 96);
        $host = self::hostname($ref_host_input);
        $site = self::hostname($site_host_input);
        $site_base = str_starts_with($site, 'www.') ? substr($site, 4) : $site;
        if ($site_base && self::suffix($host, $site_base)) { $host = ''; }
        $network = '';
        $social = array(
            'Instagram' => array('instagram.com'),
            'Facebook' => array('facebook.com', 'fb.com', 'facebook.de'),
            'TikTok' => array('tiktok.com'),
            'YouTube' => array('youtube.com', 'youtu.be'),
            'LinkedIn' => array('linkedin.com'),
            'X / Twitter' => array('x.com', 'twitter.com', 't.co'),
            'Reddit' => array('reddit.com'),
            'Pinterest' => array('pinterest.com'),
            'WhatsApp' => array('whatsapp.com', 'wa.me'),
            'Telegram' => array('t.me', 'telegram.me'),
        );
        $search = array(
            'Google' => array('google.com', 'google.de', 'google.at', 'google.ch', 'google.fr', 'google.es', 'google.it', 'google.co.uk', 'google.nl', 'google.pl', 'google.ca', 'google.com.au', 'google.com.br'),
            'Bing' => array('bing.com'),
            'DuckDuckGo' => array('duckduckgo.com'),
            'Ecosia' => array('ecosia.org'),
            'Yahoo' => array('yahoo.com', 'yahoo.de'),
            'Yandex' => array('yandex.com', 'yandex.ru'),
            'Startpage' => array('startpage.com'),
            'Brave Search' => array('search.brave.com'),
        );
        $aliases = array(
            'ig' => 'Instagram', 'instagram' => 'Instagram', 'fb' => 'Facebook', 'facebook' => 'Facebook',
            'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'yt' => 'YouTube', 'linkedin' => 'LinkedIn',
            'twitter' => 'X / Twitter', 'x' => 'X / Twitter', 'reddit' => 'Reddit',
            'whatsapp' => 'WhatsApp', 'telegram' => 'Telegram',
            'google' => 'Google', 'bing' => 'Bing', 'duckduckgo' => 'DuckDuckGo', 'ecosia' => 'Ecosia',
            'yahoo' => 'Yahoo', 'newsletter' => 'Newsletter', 'email' => 'E-Mail', 'mail' => 'E-Mail',
        );
        if ($source && isset($aliases[$source])) { $network = $aliases[$source]; }
        if (! $source && $host) {
            foreach ($search + $social as $name => $domains) {
                if (self::match_host($host, $domains)) { $network = $name; break; }
            }
        }
        $is_search = isset($search[$network]);
        $is_social = isset($social[$network]);
        if (in_array($medium, array('cpc', 'ppc', 'paid', 'paid_social', 'paid-search', 'paid_search', 'cpm', 'display'), true)) {
            $channel = 'paid';
        } elseif (in_array($medium, array('email', 'e-mail', 'newsletter'), true) || in_array($network, array('Newsletter', 'E-Mail'), true)) {
            $channel = 'email';
        } elseif (in_array($medium, array('social', 'organic_social'), true)) {
            $channel = 'social';
        } elseif (in_array($medium, array('referral', 'referrer', 'partner'), true)) {
            $channel = 'referral';
        } elseif (in_array($medium, array('organic', 'organic_search', 'seo'), true)) {
            $channel = 'organic_search';
        } elseif ($medium) {
            // Any explicit unknown medium is a campaign, never silently organic.
            $channel = 'campaign';
        } elseif ($is_search) {
            $channel = 'organic_search';
        } elseif ($is_social) {
            $channel = 'social';
        } elseif ($source || $campaign) {
            $channel = 'campaign';
        } elseif ($host) {
            $channel = 'referral';
        } else {
            $channel = 'direct';
        }
        $final_source = $network ?: ($source ?: ($host ?: 'direct'));
        return array(
            'channel' => $channel,
            'source' => substr($final_source, 0, 100),
            'medium' => $medium,
            'campaign' => $campaign,
            'referrer_host' => $host,
        );
    }
}
