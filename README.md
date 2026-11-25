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

## Requirements

WooCommerce and Yoast SEO active. PHP 7.4+.

## License

GPL-2.0-or-later. Author: Diego Vagnoli.
