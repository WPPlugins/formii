=== Formii ===
Contributors: spiraledge
Tags: contact form, form builder, form submissions, inbox, japanese
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.12.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Contact forms that save every submission to a built-in inbox in your WordPress admin. Drag-and-drop builder, review step, and auto-replies.

== Description ==

**Formii** is a contact form plugin that keeps every message you receive. Each submission is saved to your WordPress database and lands in a built-in inbox, where you can search it, open it, and mark it as read or unread. You don't need a separate plugin to store entries, and you don't need an outside service to receive them.

Build forms with the drag-and-drop editor, let visitors review their answers before they send, and send them an automatic reply. When the form has an email field, admin notifications use the sender's address as Reply-To, so you can answer straight from your mail app. The free plugin has no limit on the number of forms and makes no external network requests.

Switching from Contact Form 7? Formii can import your forms, including fields and email settings (admin notifications and auto-replies). It also imports from MW WP Form. Imported forms are created as drafts, and your original forms are not changed. See the guides for [Contact Form 7](https://formii.net/en/articles/migrate-from-contact-form-7) and [MW WP Form](https://formii.net/en/articles/migrate-from-mw-wp-form).

= Key Features =

**Built-in Inbox**

* Every submission is saved to your own WordPress database
* Inbox with filters by form, read status, and date, plus search by name or email
* Open any entry to see everything the visitor sent
* New messages stay highlighted until you open them

**Form Builder**

* Drag-and-drop form creation
* Create as many forms as you need, each with its own shortcode
* Save forms as drafts and publish them when they're ready
* Live preview tab, so you can check a form before it goes live
* Real-time save indicator in the editor

**Review Step & Emails**

* Visitors can review their answers before sending. The review step is on by default, and you can turn it off for each form
* Admin notification for every new submission, with the sender's address set as Reply-To
* Optional CC and BCC recipients for admin notifications
* Auto-reply email to the person who filled in the form
* Subject and body can be customized for each form
* Optional "Powered by Formii" credit in auto-reply emails. It's off by default, and you can turn it on in Settings

**Field Types & Validation**

* Text, email, textarea, select, radio, checkbox, and privacy consent
* Name (separate inputs for family name and given name, always shown family name first), birthdate, gender, and a confirm-email field
* Required fields, minimum and maximum length, and regular-expression patterns
* Custom error messages for each field

**Privacy**

* Submissions stay in your WordPress database and are never sent to a third-party service
* The free plugin makes no external network requests
* Sender IP addresses and user agents are not stored unless you turn that on in Settings
* Works with the WordPress personal data export and erase tools, and adds suggested text to your privacy policy guide

**Import from Contact Form 7**

* Bring over your Contact Form 7 forms, including fields, admin notifications, and auto-replies
* Forms from MW WP Form can be imported too
* Imported forms are created as drafts, and the original forms are left untouched

**Thank You Page**

* Show a custom message after submission
* Or redirect to a URL of your choice

**Accessibility**

* Built to WCAG 2.1 AA guidelines, with keyboard navigation, ARIA attributes, focus management, and sufficient color contrast

**Security**

* Auto-reply sending limits stop your form from being used to send mass email
* Line breaks are stripped from email headers to block header injection
* Nonce verification on all endpoints
* Permission checks (manage_options / edit_posts)
* `$wpdb->prepare()` for all database queries
* Output escaping (`esc_html`, `esc_attr`, `esc_url`)
* ABSPATH guard (prevents direct file access)

**Fields for Japanese Forms (optional)**

If your site serves visitors in Japan, these fields follow Japanese conventions. Sites elsewhere can skip them and use text fields instead.

* Address: postal code, a 47-prefecture select, and city / town / building inputs (works offline; the prefecture list is bundled)
* Postal code and phone number in Japanese formats, with hyphens added as you type. The phone number field accepts Japanese numbers only
* Furigana (the katakana or hiragana reading of a name). Choose katakana, hiragana, or either; input in the other kana is converted automatically

Postal-code address auto-fill, which fills in the prefecture and city from the postal code, is part of Formii Pro (Personal plan and above).

= Shortcode =

Embed a form in a post or page using:

`[formii_form id="1"]`

The form ID is shown in the Forms list in the admin panel.

If your form redirects to a separate thank-you page, place the following shortcode on that page:

`[formii_notice]`

It shows a notice only when it is needed — for example, when the auto-reply email was not sent because the sending limit was reached. Otherwise it outputs nothing.

= Formii Pro =

Formii Pro is a separate paid add-on available from https://formii.net/en/pricing. It adds team workflow and extra field types on top of the free plugin: status tracking for your team (in progress / completed / spam, plus custom statuses), starred submissions, advanced field types (date/time, number, rating, confirmation, section, hidden, file upload), internal memos, replying to submissions by email from the admin screen with a reply history, bulk operations, CSV export (UTF-8 & Shift_JIS), postal-code address auto-fill, furigana auto-fill, adding forms to pages and posts from the form editor, spam protection (reCAPTCHA v3, honeypot, rate limiting), submission periods and capacity limits, data retention (automatic deletion of old submissions), and conditional logic. Formii Pro is optional — the free plugin above works fully on its own, with no limit on the number of forms.

= External Services =

This free plugin does **not** connect to any external services. All data stays in your WordPress site, and no outbound network requests are made.

(Formii Pro, a separate add-on not distributed here, uses Google reCAPTCHA v3 for spam protection when it is enabled. That service is loaded only by Formii Pro, and its disclosure is provided with Formii Pro. Formii Pro's postal-code address auto-fill reads Japan Post postal code data bundled with Formii Pro and makes no external requests.)

= Credits & Bundled Libraries =

This plugin bundles the following third-party resource locally (no external CDN is used):

* **Font Awesome Free 7.1.0** (https://fontawesome.com) — icon library bundled under `admin/fontawesome/`. Licensed under CC BY 4.0 (icons), SIL OFL 1.1 (fonts), and MIT (code), all of which are GPL-compatible. The full license text is included at `admin/fontawesome/LICENSE.txt`.

= Source Code & Build =

The admin screens are built with React. The compiled files in `build/` are generated from the human-readable source code in `src/`, which is included in this plugin.

To rebuild them, install Node.js 22 or later and run the following commands in the plugin directory:

1. `npm install`
2. `npm run build`

The build uses `@wordpress/scripts` (webpack); the entry points are defined in `webpack.config.js`, and the CSS is processed with PostCSS (`postcss.config.js`, `tailwind.config.js`).

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/formii`.
2. Activate the plugin from the WordPress **Plugins** menu.
3. Go to **Inquiry Management → Form Builder** and create your first form.
4. Copy the generated shortcode (e.g. `[formii_form id="1"]`) and paste it into any post or page.

== Frequently Asked Questions ==

= Can I create multiple forms? =

Yes. The free plugin has no limit on the number of forms, and each form has its own shortcode.

= Can I move my forms from MW WP Form or Contact Form 7? =

Yes. Go to Inquiry Management → Form Builder and click "Import from another plugin". Keep the original plugin deactivated rather than deleted until you finish: deleting it from the admin removes its form data.

= Can visitors review their answers before sending? =

Yes. The free plugin shows visitors a review screen with their answers before they submit. It is on by default, and you can turn it off for each form.

= Can I use Formii outside Japan? =

Yes. Formii is a general-purpose contact form plugin. It works on any WordPress site, and its screens are in English unless your site uses a language with a translation. The postal code, phone number, address, and furigana fields follow Japanese formats, and the phone number field accepts Japanese numbers only, so for other countries, use text fields instead. The name field shows the family name before the given name, and that order cannot be changed. If you prefer a single name input, use a text field.

= Where are submissions stored? =

All submissions are stored in your own WordPress database (`wp_formii_inquiries` table). The free plugin makes no external network requests at all — no submission data or any other data ever leaves your site.

= Does Formii store the sender's IP address? =

Not by default. Formii does not store the sender's IP address or browser user agent. To store them with each submission, turn on "Sender technical information" in Settings. If you do, mention it in your privacy policy.

= Does the address field work offline? =

Yes. In the free plugin the prefecture list is bundled and the address field works entirely offline (no external requests). Postal-code **address auto-fill** — which looks up the address from the postal code — is a Formii Pro feature (Personal plan and above). It uses Japan Post postal code data bundled with Formii Pro, so it also works without external requests.

= Does it work with PHP 8.x? =

Yes. Formii has been tested with PHP 8.0, 8.1, and 8.2.

= Is the plugin accessible? =

Yes. Formii is built to WCAG 2.1 AA guidelines, with keyboard navigation, ARIA attributes, focus management, and sufficient color contrast.

= Where do I report security bugs found in this plugin? =

Please report security bugs found in the source code of the Formii plugin through the [Patchstack Vulnerability Disclosure  Program](https://patchstack.com/database/vdp/0a2e4302-c82a-4d11-b1ef-31bc895e7398). The Patchstack team will assist you with verification, CVE assignment, and notify the developers of this plugin.

= Can I contact the developers directly about a security issue? =

Yes. Email security@spiraledge.jp. Please do not post security issues in the support forums.

== Screenshots ==

1. Form Builder — add fields with a click and drag them to reorder
2. Form List — manage your forms and copy their shortcodes
3. Inbox — filter submissions by form, read status, and date, or search by name or email
4. Submission Detail — view everything the visitor sent and mark it as read or unread
5. Settings — set the sender address and where notifications are sent

== Changelog ==

= 1.12.0 =
* New: give each field a merge name in the field settings, such as `{company}`, and use it in the subject and body of the auto-reply and notification emails. New fields get a merge name made from their label. Existing `{field ID}` tags keep working
* New: "Insert" buttons under the email subject and body fields add merge tags at the cursor. The buttons are grouped by sender, form, and fields. A tag that matches no field is flagged with a warning
* New: existing forms get merge names made from their field labels the first time the admin screen loads after the update. Reserved or duplicate names get a number at the end. The form's last-updated date does not change
* Improved: changes in the field settings now appear in the form right away. The Apply and Cancel buttons are gone, and unsaved changes are shown by the "You have unsaved changes" notice
* Improved: the Settings tab is split into three sections: Basic Settings, After Submission, and Email. The Fields, Settings, and Preview tabs can be switched with the arrow keys, Home, and End
* Improved: the side columns of the form editor stay in view while you scroll, and on phones the field settings open as a sheet from the bottom of the screen
* Improved: on phones, the form list shows each form as a card, and Refresh and "Import from another plugin" move into a "More actions" menu. A copy button is added next to each shortcode
* Improved: after you close the consent notice in the form editor, it folds into a one-line button next to the tabs. The choice is remembered for each form
* Fixed: error messages and notices from the server on admin screens now use the language in your profile instead of the site language. Text saved for visitors, such as the default text of a new form, still uses the site language
* Fixed: the "Add to Page" upgrade notice in the narrow right column of the form editor no longer breaks its text into a vertical strip
* Changed: the plugin description now starts from the built-in inbox that stores every submission

= 1.11.0 =
* Security: field labels on the confirmation screen are now escaped before they are inserted into the page, so a label containing HTML entities can no longer run as markup
* Changed: fields without a character limit now have a default limit: 10,000 characters for multi-line text and 1,000 characters for other inputs. Limits set in the form builder still take priority. Email fields are always limited to 254 characters
* Fixed: a submission failed to save when the first text field was longer than 255 characters
* Fixed: commas and angle brackets in the submitter's name are removed from the Reply-To header of the admin notification email
* Fixed: deleting the plugin now also removes uploaded attachments in uploads/formii/

= 1.10.0 =
* New: import forms from MW WP Form and Contact Form 7. Click "Import from another plugin" in the form list, review what will be imported, and the forms are created as Formii drafts. The original forms are not changed, and settings that cannot be imported are listed on the review and result screens
* New: add CC and BCC addresses to the admin notification email of each form
* New: set the subject of the admin notification email for each form. Placeholders such as `{form_name}`, `{name}`, `{email}`, and field placeholders insert the submitted values
* Fixed: the confirmation screen heading no longer shows a focus outline, and the arrow on the back button is aligned with its label
* Fixed: icons in admin buttons are vertically centered with their labels

= 1.9.0 =
* Improved: links to Formii Pro go to the Japanese pricing page when the site language is Japanese, and to the English pricing page otherwise. Use the `formii_sales_url` filter or the `FORMII_SALES_URL` constant to change the destination
* Fixed: a multi-line text field that passed the browser's character limit could be rejected after submission, because the server counted each line break as two characters. Line breaks now count as one character on both sides

= 1.8.0 =
* New: the plan definitions include replying to inquiries from the admin screen, a Formii Pro feature for the Business plan
* New: extensions can reuse the auto-reply placeholders and sender settings. Several `Formii_Email_Notification` methods are now public
* Improved: the suggested privacy policy text now says that replies sent to the submitter are also deleted when an erasure request is carried out

= 1.7.0 =
* New: the Formii row on the Plugins screen has a "Create Form" link
* New: while there are no forms, admin screens show a notice that links to the form builder. Each administrator can dismiss it, and it is not shown on Formii's own screens
* Improved: when an administrator views a page that shows a draft form, a notice above the form says that visitors cannot see it and links to the form editor. Visitors do not see the notice
* Added: FAQ entries on how to report security issues

= 1.6.1 =
* Security: line breaks are now removed from values used in email headers, such as the auto-reply sender name and address, the Reply-To address, recipients, and subjects. Previously, a line break in these settings could add extra headers to the email
* Fixed: the sample data shown during the guided tours of the inquiry list and the form editor can now be translated

= 1.6.0 =
* Privacy: the IP address and User-Agent of submitters are no longer saved by default. To keep saving them, turn on "Sender technical information" in the Privacy section of the Basic Settings tab (Formii > Settings). Data saved before the update is kept and still shown in the inquiry details
* New: dedicated capabilities for managing inquiries, granted to administrators. Extensions can use them to let other users handle inquiries
* New: the inquiry list uses filter conditions in the URL as its initial filters
* New: extensions can add templates to the "New Form" menu
* Fixed: duplicate submissions are now prevented on forms without an email field
* Fixed: a confirmation screen message that was saved empty is no longer replaced with the default text when the form is opened again
* Fixed: the placeholder setting is no longer shown for fields that do not display a placeholder, such as the consent field
* Fixed: postal codes entered in full-width characters are converted to half-width before formatting

= 1.5.0 =
* New: choose the character type of each furigana field: katakana, hiragana, or no restriction
* Fixed: edits that were canceled or applied in the form builder no longer change what is saved

= 1.4.0 =
* New: create a form that already has common contact fields, or start from a blank form. The "New Form" button now opens a menu with both choices. The furigana field is added only when the site language is Japanese, and the new form is saved as a draft
* New: the form editor shows a notice when a consent field has no privacy policy link. If the site has a privacy policy page, a button inserts its URL; otherwise, the notice links to the Privacy settings screen
* Fixed: the confirmation screen is no longer shown when "Enable confirmation screen" is turned off
* Fixed: admin notification emails no longer show the sender's email address and name twice. The sender name now comes from a name field before a text field
* Fixed: consent text no longer shows `{link}` as is when no privacy policy URL is set, and extra spaces around the link are removed
* Improved: the help text for allowed file types now says which types can be attached when the field is left blank

= 1.3.0 =
* New: the heading at the top of auto-reply emails can now be set per form in the form settings. Placeholders such as `{name}` are supported, and the default heading is used when it is left blank
* Fixed: hidden fields (a Formii Pro field type) are no longer listed in auto-reply emails. They still appear in admin notifications, and `{field_id}` placeholders in the email body still work
* Improved: Japanese translations now follow the WordPress Japanese team's style guide and glossary

= 1.2.0 =
* Security: auto-reply emails are now limited to 10 per recipient per day and 200 per site per hour, so the form cannot be abused to send mass email to third parties. Limits can be changed with filters (`formii_auto_reply_recipient_limit`, `formii_auto_reply_site_limit`, and related window filters)
* When an auto-reply is skipped because of the limit, the inquiry is still received and the completion screen shows a notice. Use the new `[formii_notice]` shortcode to show the same notice on a separate thank-you page
* Security: database error messages are no longer included in the response to the submitter when an inquiry fails to save
* Fixed: checkbox default values now pre-check the matching options (multiple values can be given, separated by commas)
* Fixed: the confirmation screen no longer shows "C:\fakepath\" for file attachments
* Fixed: the default label of consent and add-on fields is now the field name
* The Settings screen now shows the save result in the save bar
* Extension settings panels now receive the form ID

= 1.1.0 =
* Deleting a single inquiry now also deletes its attachments (including the uploaded files) and memos
* Unified inquiry deletion for all delete paths, with new hooks for extensions (`formii_after_delete_inquiries`)
* Personal data erasure: the WordPress "Erase Personal Data" tool now deletes a person's Formii inquiries (including attachments and memos)
* Security: sanitize submission data before passing it to the spam-protection filter, and restrict the HTML allowed from the address-field filter
* The free plugin no longer loads any reCAPTCHA script itself (Formii Pro handles it)
* The source code for the compiled admin scripts (`src/`) and the build configuration are now included

= 1.0.0 =
* Initial release
* Drag-and-drop form builder with live preview
* Unlimited forms, each with its own shortcode
* Optional "Powered by Formii" credit in auto-reply emails (off by default)
* Japan-specific fields: postal code (auto-hyphenation), phone hyphenation, prefecture select, address, furigana, full name, birthdate, gender, confirmation email
* Inquiry management: automatic saving, list, keyword search, detail view
* Admin notification and auto-reply emails
* Thank you page: message or URL redirect
* Accessibility: WCAG 2.1 AA compliant
* Full GPL v2 license

== Upgrade Notice ==

= 1.12.0 =
Adds merge names for fields and buttons to insert merge tags into emails, and applies field settings to the form as you edit. Existing forms get merge names automatically, and existing tags keep working.

= 1.11.0 =
Security fix for the confirmation screen, and a default character limit for fields that had none. Updating is recommended.

= 1.10.0 =
Adds importing forms from MW WP Form and Contact Form 7, and CC, BCC, and a custom subject for admin notification emails. No changes to your forms are needed.

= 1.9.0 =
Fixes multi-line text fields being rejected when line breaks pushed them over the character limit. No changes to your forms are needed.

= 1.8.0 =
Prepares the free plugin for replying to inquiries from the admin screen in Formii Pro. No changes to your forms are needed.

= 1.7.0 =
Shows administrators a notice on pages with a draft form, and adds a "Create Form" link to the Plugins screen.

= 1.6.1 =
Security fix: removes line breaks from values used in email headers. Updating is recommended.

= 1.6.0 =
Submitter IP addresses and User-Agents are no longer saved by default. Turn on "Sender technical information" in Formii > Settings if you need them.

= 1.5.0 =
Adds a character type setting for furigana fields and fixes how canceled edits are saved in the form builder.

= 1.4.0 =
Fixes the confirmation screen appearing when it is turned off, and adds a ready-made contact form to start from.

= 1.3.0 =
Adds a per-form auto-reply heading and removes hidden fields from auto-reply emails.

= 1.2.0 =
Limits auto-reply emails to prevent abuse and fixes checkbox default values.

= 1.1.0 =
Deleting an inquiry now also removes its attachments and memos.

= 1.0.0 =
Initial release. No upgrade needed.
