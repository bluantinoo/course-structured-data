# Course Structured Data

Describes courses sold as WooCommerce products with schema.org `Course`, `CourseInstance` and `Offer`, plus the teacher (`Person`) and the venue (`Place`), as extra nodes of the Yoast SEO graph. One block of JSON-LD per page, no second graph.

The goal is to let search engines and AI assistants read what a course page already shows: dates, weekday and time, number of lessons, mode, price, availability, teacher and venue.

## How it works

- **Core**: `CSD_Builder` turns a normalized course into nodes, linked by `@id`. The course points to the Yoast `#organization` as provider and to the page `WebPage` as `mainEntityOfPage`.
- **Modules**: `courses` (Course, CourseInstance, Offer, Person) and `venues` (Place with address and coordinates). Venues come from the `pa_sede` term of the class and its custom fields (`scse_location_address`, `_cap`, `_city`, `_province`, `_state`, `_latitude`, `_longitude`); a class without a venue with an address has no `location`.
- **Adapters**: one per data model, implementing `CSD_Adapter::get_course()`. Shipped: `scuolasemplice` (catalogs synced from ScuolaSemplice: variable products with one class per variation, or simple products; sale window and low stock threshold from the theme through the `csd_sale_state` and `csd_low_stock_threshold` filters) and `asp` (catalogs written by ASP Italia: one simple product per class, ACF lesson plan, teacher and venue term meta). A course is a product with the school system id (`uid` or `pa_uid`).
- Only fields that the course page shows are read. Teacher terms may hold personal data: adapters read a closed list of fields.

## Configuration

**Settings, Course Structured Data**: data model (adapter), modules, subject values left out of `about` (course features stored in the subject attribute), and an optional limit to some subjects for a trial. The subject list is read from the adapter's subject taxonomy (`pa_subject` for ScuolaSemplice, `pa_materia` for ASP Italia). Italian translation included.

Until the page is saved, these constants give the values (in `wp-config.php` or a site mu-plugin):

| Constant | Meaning |
|---|---|
| `CSD_ADAPTER` | adapter key: `scuolasemplice` or `asp`. |
| `CSD_MODULES` | comma separated, default `courses,venues`. |
| `CSD_EXCLUDE_SUBJECTS` | comma separated subject values left out of `about`. |
| `CSD_ONLY_TERMS` | comma separated `taxonomy:slug` pairs: output only for those courses. |

Filters: `csd_adapter` (return a `CSD_Adapter` object), `csd_product_enabled` (bool, product), `csd_sale_state` (sale window of a class: array with `open`, `phase`, `from`, `to`), `csd_low_stock_threshold` (int), `csd_teachers` (teachers of a class before they become `Person` nodes: list of `id`, `name`, `description`, `url`, plus the class and the course; return fewer to leave some out, e.g. teachers the site hides).

## Check

```
wp course-schema show <product-id>
```

## What it is not

- Not a schema plugin for any WooCommerce shop: it describes courses, and only for the data models of its adapters. On another catalog it does nothing until an adapter is written for it (`csd_adapter` filter).
- Not a replacement for Yoast SEO: it adds nodes to the Yoast graph and needs it. Without Yoast it outputs nothing.
- It reads only what the course page shows (the availability follows the page's stock states, the waiting list note is a fixed Italian text), and it does not output `Product`: a course is a `Course` with its classes and offers. On the pages where it adds a `Course`, it also leaves out the `Product` and `Review` markup of WooCommerce, which since 11.4 is printed even when the page is built with a page builder. Products without a `Course` keep it.

## Requirements

WordPress 6.5+, PHP 7.4+, WooCommerce and Yoast SEO active.

## Installation

1. Download `course-structured-data.zip` from the latest [release](https://github.com/bluantinoo/course-structured-data/releases) (not the "Source code" archives).
2. Upload it in **Plugins → Add New → Upload Plugin**, or `wp plugin install course-structured-data.zip --activate`.
3. Choose the data model in **Settings → Course Structured Data** and check a course with `wp course-schema show <product-id>` or a schema.org validator on the course page.

## Limits

- The two adapters read the attribute names and the labels of their catalogs as they are synced or written (for example the mode labels of a ScuolaSemplice catalog in Japanese, the Italian weekday names of an ASP Italia catalog). A catalog with different labels needs its own adapter.
- One language per site: no WPML or Polylang handling.
- Only single product pages; category, teacher and venue archives get nothing.

## Updates

The plugin is not on wordpress.org: it updates itself from the [GitHub releases](https://github.com/bluantinoo/course-structured-data/releases) of this repository, through the bundled [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) library (MIT). New versions show up in **Dashboard → Updates** and in `wp plugin update`, like any other plugin. The `Update URI` header tells WordPress not to look for this slug on wordpress.org, so a different plugin published there under the same name can never be offered as an update.

Only the zip attached to a release is installed. The site asks the GitHub API for the latest release about every 12 hours. GitHub sees what WordPress sends with every outgoing request: the server's IP address, and the WordPress version and site URL in the User-Agent.

Whoever can publish a release on this repository can ship code to every site that runs the plugin, which is true of any update channel. Releases are built by the workflow in `.github/workflows/release.yml` from a version tag on `main`.

## License

GPL-2.0-or-later, see `LICENSE`. The bundled Plugin Update Checker library is MIT licensed (`lib/plugin-update-checker/license.txt`).

## Author

[Diego Vagnoli](https://diegovagnoli.it)
