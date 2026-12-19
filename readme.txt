=== CtrlField ===
Contributors: ctrlcheese
Tags: custom fields, custom post types, taxonomy, content types, admin
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build custom fields, post types and taxonomies from the WordPress admin — no code required. Developers can also define everything in PHP.

== Description ==

**CtrlField** is a toolkit for structured content in WordPress. Install it, activate it, and build your content model straight from the admin: create field groups, custom post types and taxonomies through a visual builder — no code required, nothing to configure in a file first.

Everything you build is stored in your WordPress database and ready to use. If you delete the plugin, your content stays there unless you choose to remove it in **CtrlField → Settings**.

Prefer code? CtrlField is also fully code-first. Developers can define the exact same field groups, post types and taxonomies in plain PHP — versionable in Git, reviewable in pull requests, deployed with your code — using a fluent field API, Blade templating and a typed REST layer. Use the admin, use code, or mix both.

= Build it in the admin (no code) =

* **Visual Builder** — create a new content model (post type, taxonomies and a field group) in a few guided steps.
* **Field Groups editor** — add and arrange fields in the admin: text, textarea, number, range, email, URL, select, radio, checkboxes, true/false, color, date, image, file, WYSIWYG, oEmbed, link, map, post, relationship, taxonomy term and user.
* **Post Types & Taxonomies screens** — register and manage custom post types and taxonomies without writing a line of code.
* **Location rules** — attach field groups to posts, pages, custom post types, taxonomy terms, users and options pages.

= Or define it in code =

* **Fluent field API** — define the same fields, post types and taxonomies in PHP.
* **Versionable** — your whole content model lives in Git. Diff it, review it, roll it back.
* **Testable** — field definitions are plain PHP objects, so you can unit-test them.
* **No lock-in** — values are stored as JSON in WordPress meta and can be exported as CSV.

= Core features (free) =

* **Fields anywhere** — posts, pages, custom post types, taxonomy terms, users and options pages.
* **Blade templating** — render fields in Blade views with directives made for CtrlField.
* **REST API** — read and write field values through a typed, permission-checked REST layer.
* **Admin niceties** — admin columns, Quick Edit support and a dashboard overview.
* **Field permissions** — restrict fields to read-only (or hidden) per role, enforced on every save path.
* **CSV export** and a schema inspector for your content model.
* **ACF compatibility layer** (optional) — turn it on in CtrlField → Settings to keep ACF-style template code working.

= CtrlField Pro =

CtrlField Pro is a separate plugin, sold on our website, that adds:

* **Repeater**, **Flexible Content**, **Gallery** and **Clone** fields
* **Content Tables** — store large datasets in dedicated, indexed tables with a REST CRUD API
* **Global Blocks**
* **Page-builder integrations** — Elementor, Bricks and WooCommerce
* **Outbound webhooks** on content changes

Learn more at [ctrlcheese.de](https://ctrlcheese.de/ctrlfield). The free plugin is fully functional on its own; Pro is optional.

== External services ==

The **Map** field uses OpenStreetMap, run by the OpenStreetMap Foundation. Nothing is sent unless you use a Map field.

* **Address search (Nominatim)** — when an editor searches for an address in a Map field, the text typed, the browser language and the editor's IP address are sent from their browser to nominatim.openstreetmap.org to find the coordinates.
* **Map display** — the map preview in the editor, and the map on your site if your theme prints it with `ctrlfield_get_map_embed()`, load from www.openstreetmap.org. The coordinates and the viewer's IP address are sent.

[Terms of use](https://osmfoundation.org/wiki/Terms_of_Use) · [Nominatim usage policy](https://operations.osmfoundation.org/policies/nominatim/) · [Privacy policy](https://osmfoundation.org/wiki/Privacy_Policy)

== Source code ==

The full source, including the uncompressed JavaScript and CSS and the build scripts, is at [github.com/CtrlCheese/ctrlfield](https://github.com/CtrlCheese/ctrlfield). Build the assets with `npm ci && npm run build`.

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

In WordPress post, term, user and comment meta, or in the options table, as JSON. Two-way relationship fields also use their own table. Deleting the plugin keeps all of it unless you turn on deletion in CtrlField → Settings.

= Does it work with ACF? =

CtrlField can provide the common ACF template functions, to make migrating existing code easier. Turn them on in CtrlField → Settings. They are never loaded while ACF is active.

= Is it compatible with block themes and the Site Editor? =

Yes. CtrlField registers standard post types, taxonomies and meta, so they work with the block editor and block themes.

= What does Pro add? =

Repeater, Flexible Content, Gallery and Clone fields, Content Tables, Global Blocks, and Elementor / Bricks / WooCommerce integrations. The free plugin does not expire or nag.

== Screenshots ==

1. The Visual Builder — creating a content model in the admin.
2. The Field Groups editor — adding fields without code.
3. Fields rendered on a post edit screen.
4. Defining the same field group in code.
5. The schema inspector.

== Changelog ==

= 1.0.5 =
* Field groups made in the admin are saved in the database. They are saved as files only if the folder `ctrlfield-json` exists in your theme or its path is set.
* Deleting the plugin keeps your content. New screen CtrlField → Settings to delete it instead.
* The ACF template functions are now off by default; turn them on in CtrlField → Settings.
* The field type list only shows the types this plugin has. Removed the unused Map Settings screen.
* Compiled Blade templates are cached in the uploads folder.
* Readme: documented external services and the source code.

= 1.0.4 =
* Documentation: the readme and installation steps now lead with the no-code admin workflow (Visual Builder, Field Groups editor, Post Types screens). No functional changes.

= 1.0.3 =
* Replaced heredoc syntax with standard strings and short echo tags with full tags, for wordpress.org coding standards.

= 1.0.2 =
* Distinct Plugin URI and Author URI headers.

= 1.0.1 =
* First wordpress.org release.

== Upgrade Notice ==

= 1.0.5 =
Using get_field() without ACF? Turn on the ACF template functions in CtrlField → Settings after updating.
