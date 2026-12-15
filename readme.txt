=== Kwazi ===
Contributors: boyddriesen
Tags: crm, booking, appointments, forms, contacts
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.16
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Contacts, forms and online booking for small businesses, on your own website. Your data also works through an open API and AI assistants.

== Description ==

Kwazi is a free CRM for WordPress for small businesses: a salon, a practice, a coach, a garage, a consultancy. Visitors book online and fill in your forms; Kwazi keeps one tidy list of everyone, with what they asked, booked and agreed to.

Your data stays on your own website. Kwazi sends nothing anywhere unless you connect something yourself.

= Contacts and organizations =

* One list of people and the companies they belong to, without doubles: the same email address is the same person.
* A timeline per contact: notes, form submissions, appointments, changes and permissions.
* Statuses, tags, owners, your own fields, search and filters, export to CSV, import from CSV (Excel, Google Sheets).
* Merge doubles, move to the trash and restore for 30 days.

= Forms =

* A form builder with ready-made forms (contact, quote request, callback, newsletter), your own fields and consent checkboxes.
* Answers go straight into your contacts, with an email to whoever you choose.
* Marketing permission the right way: the visitor confirms by email first, and can unsubscribe with one click.
* Spam filtering without puzzles for your visitors.
* Put a form on any page with a block, a shortcode or one click.

= Online booking =

* Services with duration, price, location and free time before or after; working hours, time off and closed days per team member.
* A booking calendar on your website (block or shortcode) or on a separate booking page with your logo.
* Confirmation, reminder, cancel and move emails; you choose whether bookings are confirmed right away or approved first.
* A calendar for the team, by day and week.

= A portal for your team =

* Team members use Kwazi on their phone or computer, without the rest of WordPress, optionally on its own address.
* Roles: choose what each role may do, and whether people see all contacts or only their own.

= Open API, webhooks and AI assistants =

* Contacts, organizations, appointments, forms, submissions, webhooks and imports are available through the Kwazi REST API (with Kwazi API keys) and as Abilities for AI assistants through the MCP Adapter.
* Team accounts, roles, API access, apps and security settings are managed by a person in Kwazi itself; an AI assistant explains the steps.
* Signed webhooks for new contacts, form submissions, bookings and marketing consent, with retries and a delivery log.
* An audit log of every export, setting and every action of a connected app or AI assistant.
* Works with Zapier and Make; Integrations → Connect apps shows ideas for 50+ apps.

= Help in the plugin =

Help & support has step-by-step help articles with screenshots for importing contacts, making forms, shortcodes, online booking, team members, exports and connecting other apps.

== Installation ==

1. Install Kwazi from Plugins → Add New, or upload the zip, and activate it.
2. The setup guide opens: your business details, whether you take bookings, and your first form. It takes a few minutes and you can skip it.
3. Put a form or the booking calendar on a page from Kwazi → Forms or Kwazi → Services & team → Website.

Kwazi needs WordPress 6.9 or newer and PHP 8.1 or newer.

== Frequently Asked Questions ==

= Is Kwazi really free? =

Yes. The CRM, forms, online booking, portal, API and webhooks are free. Extra add-ons for specific sectors may come later.

= Where is my data stored? =

In your own WordPress database, in tables of Kwazi. Nothing goes to Kwazi or anyone else unless you connect it (see External services).

= Can I import my existing contacts? =

Yes: Contacts → Import CSV. Kwazi matches the columns, never makes doubles of the same email address, and lists the rows it could not read.

= Someone asks to see or delete their data. What do I do? =

Use the privacy tools of WordPress (Tools → Export Personal Data / Erase Personal Data). They include everything Kwazi keeps about that email address.

= Does it work with my theme or page builder? =

Forms and the booking calendar are blocks and shortcodes (`[kwazi_form id="…"]`, `[kwazi_booking]`), so they work in the block editor and in page builders. Their colours and fonts can be matched to your website.

= Can my team use it without seeing WordPress? =

Yes. Team members log in to the portal, which shows only Kwazi. You choose per role what they may do and see.

= Does Kwazi create WordPress users? =

Only for team members you invite, and only when you may create users in WordPress yourself: Kwazi creates their WordPress user with the Kwazi role you chose, as the Users screen would, and they choose their own password through the link in the invitation. Giving a role, removing someone or changing a name also follows your own WordPress rights for that user. Contacts and visitors stay contacts in Kwazi.

= Does Kwazi show "Powered by Kwazi"? =

Only when you turn it on in Settings → Portal; it is off by default. It is then a small line under the booking calendar, on the booking page, on the portal login and in emails to clients.

= Does Kwazi take payments? =

No. Prices of services are shown; payment happens as you do it today.

= How do I report a security issue? =

Please email security@kwazi.eu instead of posting in the forum. We answer within a few working days.

== External services ==

Kwazi works without any external service. These are the only cases where it connects to another server:

* **Webhooks you set up.** When you add a webhook (Integrations → Webhooks, or through Zapier), Kwazi sends the events you chose (for example a new contact or booking, with that record's details) to the address you entered, signed with a secret. Only to https addresses on the public internet. You decide which service receives them; their terms and privacy policy apply.
* **Your own portal address.** When you give the team portal its own address (Settings → Portal), Kwazi checks once that this address points to your website, with a request to that address.
* **What you choose to share with Kwazi (off).** Four things, each only with your yes, sent to Kwazi's own service at https://kwazi.eu/wp-json/kwazi-hub (run by Kwazi, the maker of this plugin):
    * **Anonymous usage statistics** (setup wizard and Settings → Privacy & data): once a week, a random install id, the versions of Kwazi, WordPress, PHP and the database, the language, multisite yes or no, which Kwazi apps are on, counts in ranges (for example "10-100 contacts") and which features are used. Never addresses, names, emails or content. Settings → Privacy & data shows exactly what is sent. Switching it off sends one request to delete everything of that install id.
    * **Keep me posted about Kwazi:** the company, website, name, email, sector and team size you fill in. Kwazi first emails you to confirm before sending news; switching it off withdraws that.
    * **A question to Kwazi support** (Help & support): your question, the reply address you enter and, if you tick it, the versions and apps above. You get a ticket number; the answer comes by email.
    * **Why you deactivate** (a question on the Plugins screen, only when you answer it): the reason, your text and the versions of Kwazi, WordPress and PHP. No install id and no address.
* **How those four are sent.** Requests carry no cookies and nothing that points to your website apart from what you fill in yourself (not even the usual WordPress user agent). Kwazi's terms: https://kwazi.eu/terms/ · privacy policy: https://kwazi.eu/privacy/
* **Google Calendar link after a booking.** The confirmation in the booking widget offers a "Google Calendar" link with the title and time of the appointment. Only when your visitor clicks it does their browser open Google Calendar with those details; Kwazi itself sends nothing to Google. Google's terms (https://policies.google.com/terms) and privacy policy (https://policies.google.com/privacy) apply.

Links to Zapier and other apps in Integrations → Connect apps, to help pages of other services (such as Zoom, Google Meet and Microsoft Teams) and to the Kwazi help pages are plain links; nothing is loaded from them.

== Privacy ==

Kwazi stores the personal data that you and your visitors enter: contacts (name, email, phone and your own fields), form submissions, appointments, marketing permissions with the confirmation, a timeline and an audit log. IP addresses are stored only as a coded value that can't be read back (for spam and rate limits). Where contacts come from (Settings → General, when you switch it on): only after the visitor accepts cookies, a first-party cookie (kwazi_attr, 90 days) keeps the source, campaign and landing page of their first and last visit, and a form or booking stores that with the contact; consent comes from your cookie plugin (found automatically: plugins with the WP Consent API, Complianz, CookieYes, Cookiebot, Borlabs Cookie, or banners with Google Consent Mode v2 or IAB TCF v2, such as Real Cookie Banner with one of those turned on), Google Tag Manager or your own code. Kwazi adds a suggested text to Settings → Privacy → Policy Guide that you can copy into your privacy policy. The privacy tools of WordPress export and erase everything Kwazi keeps about an email address.

== Screenshots ==

1. Contacts: one list of everyone, with filters and export.
2. A contact with its timeline, appointments and permissions.
3. The form builder with ready-made forms and your own fields.
4. The booking calendar on your website.
5. The calendar for your team.
6. Services, working hours and the team.
7. Integrations: connect apps through Zapier, webhooks and AI assistants.
8. Help & support: step-by-step help articles with screenshots.

== Source code ==

The admin app in build/ is compiled from the source in assets/src/admin with @wordpress/scripts (`npm install && npm run build`). The scripts in assets/public are not compiled.

== Changelog ==

= 1.0.16 =
* Changed: Kwazi has its own API keys. Make one under Integrations → API & keys (“+ New API key”); it is shown once and Kwazi keeps only a hash of it. A key opens Kwazi's own routes, with the Kwazi rights of the person who made it, and never the rest of WordPress: it can't manage users, plugins or settings. Send it as `Authorization: Bearer kwz_…` (or `X-Kwazi-Key`). New routes `GET`/`POST /kwazi/v1/api-keys` and `DELETE /kwazi/v1/api-keys/{id}`; making a key is only possible in Kwazi itself.
* Changed: Kwazi no longer accepts WordPress application passwords and no longer asks for one; a request with one gets `403 kwazi_use_api_key`. WordPress and other plugins keep using them as before, and Kwazi no longer changes who may make one. If you connected Zapier, Make or an AI assistant with an application password, make an API key and connect once more.
* Changed: AI assistants connect to Kwazi's own MCP server (`/wp-json/kwazi/v1/mcp`, needs the MCP Adapter plugin) with an API key that “Make key and prompt” makes for the program. The server only offers Kwazi's assistant abilities.
* Removed: the confirmation dialog about application passwords and its route `POST /kwazi/v1/integrations/app-password-consent` (1.0.15).
* Fixed: on WordPress 7.2, abilities that take an object or a list (such as `kwazi/update-staff-hours`) refuse an empty text again, so the working hours stay as they are when a no-code tool sends an empty field.

= 1.0.15 =
* Changed: before Kwazi makes the prompt for an AI assistant, you confirm in a dialog that you understand what an application password can do and that you trust the program. Kwazi keeps that confirmation in the audit log (`app_password.risk_accepted`). New route `POST /kwazi/v1/integrations/app-password-consent`, only in Kwazi itself.
* Changed: API & keys, Connect apps and the guides explain that an application password works for your whole account through the WordPress API, also outside Kwazi, with a link to the WordPress documentation.
* Changed: without the WP Consent API, Kwazi keeps the first-visit cookie only after an explicit yes in Complianz, CookieYes or Cookiebot. A missing, expired or unreadable consent cookie now counts as no. For Borlabs Cookie, Real Cookie Banner, Consent Mode or TCF, install the WP Consent API.

= 1.0.14 =
* Changed: Kwazi changes a WordPress account only with your own WordPress right for it, as on the Users screen. Inviting a team member needs "create users"; giving or taking a role needs "promote users"; deleting an account needs "delete users"; changing a name needs the right to edit that user. A Kwazi admin without those rights sees the team but no longer invites, removes or renames anyone, and no longer changes the rights of roles.
* Changed: a name (also your own) changes only in Kwazi itself, on its own route `PUT /kwazi/v1/staff/{user}/name`. `PATCH /staff/{user}` and the ability `kwazi/update-staff` no longer take `name`.
* Changed: the trusted proxy header has its own route `PUT /kwazi/v1/settings/general/ip-header` (only in Kwazi itself); `PATCH /settings/general` no longer takes `ip_header`.
* Changed: a form sent without JavaScript and the buttons on link pages check their WordPress nonce first; without a valid one nothing is read or stored and the page asks to send again.
* Changed: an invitation that still waits from before 1.0.14 only works when whoever invited may create users. Sending it again makes you the inviter.

= 1.0.13 =
* Changed: a form or booking with the email address of an existing contact is linked to that contact record with all its answers; the contact's details stay as they are (a contact in the trash comes back unchanged). Anyone can type any address in a public form, so you decide what to copy over.
* Changed for developers: the form setting `existing_contacts` is gone, since a form never changes an existing contact; the API and abilities refuse it (`unknown_key`), and forms saved with it keep working.
* Changed: a ticked newsletter box on a form sends the confirmation email as before; an existing contact's marketing status changes only when that person confirms.
* Changed: forms sent without JavaScript and the buttons on the pages behind links in emails (manage an appointment, confirm or end a subscription, accept a team invitation) carry a WordPress nonce. A page that was open too long asks to try again.
* Changed: forms sent without JavaScript read only their own fields, each one sanitized.
* Changed: the client routes (`kwazi/v1/me/…`) check the client right on the route itself.
* Changed: changing the trusted proxy header, what you share with Kwazi and a question to Kwazi support are refused on the REST route itself unless you do them in Kwazi. An invitation as website administrator only works for an existing account.
* Fixed: "Add to calendar (Apple, Outlook)" on the page to manage an appointment saves the calendar file again.
* Changed: the setup guide ends with your booking page. Sharing with Kwazi and "Powered by Kwazi" stay off, in Settings.
* Added: a new name or meeting link of a team member is in the audit log (which fields, never the values).
* Fixed: a reminder email that could not be sent keeps the link in the client's last email working.

= 1.0.12 =
* Changed: team accounts and roles, role rights, API access, apps, client portal, privacy and the deactivation reason are refused on the REST route itself unless you do them in Kwazi. Through an application password these routes return 403 with the steps to do it in wp-admin.

= 1.0.11 =
* Changed: Integrations → API & keys links to your WordPress profile for your application passwords: you make, see and revoke them there.
* Fixed: activating Kwazi runs cleanly on sites with an SQLite database (such as WordPress Playground), and Plugin Check runs without database notices.

= 1.0.10 =
* Fixed: on sites whose database has no named locks (such as SQLite), two bookings at the same moment can no longer release each other's hold on a time.
* Removed for developers: the `/staff/invitations` paths, as announced in 1.0.8. Use `GET /invitations` and `DELETE /invitations/{id}`.

= 1.0.9 =
* Changed for developers: the CSV exports (`/exports/contacts.csv`, `/exports/organizations.csv`, `/exports/submissions.csv`, `/exports/audit-log.csv` and `/imports/{id}/errors.csv`) now answer with JSON: `file_name` and the file itself in `csv`, still UTF-8 with BOM. The download buttons in Kwazi work as before.
* Fixed: Kwazi on sites whose database is SQLite (such as WordPress Playground): online booking no longer reports every time as just taken, and the overview and calendar show appointments. Exports no longer give a PHP 8.5 notice for contacts without an owner.
* Changed: every route and ability checks the user's rights in its own permission callback; a withdrawn cookie consent is read from the consent tool's own cookie only. Same rights and behaviour as before.

= 1.0.8 =
* Added: webhook events `contact.tagged` and `contact.untagged` with exactly the tags that came or went, so a webhook or Zap can follow one tag.
* Added: an overview of your tags in Settings → Fields, with how many contacts carry each (a click shows them). Managers rename a tag or take it off every contact; also through the API, where `GET /tags` now counts the contacts too.
* Added: calendar invitations name your business as organizer and the client as attendee. A team member can let clients reply to them directly, on their own record in Services & team.
* Added: an invitation to the team says when its email could not be sent, and can be sent again.
* Added: when you merge two contacts and the one that goes had agreed to marketing emails, you can ask the other address to agree as well (always with a confirmation email).
* Added: when a team member takes over a colleague's contact, the colleague gets an email.
* Changed: client emails no longer use the email address of your WordPress site to reply to. Add your business email in Settings → General: replies and calendar invitations come from it. Online booking keeps working until then; Kwazi reminds you.
* Changed: an online booking with a team member who has no meeting link comes in as a request; you confirm it with a link. A phone appointment asks for a phone number, and its form needs a phone field.
* Changed: a contact with upcoming appointments can only be deleted after they are cancelled. Team members who see only their own contacts no longer see colleagues' appointments on the timeline or the overview.
* Changed: team management stays when the Booking app is off. A website admin's meeting link is changed only by that person or another website admin; a Kwazi admin renames team members and other Kwazi admins.
* Changed: two custom fields can't have the same name anymore, an option that contacts still have can't be removed, a VAT number starts with its country code, and service names lose HTML tags. Email addresses in quotes or with an IP address as domain are refused, and hidden text-direction characters are removed from names and other single-line values.
* Changed: a confirmed appointment that the client moves to a time that needs approval leaves the client's calendar until it is confirmed again. A service that is no longer online can still be cancelled, but not moved.
* Changed for developers: invitations moved to `GET /invitations` and `DELETE /invitations/{id}`. The `/staff/invitations` paths still work in this version and go away in the next one. Renaming a tag changes its slug. Each webhook event now documents its own data in the OpenAPI document. With Forms off, only submissions of bookings stay reachable.
* Fixed: calendar updates always replace the earlier version, also when two changes happen within a second; test events and resends no longer count towards pausing a webhook; the limit of one confirmation email a day counts per address.

= 1.0.7 =
* Added: where contacts come from now works with your cookie plugin as it is. Kwazi finds the consent of Complianz, CookieYes, Cookiebot, Borlabs Cookie, every plugin with the WP Consent API, and banners with Google Consent Mode v2 or IAB TCF v2. Settings → General shows which one it recognised.
* Added: filter contacts by first or last source; a source on the overview opens the matching contacts; a "First source" column in the list; import first and last source, medium and campaign from a CSV (the columns of Kwazi's own export are recognised).
* Added: an online appointment is confirmed with a meeting link. When neither the appointment nor the team member has one, Kwazi asks for it before the client gets the confirmation.
* Added for developers: routes and abilities for a logged-in client and their own appointments and details (`kwazi/v1/me/…`, right `kwazi_portal_client`, filter `kwazi_client_contact_id`), with the booking calendar to move an appointment from an account page. Forms fill in the known details of such a client.
* Changed: stricter checks in the API. An id in the request body never overrides the id in the address; an invalid page cursor, a phone number without digits, a form value over 10,000 characters and unknown fields for webhooks, support and feedback give an error instead of being ignored or cut off. Errors always have code, message and details; limited requests say when to try again (Retry-After).
* Changed: webhook tests and resends are limited to 10 per 10 minutes and appear in the audit log; renaming an organization updates its contacts (contact.updated).
* Fixed: free times stay on the grid of the working hours after a closure, and on the night winter time starts; a team update with one wrong field changes nothing; confirming a request close to its time no longer sends a reminder right after.
* Fixed: many small issues in forms, imports, tags, the portal address and the setup guide (see the bug list in the repository).

= 1.0.6 =
* Added: what you choose to share with Kwazi now reaches the Kwazi team on kwazi.eu: anonymous usage statistics, "Keep me posted about Kwazi" (with a confirmation email first), questions from Help & support (with a ticket number) and the reason when you deactivate. Each only with your yes; Settings → Privacy & data shows exactly what is sent.
* Changed: the suggested privacy policy text mentions the usage statistics when you share them.
* Fixed: the email that asks to confirm marketing emails showed small on phones and in Outlook. The unsubscribe link is now a short "Unsubscribe", and a long word in any Kwazi email wraps to the next line.
* Fixed: asking for marketing emails twice within a day now says from when another confirmation email can go, instead of "try again in a few minutes".

= 1.0.5 =
* Added: where contacts come from. With your visitor's cookie consent, Kwazi keeps the first and the last source (a campaign link with UTM values, an ad click, a search engine or another website) and shows it on the contact record, with a "Where new contacts come from" block on the overview. Turn it on in Settings → General; consent comes from your cookie plugin (WP Consent API), Google Tag Manager or your own code.
* Added: the source in the REST API, the abilities for AI assistants, webhooks, the CSV export and the privacy export.

= 1.0.4 =
* Changed: "Still stuck?" and "Ask Kwazi support" send you to the help form on kwazi.eu, where the Kwazi team answers by email. The forum on wordpress.org opens once Kwazi is listed there.

= 1.0.3 =
* Changed: service cards in the booking widget show an arrow in the accent colour, a clearer edge and a tint on hover, so they read as buttons.
* Added: a "To approve" page with every request waiting for confirmation, opened from the overview tile and "+x more to approve".
* Added: `GET /appointments` and the `kwazi/find-appointments` ability take a status without a period, for every appointment with that status from now on (for example `status[]=pending`).
* Changed: the help articles and their screenshots show the "To approve" page and the current screens for API keys and AI assistants.
* Added for developers: `PublicBooking::own()`, `cancel_own()`, `reschedule_own()`, `move_slots_own()` and `SubmissionService::of_client()` give a logged-in client their own appointments and submissions, with the rules of the manage link. Groundwork for the client portal.

= 1.0.2 =
* Changed: managing team accounts and roles, the rights of roles, API access, apps, the team portal, data deletion on uninstall and the trusted proxy header is done by a person in Kwazi itself. Through an application password these return 403 with the steps to do it by hand; AI assistants get the new ability `kwazi/explain-admin-task` instead of the actions.
* Changed: Kwazi no longer makes application passwords itself: API & keys and AI assistants link to your WordPress profile, where you make and revoke them; for an AI assistant you paste the password and Kwazi writes the prompt.
* Changed: Kwazi's own pages (team portal, booking page, managing an appointment, subscription, invitation, form preview) print their content through `wp_kses()`.

= 1.0.1 =
* Fixed: a personal data export now also includes form submissions that were never linked to a contact (erasing already found them).
* Fixed: saving a contact that a colleague changed in the meantime shows a notice with a Reload button instead of overwriting their changes. API: optional `expected_updated_at` on `PATCH /contacts/{id}` and `kwazi/update-contact`; a newer save gives 409 `kwazi_changed`.
* Fixed: past days in the booking calendar are read out as "unavailable" instead of "fully booked".
* Fixed: buttons in the booking calendar (days, times, choices, arrows, Back and Change) keep their colours when the theme styles button hover and focus.
* Fixed: on the pages to manage an appointment or a subscription, Kwazi's styles load after the theme, so buttons look like the rest of the site.
* Fixed: the page to manage an appointment is one card in the style of your site, below a floating theme header, with its own title instead of the home page's.
* Fixed: moving an appointment (with the client's link or in the app) shows the times around it as free, so moving it half an hour later works. API: `POST /booking/manage/slots` with the token; `appointment` on `GET /slots` and `kwazi/get-available-slots`.
* Fixed: a contact who fills in a form again keeps their earlier choices in a multiple-choice field and gets the new ones added. The timeline, webhooks and audit log show such choices as a list instead of JSON text (also for older timeline entries).
* Fixed: the pages to confirm or stop marketing emails and to accept a team invitation are the same Kwazi card as the manage page, with a Kwazi button.
* Fixed: "Used on" also lists forms and booking calendars in widgets of a classic theme (block, text and HTML widgets), per widget area.
* Fixed: in the portal, fields, dropdowns and checkboxes look the same as in wp-admin, with Kwazi's font (an email field in a dialog showed the browser's default style).
* Fixed: in the form builder, selecting a custom field (for example a field of the submission) no longer stops the screen.
* Fixed: on its own portal address (for example dashboard.yourbusiness.com), Kwazi loads its styles and fonts from that address, so the portal shows Kwazi's font.
* Fixed: links in mails to your team (new booking, new submission, webhook problem) open the contact or screen through the Kwazi portal, also after signing in, instead of wp-admin.
* Changed: the contact card shows the latest consent per purpose; earlier ones stay available under "earlier", with their date and text. The privacy policy no longer says "not verified".
* Changed: the timeline is grouped by day (Today, Yesterday, 2 days ago, Last week, 2 weeks ago, Last month…); each day folds open or closed, and only the most recent one is open at first.
* Changed: a form can be normal (640 px), wide (960 px) or the full width of its column (style option "Width of the form").
* Fixed: a wide or full-width form, and the booking calendar with the width set under Settings → Appearance, now also get that width in a block theme, which used to keep them at the width of the text. The details step in the booking calendar follows the width of its form.
* Changed: the style settings of forms open one group at a time (Box, Text, Field labels, Headings, Fields, Button).
* Changed: more room between titles and content throughout the app, for a calmer look.
* Fixed: in the form builder the status (Published or Draft) sits next to "Form name" and the buttons line up with the name field.
* Fixed: the "⋯" button for more actions shows its dots in the portal too.
* Fixed: the readability notice for button colours now uses 3:1 (the WCAG level for bold text and buttons) instead of 4.5:1, so white text on a medium colour such as orange no longer triggers it. Field text keeps 4.5:1.
* Changed: headings, text and consents in a form can have a width too and sit side by side, like fields.
* Changed: phone numbers have a country next to them, in your forms and on the contact page. The setting "Default country for phone numbers" is chosen first; your clients and your team can pick another country for each number, which is saved as an international number (+32…).
* Changed: the newsletter template thanks every subscriber with one text that fits both new and existing subscribers.
* Changed: a contact or organization is saved together with its tags and custom fields in one database transaction.
* Changed: the Kwazi admin menu uses the Kwazi icon.
* Fixed: webhooks for appointments name the client (id, name, email, phone) and the booking form, and `form.submitted` names the contact and organization, as the REST API does.
* Fixed: saving the same new contact twice at once (a double click) gives the usual "already exists" answer instead of an error. Two custom fields with the same name created at once each get their own key; two forms made from the same template at once share one field.
* Fixed: `PUT /staff/{user}/hours` without a valid `hours` object, also an empty one (`""` or `?hours=`), answers 400 and keeps the working hours.
* Fixed: a CSV export imports again as it was, also phone numbers starting with +, negative numbers and text that starts with an apostrophe.
* Fixed: consents a visitor ticked are kept when a submission marked as spam turns out to be real (Not spam).
* Fixed: when a contact's organization changes (linking, unlinking, or deleting, restoring or merging the organization), and with every change of marketing consent, the contact's `updated_at` moves, so polling with `updated_since` sees it, and `contact.updated` is sent. A second organization alone is not a change of the contact.
* Fixed: `POST /imports/{id}/start` applies a `mapping` and `options` in the body, like the ability, and refuses them (400) when they are not a list or object. `options` may hold only the option you change (for example only `duplicates`), also in the ability.
* Fixed: the OpenAPI description matches the answers: custom number and checkbox fields are text ("12.5", "1" or "0"), and six lists (`/fields`, `/field-groups`, `/contacts/{id}/organizations`, `/organizations/{id}/contacts`, `/staff/{user}/exceptions`, `/booking/services`) are described as lists.
* New: webhook event `submission.deleted` (only the ids of the submission and its form), also when a person's data is erased, so a copy of a submission can be removed.
* New: webhook event `note.added` when a note is added to a contact, with the note and the contact's id.
* Fixed: the portal login shows the logo as an image, so logo addresses with several query arguments (image CDN, signed storage) work.
* Fixed: the public booking page has only the business name in its title, no "Kwazi".
* Changed: Privacy & data, Help & support and Connect apps say exactly what happens today: webhooks and connected apps are where data leaves your site, a support question goes through the forum for now, and Zapier connects through "Webhooks by Zapier" until the Kwazi app is public there.

= 1.0.0 =
* First release: contacts and organizations, forms, online booking, team portal, roles, open REST API with application passwords, signed webhooks, abilities for AI assistants (MCP), audit log, CSV import and export, privacy tools, help articles.

== Upgrade Notice ==

= 1.0.16 =
Kwazi's own API keys: they open Kwazi only, never the rest of WordPress. Reconnect Zapier, Make or your AI assistant with a new key.

= 1.0.15 =
A confirmation before connecting an AI assistant, clearer warnings about application passwords, and attribution only after an explicit cookie yes.

= 1.0.14 =
Team accounts follow your WordPress user rights; names and the proxy header change only in Kwazi itself.

= 1.0.13 =
Forms link to an existing contact and leave its details as they are; posts without JavaScript carry a nonce.

= 1.0.12 =
Administration through the REST API is refused on the route itself; do it in Kwazi.

= 1.0.11 =
Your application passwords are in your WordPress profile.

= 1.0.10 =
Bugfixes for online booking. For developers: /staff/invitations is gone, use /invitations.

= 1.0.9 =
For developers: the CSV export routes now return JSON with the file in `csv`.

= 1.0.8 =
Add your business email in Settings → General: client emails no longer reply to your site's email. Manage tags, invite again, and calendar invitations from your business.

= 1.0.7 =
Where contacts come from works with your cookie plugin as it is; online appointments are confirmed with a meeting link.

= 1.0.6 =
Ask the Kwazi team for help from inside Kwazi, and share usage statistics if you like.

= 1.0.5 =
See where your contacts come from: first and last source per contact, with your visitors' cookie consent.

= 1.0.4 =
Help & support now sends your questions to the Kwazi team on kwazi.eu.

= 1.0.3 =
Service cards in the booking widget read clearly as buttons, and a new "To approve" page lists every request waiting for confirmation.

= 1.0.2 =
Team, roles, API access and security settings are now managed in Kwazi itself; application passwords are made in your WordPress profile.

= 1.0.1 =
Bugfixes for personal data exports, saving contacts at the same time and the booking calendar.

= 1.0.0 =
First release.

== Credits ==

* Fonts Inter, Lora, Merriweather, Montserrat and Nunito: SIL Open Font License 1.1 (licence files in assets/public/fonts; Montserrat is also bundled in build/fonts for the admin app).
* Icons: Lucide, ISC License (assets/public/LICENSE-lucide.txt).
* App logos in Integrations → Connect apps: Simple Icons (CC0 1.0). Product names and logos are trademarks of their owners; Kwazi is not affiliated with them or with Zapier.
