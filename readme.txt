=== Autopotamus Pro ===
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Pro add-on for Autopotamus. Early development: no features are active yet.

== Description ==

= External services =
Webhooks Pro sends data to the web addresses you add under Settings, API and Webhooks, and to no one else. Nothing is sent until you add an address and the module is on. Each request holds the event name, time and the details of the event (for a new lead: the lead number, page, keyword and campaign tags, plus email and name when the person gave consent). The service that receives it is the one you chose; its own privacy terms apply.

Licence and updates (KeyLion): once you enter your Pro licence key on Settings, Pro License and press Activate, Autopotamus Pro sends the key, this site's address, the Pro version and the product number to the store you bought it from (1hotdesigns.com) to activate it, checks the same details once a day, and asks the same store whether a newer Pro version exists. Nothing is sent before you press Activate. No content, API keys or visitor data are sent. The store's own privacy terms apply.

AI Writer Pro, when you press Add images, asks the image source you chose in the free plugin (Pixabay, or OpenAI for AI images) for one image per draft, with the same keywords and key as the single Add image button in the free plugin. Nothing is sent otherwise.

Autopotamus Pro is in early development. It adds optional modules to the free plugin (Advert Rotation, Autopilot, AI Writer, Smart Placement, Webhooks), each off until you switch it on. The only external calls are the ones described above, and only when you turn them on.

== Changelog ==

= 0.0.5 =
* Autopilot Pro: corrected the Hands-off help text. Approving does not publish; the free plugin's Autopilot can publish if you switch that on.
* Thai translation of the Pro add-on ships with it, including the module names and descriptions.

= 0.0.4 =
* License: the Pro modules now need an active licence. With no key, or an expired one, they pause; your content, settings and saved data are not touched. A key that was active keeps working if the store cannot be reached for a while.
* License: a warning notice on Autopotamus screens and the Plugins screen while no licence is active or it has expired, with a link to Settings, Pro License. Admins only, can be dismissed for 7 days, and sends nothing to the store.

= 0.0.3 =
* License note: while a licence is active, the Pro License screen no longer says nothing is sent to the store; it says the key is checked once a day and how to stop that.
* License: Pro can now be activated with a KeyLion licence key (Settings, Pro License) and receives updates from the store through the normal WordPress updater. The link stays off until the store product number is set. Pro features are still not locked in this pre-release.
* License: new Settings, Pro License screen shows the license state.

= 0.0.2 =
* AI Writer Pro module: Bulk and Schedule holds up to 500 keywords (50 requests a day, 20 filed per hourly check; each still needs your approval), and Approval Queue > Drafts gets a button that adds images to up to 10 AI drafts without one. Off until you turn it on in Settings, Modules. Image sources are the ones you set up; see External services.
* Autopilot Pro, Hands-off level: a draft that Autopilot just wrote (Balanced on) is marked approved when its Content Score reaches your minimum (50 to 100, default 80). It stays a draft and is never published. Off by default.
* Autopilot Pro module: holiday mode (hold Autopilot and, if you choose, the weekly email between two dates) and a review schedule (every week, every second week, or the first week of the month). Off until you turn it on in Settings, Modules. It only holds runs; it never starts, writes, approves or publishes anything.
* Advert Rotation Pro module: per-advert date window, daily view cap and search-intent rule, and an option to never repeat an advert on one page. Switched off until you turn it on in Settings, Modules.
* Webhooks Pro (module, off until you switch it on and add an address): send signed webhooks when a lead is added or a placement winner is used. Each request carries an HMAC-SHA256 signature, failed deliveries are retried up to four times, and a delivery log shows the result. Lead details (email, name) are sent only for leads that gave consent.
* Smart Placement Pro (module, off until you switch it on): run any number of placement tests at once, optionally let Pro use a clear winner by itself once a day (off by default), and see a history of positions that won.
* Foundation: Pro checks that the free plugin is active and new enough (0.0.5 or newer) before it runs, and says why in an admin notice if not.
* Modules: Pro modules register with the free plugin's module list and stay off until you switch them on in Settings, Modules.

= 0.0.1 =
* Initial scaffold: add-on header and development environment.
* Skins: the add-on now registers the skin packs in its own skins folder with the free plugin. No skins are included yet.

== Upgrade Notice ==

= 0.0.5 =
Thai translation and a clearer Autopilot help text. No settings change.

= 0.0.4 =
The Pro modules now need an active KeyLion licence. After updating, enter your key on Settings, Pro License. Your content and settings are not changed.

= 0.0.3 =
Pro can now be activated with a KeyLion licence key (Settings, Pro License) and updated from the store. Nothing is locked yet and nothing is sent until you press Activate.

= 0.0.2 =
Adds the Pro foundation. Needs Autopotamus 0.0.5 or newer.

= 0.0.1 =
Initial development version.
