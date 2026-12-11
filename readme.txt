=== CtrlField ===
Contributors: ctrlcheese
Tags: custom fields, custom post types, taxonomy, acf, meta box
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build custom fields, post types and taxonomies from the WordPress admin — no code required. Developers can also define everything in PHP.

== Description ==

**CtrlField** is a toolkit for structured content in WordPress. Install it, activate it, and build your content model straight from the admin: create field groups, custom post types and taxonomies through a visual builder — no code required, nothing to configure in a file first.

Everything you build is stored in WordPress and ready to use. Field values are saved in standard post, term, user and options meta, so your data stays usable even without the plugin.

Prefer code? CtrlField is also fully code-first. Developers can define the exact same field groups, post types and taxonomies in plain PHP — versionable in Git, reviewable in pull requests, deployed with your code — using a fluent field API, Blade templating and a typed REST layer. Use the admin, use code, or mix both.

= Build it in the admin (no code) =

* **Visual Builder** — create a new content model (post type, taxonomies and a field group) in a few guided steps.
* **Field Groups editor** — add and arrange fields in the admin: text, textarea, number, range, email, URL, select, radio, checkboxes, true/false, color, date, image, file, WYSIWYG, oEmbed, link and map.
* **Post Types & Taxonomies screens** — register and manage custom post types and taxonomies without writing a line of code.
* **Location rules** — attach field groups to posts, pages, custom post types, taxonomy terms, users and options pages.

= Or define it in code =

* **Fluent field API** — define the same fields, post types and taxonomies in PHP.
* **Versionable** — your whole content model lives in Git. Diff it, review it, roll it back.
* **Testable** — field definitions are plain PHP objects, so you can unit-test them.
* **No lock-in** — values are stored in standard WordPress meta; nothing proprietary.

= Core features (free) =

* **Fields anywhere** — posts, pages, custom post types, taxonomy terms, users and options pages.
* **Blade templating** — render fields in Blade views with directives made for CtrlField.
* **REST API** — read and write field values through a typed, permission-checked REST layer.
* **Admin niceties** — admin columns, Quick Edit support and a dashboard overview.
* **Field permissions** — restrict fields to read-only (or hidden) per role, enforced on every save path.
* **CSV export** and a schema inspector for your content model.
* **ACF compatibility layer** — ease migration from ACF-style code.

= CtrlField Pro =

A Pro license unlocks the advanced building blocks:

* **Repeater**, **Flexible Content** and **Clone** fields
* **Relational fields** (post objects, relationships, taxonomy relations)
* **Content Tables** — store large datasets in dedicated, indexed tables with a REST CRUD API
* **Global Blocks**
* **Page-builder integrations** — Elementor, Bricks and WooCommerce
* **Outbound webhooks** on content changes

Learn more at [ctrlcheese.de](https://ctrlcheese.de/ctrlfield). The free plugin is fully functional on its own; Pro is optional.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/ctrlfield`, or install it through **Plugins → Add New**.
2. Activate it through the **Plugins** menu in WordPress.
3. Open **CtrlField** in the admin menu and create your first field group, post type or taxonomy — no code required. Developers can instead define them in PHP; see the documentation at [ctrlcheese.de](https://ctrlcheese.de/ctrlfield).

CtrlField requires **PHP 8.2+** and **WordPress 6.5+**.

== Frequently Asked Questions ==

= Can I set up fields without writing code? =

Yes. Open the **CtrlField** menu in the admin and use the Visual Builder and Field Groups editor to create field groups, custom post types and taxonomies — no code required.

= Can I define my content model in code instead? =

Yes. CtrlField is fully code-first as well. Define fields, post types and taxonomies in PHP so your content model lives in your codebase and deploys with it. You can use the admin, use code, or mix both.

= Where are field values stored? =

In standard WordPress post, term, user or options meta. There is no proprietary storage, so your data stays usable even without the plugin.

= Does it work with ACF? =

CtrlField ships a compatibility layer that mirrors common ACF-style helpers, to make migrating existing code easier.

= Is it compatible with block themes and the Site Editor? =

Yes. CtrlField registers standard post types, taxonomies and meta, so they work with the block editor and block themes.

= What does Pro add? =

Repeater, Flexible Content and Clone fields, relational fields, Content Tables, Global Blocks, and Elementor / Bricks / WooCommerce integrations. The free plugin does not expire or nag.

== Screenshots ==

1. The Visual Builder — creating a content model in the admin.
2. The Field Groups editor — adding fields without code.
3. Fields rendered on a post edit screen.
4. Defining the same field group in code.
5. The schema inspector.

== Changelog ==

= 1.0.4 =
* Documentation: the readme and installation steps now lead with the no-code admin workflow (Visual Builder, Field Groups editor, Post Types screens). No functional changes.

= 1.0.3 =
* Replaced heredoc syntax with standard strings and short echo tags with full tags, for wordpress.org coding standards.

= 1.0.2 =
* Distinct Plugin URI and Author URI headers.

= 1.0.1 =
* First wordpress.org release.

== Upgrade Notice ==

= 1.0.3 =
First wordpress.org release of CtrlField.
