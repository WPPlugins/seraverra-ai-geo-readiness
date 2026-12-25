=== SeraVerra AI GEO Readiness ===
Contributors: kuangzhang
Tags: ai, ai-search, audit, robots.txt, seo
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Audit your site for AI search and get a prioritized fix list.

== Description ==

Your customers are asking ChatGPT, Claude, and Perplexity instead of a search box. Those AI assistants can only cite what their crawlers are allowed to read. If your robots.txt turns GPTBot away, or your firewall refuses the visit, your business is invisible to the answer, and no amount of content fixes a closed door.

SeraVerra's free check gives your site an AI readiness verdict from inside wp-admin. It is the same SeraVerra service that scored 10,369 websites for AI readability, and it looks at your site the way AI crawlers do, starting with crawler access: whether the ten crawlers that matter (GPTBot, ClaudeBot, PerplexityBot, and the rest we watch) are allowed in at all, whether an llms.txt summary exists, and the basic signals an answer engine reads first. You get an overall grade, the crawler access grade, your top finding with the fix for it, and the list of what else a full report explains. No account and no API key are needed for the free check.

The same page reads your own install locally, fetching nothing: the crawler rules your robots.txt actually carries, whether an llms.txt stands and how large it is, and your sitemap hygiene — which sitemap your site serves, whether your robots.txt names it, and which published pages it leaves out, with the reason where WordPress can tell.

Built for the owner whose customers now ask an assistant first, and for the agencies and freelancers who look after their sites: run it on a client site and the grade starts the conversation.

The Free Tools tab then fixes the two files AI assistants read first, free:

* A robots.txt that welcomes the major AI crawlers by name, merged with the rules you already have, never replacing them.
* An llms.txt generated from your own published pages and posts, with nothing to type and nothing fetched from anywhere else.

The plugin serves both files itself. Turn on Auto-fix once and it keeps them current as your content changes, watches for a change that newly blocks a crawler or drops your llms.txt, and tells you what it did once a month. It never starts serving on its own: nothing is served until you apply the files yourself. If Yoast SEO, All in One SEO, or Rank Math already serves your llms.txt, this plugin stands down and says so instead of competing for the same address.

Full, inside the plugin: with a license, Run check returns the full SeraVerra report on the same page. Every finding with its explanation and its fix, your category scores, and the checks that already pass. No dashboard to log into and no SeraVerra account to manage.

One honest limit, stated the way we state it everywhere: we measure whether AI can read your site, not whether it recommends you. Reading is the door. This plugin opens it and keeps it open.

Install it, run the check, and read your grade. The check takes about a minute. The free check sends only the address you enter; a licensed full report also sends this site's home address and your license key (see External services below).

== External services ==

This plugin connects to the SeraVerra scan service at api.seraverra.com, provided by SeraVerra. The service performs the AI readiness check and the full report; the plugin cannot produce them locally.

What is sent, and when:

* The free check sends the address you enter, and nothing else, when you run the crawler-access check.
* License validation sends your license key and this site's address when you activate a key.
* A full report with an active license sends the address you enter, this site's home address, and your license key when you run the check.
* If a license turns out not to be active when a full report is requested, the plugin marks the key invalid and then sends a separate free-check request containing only the website address you entered.

Nothing is sent until you run a check or activate a key. The local reads on the Free Scan tab and everything on the Free Tools tab fetch nothing and send nothing.

SeraVerra's terms of service: https://seraverra.com/terms-of-service
SeraVerra's privacy policy: https://seraverra.com/privacy

== Installation ==

1. Upload the plugin folder to /wp-content/plugins/ (or install the zip via Plugins, Add New, Upload).
2. Activate it.
3. Open "AI Readiness" in the admin menu and run the check.

== Frequently Asked Questions ==

= Is the check really free? What does Full add? =

The check, the robots.txt and llms.txt tools, and the monthly upkeep are free, with no account. Full adds the complete report behind the check: every finding explained with its fix, category scores, and the passed checks, delivered inside the plugin when you run the check with a license.

= How do I check if AI crawlers can read my site? =

Run the free check on the AI Readiness page. It reads your site the way the crawlers do and grades your crawler access, naming the top thing to fix and how to fix it.

= Why is ChatGPT not citing my website? =

The most common reason is the simplest: its crawler could not read the site. A robots.txt rule, a missing llms.txt, or a firewall that refuses automated visits all close the door before your content is ever considered. The check shows which door is closed on your site.

= Is GPTBot blocked by my robots.txt? =

The check answers exactly that, for GPTBot and the other nine crawlers we watch, from your own site's rules. The Free Tools tab also reads your install's robots.txt locally and names any crawler it blocks from the whole site.

= Does my WordPress site need llms.txt? =

An llms.txt is a short summary of your site, written for AI assistants: what you are, where you are, and links to the pages that matter. It cannot allow or block anything (robots.txt does that), and Google has said it does not use the file. We generate it because the assistants that do read it understand a site faster with one, and because generating it costs you nothing here. Crawler access is the part that decides whether you are read at all.

= What is AI readiness for a website? =

Whether an AI assistant can find, enter, and read your site well enough to cite it. It starts with crawler access (robots.txt), continues with the summary file (llms.txt), and rests on the same basic signals a careful reader checks first. This plugin measures the first two and the basics, and fixes the files for you.

= What does the plugin send, and when? =

Nothing is sent until you run a check or activate a license key. The three flows send different things:

* The free check sends only the website address you enter, when you run it.
* License activation sends your license key and this site's address, when you activate a key.
* A full report, with an active license, sends the website address you enter, this site's home address, and your license key, when you run the check.
* If a license turns out not to be active when a full report is requested, the plugin marks the key invalid and then sends a separate free-check request containing only the website address you entered.

The Free Tools and the local reads work entirely inside your own install and fetch nothing. Nothing about your visitors is ever sent.

= Why did the check say my site refuses automated visits? =

Your site (or its firewall) answered our reader with a block. AI assistants read sites the same way, so the same block can keep your business out of AI answers. The full report shows exactly which crawlers get in.

= Why "try again tomorrow"? =

The free check has a daily limit per network address. That limit is about the free service, not about your site.

= What happens when I activate a license key? =

The key you enter and this site's address are sent to SeraVerra to validate the key. Nothing else is sent. The key is stored on your site only if it activates.

== Screenshots ==

1. The Free Scan tab: run the AI readiness check and read your grades, your top finding, and your own site's local read.
2. The Free Tools tab: generate and serve your robots.txt and llms.txt, set Auto-fix, and read the monthly upkeep report.

== Changelog ==

= 0.3.3 =
* Directory review cure: the Get Full purchase link no longer carries this site's address — it goes to seraverra.com plain. A license key still binds to this site when you activate it, which the External services section above discloses.

= 0.3.2 =
* Text domain matches the plugin's directory slug, admin output is escaped where it is printed, the home root is resolved the same way in scheduled upkeep as on the admin page, and the plugin's own sitemap line follows WordPress's sitemap address. Tested with WordPress 7.2.

= 0.3.1 =
* Readme corrected before first upload: the FAQ states exactly what each of the three flows sends and when; lead line and tags set as directed.
* Directory automated-check cures: output escaping throughout the admin screens, wp_parse_url and wp_strip_all_tags in place of the PHP forms, Tested up to 7.2, and the text domain aligned to the plugin slug.
* Directory review cures: the local read resolves the site's home root and its sitemap the way WordPress does; the scan form and this readme now state exactly what the free check and a licensed full report each send; and the External services section above documents the SeraVerra service this plugin connects to.

= 0.3.0 =
* Deference: when Yoast SEO, All in One SEO or Rank Math already serves your llms.txt, this plugin stands down instead of competing for the same address, and says so on the Free Tools tab.
* The generated robots.txt now names SeraVerra's own scanner with its own Allow group, first in the AI crawlers list.
* Sitemap hygiene, checked locally on the Free Scan tab: which sitemap your site serves, whether your robots.txt names it, and which published pages it leaves out, with the reason where WordPress can tell.
* Monthly upkeep, free: the plugin watches your own robots.txt and llms.txt for changes that newly block an AI crawler or drop the llms file, keeps an applied pair current once a month under your Auto-fix setting, and reports what it did on the Free Tools tab. It never starts serving on its own.
* Full, in the plugin: with an active license, Run check returns the full report right here, every finding with its explanation and fix, the checks that passed, and your category scores. No dashboard or SeraVerra account needed.

= 0.2.3 =
* Auto-fix is free: the Free Tools tab's Auto-fix toggle stands on your click alone. Keeping your AI files up to date is work the plugin does on your own site, no license needed. Full still unlocks the full findings.

= 0.2.2 =
* Full activation: a license key bought for this site validates from the Free Tools tab and unlocks the full findings.

= 0.2.0 =
* Free Tools tab: generate robots.txt and llms.txt from your own site and serve both from the plugin, merged with the rules you already have.

= 0.1.0 =
* First release: free crawler-access check in wp-admin.
