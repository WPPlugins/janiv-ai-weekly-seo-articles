=== Janiv AI – Weekly SEO Articles ===
Contributors: weeklyarticles
Tags: seo, blog, content, auto publish, multilingual
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Weekly AI articles optimized for SEO and GEO, published on your blog after you approve them. Connect with one API key.

== Description ==

[Weekly Articles](https://www.weekly-articles.com/) writes an SEO and GEO optimized blog article for your business every week, in Hebrew, English, Russian or Arabic. You approve it by email, and this plugin publishes it on your WordPress site.

**What the plugin does**

* Connects your site to your Weekly Articles account with a single API key. No application passwords, no technical setup.
* Shows your articles and where each one stands: waiting for your approval (with a button to review it), being revised, published or skipped.
* A **Results** page: how each article does on Google (appearances, clicks, average position and top searches, from your Google Search Console) and, if you turn it on, how many visits each article gets from search engines, AI assistants like ChatGPT and Perplexity, and social networks.
* Publishes each article you approve, with its featured image, excerpt, slug and category.
* Fills the SEO title, meta description and focus keyword for **Yoast SEO** and **Rank Math**.
* Keeps the article's FAQ structured data (JSON-LD), so search engines and AI answer engines can read it.
* Never publishes the same article twice.
* Optional auto-publish: choose to have each article published by itself 6, 12, 24 or 48 hours after it is sent to you, unless you approve, ask for changes or skip it first.
* Lets you choose the article language (Hebrew, English, Russian or Arabic), the category and author, or save articles as drafts for a final look.
* Works with **Polylang** and **WPML**: each article is assigned to its language automatically.
* Shows your account status, which the service checks before it sends an article.

**Who it is for**

Small businesses with a WordPress site and a Weekly Articles subscription. The plugin does nothing on its own: articles come from the Weekly Articles service. Without an account, you can get a free sample article at [weekly-articles.com](https://www.weekly-articles.com/).

The plugin interface is available in Hebrew and English.

== Installation ==

1. In WordPress, go to **Plugins → Add New**, search for **Weekly Articles**, then click **Install Now** and **Activate**.
2. The **Weekly Articles** screen opens. Paste the API key from your connection page (it starts with `wa_`) and click **Connect my site**.
3. That's it. Articles you approve by email will appear on your blog.

Your API key is on your personal connection page, linked from the welcome email.

== Frequently Asked Questions ==

= Do I need an application password? =

No. The plugin replaces it. You only paste your API key once.

= Where do I find my API key? =

On your personal connection page at weekly-articles.com, which is linked from your welcome email. The key starts with `wa_`.

= What happens if my subscription ends? =

Nothing is removed from your site, and the plugin keeps working. Articles already published stay. The Weekly Articles service simply stops writing and sending new articles until the subscription is active again.

= The plugin says weekly-articles.com can't reach my site. What now? =

Some security plugins and firewalls block the WordPress REST API. Allow requests to `/wp-json/weekly-articles/` and click **Test connection**. If you're stuck, write to info@weekly-articles.com.

= Can I review articles before they go live on the site? =

Yes. By default every article waits for your approval by email. You can also turn on **Save as draft** to publish them yourself from WordPress.

= Can articles be published without my approval? =

Only if you choose it. Under **Publish automatically** pick 6, 12, 24 or 48 hours: if you don't approve, ask for changes or skip an article within that time, it is published by itself. Your first article always waits for your approval, and so does a revised article.

= Which languages can articles be written in? =

Hebrew, English, Russian and Arabic. Choose the language in the plugin's settings or on your connection page, and change it whenever you like. On sites with Polylang or WPML, each article is assigned to its language, provided that language is set up on the site.

= How do I see if the articles help my site? =

Open **Weekly Articles → Results**. Connect your Google Search Console once (add our read-only user, the page shows the steps) to see appearances, clicks and position on Google for every article. You can also turn on visit counting to see how many visits come from search engines and from AI assistants.

= Which SEO plugins are supported? =

Yoast SEO and Rank Math. Without either, the article is still published normally.

== External services ==

This plugin connects to the **Weekly Articles** service (weekly-articles.com), which writes and delivers the articles. It is required for the plugin to work.

* **When you connect:** your API key, your site's address, the address of the plugin's REST endpoint and the plugin version are sent to `https://api.weekly-articles.com/api/plugin`. The service then calls your site's endpoint once to confirm it can publish there.
* **Once a day, and when you click "Check subscription":** your API key, the site's connection secret and the plugin version are sent to show your account status.
* **When you open the plugin's screen (at most every few minutes) or click Refresh:** your API key and the site's connection secret are sent to list your recent articles and their status.
* **When you open the Results page (at most once an hour) or click Refresh:** your API key and the site's connection secret are sent to get the Search Console numbers of your articles. When you click "I added it, check now", the same are sent to ask the service to check access. Search Console data is read by Weekly Articles only if you add its Google account to your Search Console property yourself, with read-only ("Restricted") permission.
* **When you change the auto-publish setting:** your API key, the site's connection secret and the chosen number of hours are sent.
* **When you change the article language:** your API key, the site's connection secret and the chosen language are sent.
* **When you disconnect or delete the plugin:** your API key and connection secret are sent so the service stops publishing to the site.
* **When something goes wrong, and when you deactivate or delete the plugin:** your API key, the site's connection secret, the plugin, WordPress and PHP versions and a short description of the problem (for example "the featured image could not be downloaded") are sent so Weekly Articles support can see it and help. At most 30 reports an hour. No visitor data and no passwords are sent. The same problems are kept in the plugin's error log on your site, which you can download or clear.
* **When an article is published:** the featured image is downloaded from the image address the service provides.

Visit counting is off until you turn it on. When it is on, a small script on article pages tells your own site where the visit came from (for example Google or ChatGPT); only daily totals per article are stored, on your site. No cookies are used, and no data about your visitors is sent to Weekly Articles or anyone else. The service is provided by Weekly Articles: [Terms of use](https://www.weekly-articles.com/terms), [Privacy policy](https://www.weekly-articles.com/privacy).

== Screenshots ==

1. Connect your site with one API key.
2. Connected: subscription status, your articles and where each one stands, and publishing settings.
3. On a phone.

== Changelog ==

= 1.1.1 =
* The plugin publishes whatever the Weekly Articles service sends; account checks happen on the service side only.
* Removed the auto-update switch from the settings. Use the Plugins screen of WordPress to turn auto-updates on or off.

= 1.1.0 =
* Results page: Google Search Console numbers for each article (impressions, clicks, position, top searches), and optional visit counting by source.
* Publish automatically: choose 6, 12, 24 or 48 hours, or always wait for your approval.
* Error log: connection and publishing problems are recorded, can be downloaded as a .txt file, and are reported to support.
* When the plugin is turned off, approved articles are emailed to you instead of failing; when it is turned on again, the connection is tested automatically.
* Security: the connection test only reaches public HTTPS addresses.

= 1.0.0 =
* First release: API key connection, a list of your articles and their status (waiting for approval, published...), articles in Hebrew, English, Russian or Arabic, Polylang and WPML support.

== Upgrade Notice ==

= 1.1.1 =
Smaller and simpler: no local account checks, no auto-update switch.

= 1.1.0 =
Results from Google Search Console, auto-publish, and an error log for support.

= 1.0.0 =
First release.
