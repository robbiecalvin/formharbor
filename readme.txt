=== Form Harbor ===
Contributors: robbiecalvin
Tags: forms, form builder, contact form, submissions, file uploads
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Build forms, embed them with a shortcode, and review submissions in your WordPress dashboard.

== Description ==

Create forms with text, email, choice, consent, and upload fields. Add conditional rules to show fields based on other answers. Use the submissions inbox to read, filter, delete, or export entries. Administrators can enable email notifications for individual forms.

== Installation ==

1. Upload and activate Form Harbor.
2. Go to Form Harbor and create a form.
3. Copy the [form_harbor id="123"] shortcode shown for your form into a page or post.

If you are upgrading from Quick Forms, deactivate Quick Forms first. Existing forms, submissions, and [quick_form] shortcodes continue to work. Quote Harbor can optionally turn saved submissions into estimates. Enable it in Quote Harbor and configure the individual form.

== Privacy ==

When submissions are saved, the plugin stores form answers, a salted hash of the originating IP address, the submission date, and any uploaded files in the WordPress database. You can optionally store the browser user agent. Uploaded files require saved submissions and have a combined limit of 5 MB per submission. New attachments are downloaded through the administrator inbox. Legacy Quick Forms uploads retain their original URLs.

The configured retention period applies to stored submissions and their new attachments. When email notifications are enabled, the plugin sends form answers and attachment names through your site's WordPress mail configuration to the recipients you configure.

== Changelog ==

= 1.0.1 =
* Added the optional Quote Harbor estimate integration.

= 1.0.0 =
* Initial standalone WordPress.org edition.
