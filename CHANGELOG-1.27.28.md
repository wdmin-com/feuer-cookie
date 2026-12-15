# Feuer-Cookie 1.27.28 — Live Traffic & reliability

## Live Traffic (new)
- New admin-only menu **Live Traffic** with an AJAX snapshot refreshed every 15 seconds.
- Active consented sessions (events from past 120 seconds), current page, first-touch traffic source, page views, active seconds and last activity.
- Per-session navigation timeline: pages visited, active time reports, internal page link clicks and external link **hostnames**. Only sanitized, public paths and hosts are retained.
- Client heartbeat after page-view success and while the visible page has had recent interaction.
- Link click overview in Statistik and Analyse, limited to 5,000 events for query cost control.

## Data and privacy
- Live features only after explicit opt-in for **Feuer-Cookie Statistik**.
- No new fingerprinting, no IP for live events, no form values, no raw URLs or query strings.
- Click details retained for no longer than 14 days, heartbeat events for 1 day, provided WP-Cron cleanup executes.
- Session cookie expires after 30 minutes of inactivity, extended only when a real consented live event occurs.
- Updated consent service description to mention click tracking and active time.

## Fixes
- Reject cross-site consent mutation AJAX attempts and require custom header (also added to the admin consent-reset call).
- Apply the public, published-path validator to detailed page views and engagement requests.
- Fix explicit UTM medium precedence (`google + social`, `google + referral`).
- Fix landing-page report to use the first event in the session, then filter that first event by period.
- Atomic daily session uniqueness using `session_days`, atomic anonymous request budgets using `rate_buckets`.
- Valid IPv6 /48 masking with `inet_pton` / `inet_ntop`.
- GSC query/page pagination via small scheduled chunks (up to 5,000 rows per dimension, clearly marked if truncated).
- Recognize Google InspectionTool / AdsBot / MediaPartners distinctly, without pretending that User-Agent is verification.
- Accept public archive routes when PHP handles a known archive request from a robot.
- Stabilize page scroll during consent modal (save/restore scroll position; remove forced root height).

## Known limitations
- JavaScript tracking and cookie consent must be tested on the production WordPress/MySQL/caching setup.
- Full-page cache/CDN can serve bots without executing WordPress; use server access logs for comprehensive bot coverage.
- Arbitrary third-party scripts injected directly by unrelated themes or JS are not universally blocked by server-side WordPress filters.
- Full per-URL rendered-HTML SEO crawl still requires a separate bounded crawler.
- Detailed live sessions are only available after consent; estimates for non-consenting people are not made.
