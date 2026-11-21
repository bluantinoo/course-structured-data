# Course Structured Data

Describes courses sold as WooCommerce products with schema.org `Course`, `CourseInstance` and `Offer`, plus the teacher (`Person`) and the venue (`Place`), as extra nodes of the Yoast SEO graph. One block of JSON-LD per page, no second graph.

The goal is to let search engines and AI assistants read what a course page already shows: dates, weekday and time, number of lessons, mode, price, availability, teacher and venue.

## How it works

- **Core**: `CSD_Builder` turns a normalized course into nodes, linked by `@id`. The course points to the Yoast `#organization` as provider and to the page `WebPage` as `mainEntityOfPage`.
- **Modules**: `courses` (Course, CourseInstance, Offer, Person) and `venues` (Place with address and coordinates). Without `venues`, an onsite class points to the organization as its location.
- **Adapters**: one per data model, implementing `CSD_Adapter::get_course()`. Shipped: `varese` (simple products, attributes, ACF lesson plan, teacher and venue term meta).
- Only fields that the course page shows are read. Teacher terms may hold personal data: adapters read a closed list of fields.

## Configuration

Constants, in `wp-config.php` or a site mu-plugin:

| Constant | Meaning |
|---|---|
| `CSD_ADAPTER` | adapter key, e.g. `varese`. Required: without it the plugin does nothing. |
| `CSD_MODULES` | comma separated, default `courses,venues`. |
| `CSD_ONLY_TERMS` | comma separated `taxonomy:slug` pairs, e.g. `pa_materia:yoga,pa_materia:pilates`: output only for those courses (pilot). Use the subject attribute, not product categories, which are generic. |

Filters: `csd_adapter` (return a `CSD_Adapter` object), `csd_product_enabled` (bool, product).

## Check

```
wp course-schema show <product-id>
```

## Requirements

WooCommerce and Yoast SEO active. PHP 7.4+.

## License

GPL-2.0-or-later. Author: Diego Vagnoli.
