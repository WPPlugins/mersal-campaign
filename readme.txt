=== Mersal Campaign ===
Contributors: mirrororganization
Tags: marketing, whatsapp, sms, email marketing, woocommerce
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.2
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Bulk WhatsApp, Telegram, SMS and email campaigns for WordPress and WooCommerce: audience filters, scheduling, A/B tests and throttled sending.

== Description ==

**Send WhatsApp, Telegram, SMS and email campaigns to your customers, straight from your WordPress dashboard.**

https://www.youtube.com/watch?v=j5ScfW70s9k

Mersal Campaign sends marketing messages to your site's users and WooCommerce customers. Pick an audience, write the message once with personal placeholders, and let the plugin send it at a safe pace, now or on a schedule.

**Works on its own, with no account:**

* **Email campaigns** through WordPress's own mail (`wp_mail()`), or through an SMTP server you enter on the *Sending methods* screen.
* **Audience filters:** user roles, chosen users, billing country, minimum number of orders or amount spent, "only users with a phone number", plus extra recipients you paste or import from a CSV file. The recipient count updates as you change the filters.
* **Personalised messages** with placeholders such as `{{name}}`, spintax (`{Hi|Hello}`) and message variants to vary each send.
* **Share a post or product:** attach a WordPress post or WooCommerce product, with its image and link, to the message.
* **Scheduling:** start time, repeat (daily, weekly, monthly or every few days), a daily send window and a daily limit.
* **Throttling:** a random pause between two messages (minimum and maximum seconds), so large lists go out gradually through WP-Cron.
* **A/B testing:** split the audience between two messages (and two email subjects) and compare the results.
* **Message checker:** live hints on length, links, capital letters, personalisation and call to action before you send.
* Test send, preview, duplicate, pause, re-run, approval before sending, an activity log and analytics.
* Arabic and English interface with light and dark modes.

**With a Mersal account** ([mersal.it](https://mersal.it)), the same campaigns can also go out by:

* **WhatsApp** — through the WhatsApp numbers linked to your Mersal account, spread across several numbers if you have more than one, with delivered / read status.
* **Telegram** — through your Telegram accounts or bots on Mersal.
* **SMS** — through the SMS senders on your Mersal account.
* **Email through Mersal** — through the email gateways on your account instead of the site's own mail.

= Video guides: connect your channels on Mersal =

Each short video shows how a channel is set up on your Mersal account, so the plugin can send campaigns through it.

* **WhatsApp:** link a number and send a campaign. [Watch the WhatsApp video](https://mersal.it/storage/video-library/wrmr8j1fffmtrjgfokdsgslnbucytq9m.mp4)
* **SMS:** send text messages through your own senders. [Watch the SMS video](https://mersal.it/storage/video-library/dlr9dk2n03bvtvra0um1vckhftptkkx3.mp4)
* **Email:** marketing email with your own sending domain. [Watch the Email video](https://mersal.it/storage/video-library/rgwppu8abobtiroeqesejpum2pdnt0a2.mp4)
* **Telegram:** send through a bot or a personal account. [Watch the Telegram video](https://mersal.it/storage/video-library/47ychde04ai330gsvlgty4r0hv7lmbny.mp4)

Messages sent through Mersal use the senders on your Mersal account and are billed by Mersal according to your plan. Mersal is a paid messaging service; see the plans on [mersal.it](https://mersal.it/apps#wordpress).

Please send marketing messages only to people who agreed to receive them, and follow the rules of WhatsApp, Telegram and your country's messaging laws.

== External services ==

The plugin connects to the services below. Nothing is sent to a service you have not set up or switched on.

= Mersal (mersal.it) =

Mersal Campaign is the WordPress connector of the Mersal messaging service, operated by Mersal. It talks to mersal.it only after you link your Mersal account from the plugin's dashboard ("Sign in with Mersal"):

* **Linking your account** — `/wordpress/sso` opens in your browser so you can sign in; `/api/wordpress/user/me` checks the sign-in token and returns your account, plan and API key.
* **Reading your senders** — `/api/wordpress/gateways` returns the WhatsApp numbers, Telegram accounts and bots, SMS senders and email gateways on your account (when you open the dashboard and hourly in the background).
* **Sending a campaign message** — `/api/whatsapp/send`, `/api/whatsapp/send-list`, `/api/telegram/send`, `/api/sms/send` and `/api/email/send` receive each recipient's phone number, Telegram id or email address and the campaign message (with its image or link, if any), only for campaigns that use that channel. `/api/whatsapp/status`, `/api/whatsapp/message-status` and `/api/whatsapp/list-status` report whether a WhatsApp message was delivered or read.
* **Account notifications** — `/api/wordpress/notifications` returns messages from Mersal about your account, shown in the dashboard bell.

Each request carries the token or API key of your linked account, your site address and the plugin version. Nothing is sent to mersal.it before an account is linked, and disconnecting stops all requests. Email campaigns sent through the site's own mail or your SMTP server never reach mersal.it.

* Terms of service: https://mersal.it/pages/terms-of-service/135
* Privacy policy: https://mersal.it/pages/privacy-policy/134

= Your SMTP server =

Only when you enter an SMTP host on the *Sending methods* screen: WordPress mail is then sent through that server, with the user name and password you entered. The server is yours to choose; its own terms and privacy policy apply.

== Installation ==

1. Install and activate **Mersal Campaign** from Plugins → Add New.
2. The setup wizard opens: choose your language, channels and sending pace.
3. Open **Mersal Plugins → Mersal Campaigns → New campaign**, pick the channel and audience, write the message and save. Campaigns run in the background through WP-Cron.
4. To send by WhatsApp, Telegram or SMS, open **Mersal Plugins → Mersal Campaigns → Mersal account** and sign in with your Mersal account.

For steady sending on a low-traffic site, trigger WP-Cron from a real server cron job, since WordPress only runs scheduled tasks when someone visits the site.

== Frequently Asked Questions ==

= Do I need a Mersal account? =

No, for email campaigns sent through WordPress mail or your own SMTP server. Yes, for WhatsApp, Telegram and SMS campaigns: those messages are sent through the senders on your Mersal account.

= Does it need WooCommerce? =

No. Without WooCommerce you can target WordPress users by role or by name and extra recipients you paste or import. With WooCommerce you can also filter by billing country, number of orders and amount spent, and share products.

= How fast are messages sent? =

As fast as you allow: each campaign waits a random time between the minimum and maximum pause you set, respects its daily send window and daily limit, and runs on a one-minute WP-Cron schedule.

= What happens to my data when I delete the plugin? =

Deleting the plugin from the Plugins screen removes its settings, campaigns, queue and log tables.

== Screenshots ==

1. Campaigns dashboard: live campaigns, messages sent, the queue and today's sends, with every campaign's reach and results.
2. All campaigns: channel, progress and status of each campaign, with edit, pause, re-run, duplicate and delete.
3. Choosing the audience: user roles, chosen customers, billing countries, minimum spend or orders, "only users with a phone number" and extra recipients from a CSV file.
4. Writing the message: placeholders, a live preview and the message checker's tips before you send.
5. Scheduling and throttling: start time, repeat, a random pause between messages, a daily limit and a daily send window.
6. A/B testing: two versions of the same campaign side by side, with the results of each.
7. Campaign analytics: recipients, sent, queued and failed messages.
8. Sending methods: switch WhatsApp, Telegram, SMS and email on or off, and choose the sender for each.
9. The whole dashboard also works in Arabic, right to left.

== Changelog ==

= 1.6.2 =
* First release on WordPress.org.
* Email campaigns work without a Mersal account, through WordPress mail or your own SMTP server.
* Web fonts and icons are bundled with the plugin; nothing loads from third-party font servers.
* Updates come from WordPress.org.
* With no language chosen yet, the screens follow the account's WordPress language.
