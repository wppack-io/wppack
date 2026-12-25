# Tested plugins

English | [日本語](../../ja/components/database/tested-plugins.md)

187 plugins were tested in December 2026 in the following environment.

| Item | Version |
|---|---|
| WordPress | 7.2 (single site) |
| PHP | 8.4 |
| MySQL | 8.4 |
| SQLite | 3.55 |
| PostgreSQL | 17 |
| Aurora DSQL | As of December 2026 |

## How they were tested

- **Screens**: The plugin was activated, and all of its admin screens, `GET` routes of the REST API and cron events were run. Posts, comments, users and media were created and deleted.
- **Functions**: In addition, the main functions of the plugin were used, such as sending a form, creating an order, or saving and reading settings.
- ✅ means that there was no error that does not occur on MySQL. △ means that some functions do not work, and ✕ that the plugin does not work. The details of △ and ✕ are also below the table.

Functions that need a connection to another service, and those of paid versions, were not tested.

## Plugins that do not work

| Plugin | Engines | Reason |
|---|---|---|
| Independent Analytics | SQLite, PostgreSQL, Aurora DSQL | Does not work, because it opens its own connection to MySQL instead of using `$wpdb` |

## Plugins with functions that do not work

| Plugin | Engines | What does not work |
|---|---|---|
| MailPoet | Aurora DSQL | The help screen does not work, because it uses a temporary table |
| Booking Package | Aurora DSQL | Copying a calendar does not work, because it uses temporary tables |

## List

### SEO

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Yoast SEO | 29.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| All in One SEO | 5.0.7 | Functions | ✅ | ✅ | ✅ | ✅ |
| Rank Math SEO | 1.0.285 | Functions | ✅ | ✅ | ✅ | ✅ |
| ACF Content Analysis for Yoast SEO | 3.2 | Functions | ✅ | ✅ | ✅ | ✅ |
| SEO SIMPLE PACK | 3.7.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| XML Sitemap Generator for Google | 4.1.26 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP Sitemap Page | 1.9.6 | Screens | ✅ | ✅ | ✅ | ✅ |
| Breadcrumb NavXT | 7.5.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| Custom Permalinks | 3.4.1 | Functions | ✅ | ✅ | ✅ | ✅ |

### Custom fields and post types

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Advanced Custom Fields | 6.8.13.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| Secure Custom Fields | 6.9.14 | Functions | ✅ | ✅ | ✅ | ✅ |
| Advanced Custom Fields: Extended | 0.9.3 | Functions | ✅ | ✅ | ✅ | ✅ |
| ACF: Better Search | 4.5.2 | Functions | ✅ | ✅ | ✅ | ✅ |
| Advanced Custom Fields: Font Awesome | 6.2.4 | Functions | ✅ | ✅ | ✅ | ✅ |
| Meta Box | 5.15.7 | Screens | ✅ | ✅ | ✅ | ✅ |
| Pods | 3.3.9.5 | Functions | ✅ | ✅ | ✅ | ✅ |
| Custom Post Type UI | 1.19.3 | Screens | ✅ | ✅ | ✅ | ✅ |
| Admin Columns | 7.1.9 | Screens | ✅ | ✅ | ✅ | ✅ |
| Smart Custom Fields | 5.0.8 | Functions | ✅ | ✅ | ✅ | ✅ |
| Custom Field Template | 2.8.1 | Screens | ✅ | ✅ | ✅ | ✅ |

ACF PRO itself was not tested. With Secure Custom Fields, functions of the same kind (repeater, flexible content, gallery, options pages) were tested too.

### Forms and quizzes

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Contact Form 7 | 6.2.6 | Functions | ✅ | ✅ | ✅ | ✅ |
| Contact Form CFDB7 | 1.4.5 | Functions | ✅ | ✅ | ✅ | ✅ |
| Flamingo | 2.7.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| Advanced CF7 DB | 2.1.8 | Functions | ✅ | ✅ | ✅ | ✅ |
| Contact Form Entries | 1.6.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| WPForms Lite | 2.0.6 | Functions | ✅ | ✅ | ✅ | ✅ |
| Ninja Forms | 3.16.4 | Functions | ✅ | ✅ | ✅ | ✅ |
| Forminator | 1.59.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| Fluent Forms | 7.0.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| Formidable Forms | 7.3 | Functions | ✅ | ✅ | ✅ | ✅ |
| Everest Forms | 3.7.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| SureForms | 2.14.7 | Screens | ✅ | ✅ | ✅ | ✅ |
| MetForm | 4.4.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| Happyforms | 1.26.17 | Screens | ✅ | ✅ | ✅ | ✅ |
| Quiz And Survey Master | 11.3.5 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP-Polls | 3.0.4 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP-PostRatings | 2.0.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| MW WP Form | 5.2.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| Snow Monkey Forms | 13.0.4 | Screens | ✅ | ✅ | ✅ | ✅ |
| Contact Form 7 add confirm | 5.1 | Screens | ✅ | ✅ | ✅ | ✅ |

### Shops and donations

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| WooCommerce | 11.4.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| WooPayments | 11.3.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| WooCommerce Stripe Gateway | 11.3.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| PDF Invoices & Packing Slips for WooCommerce | 6.0.3 | Functions | ✅ | ✅ | ✅ | ✅ |
| Variation Swatches for WooCommerce | 2.7.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| YITH WooCommerce Wishlist | 4.22.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| YITH WooCommerce Ajax Search | 2.31.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| Easy Digital Downloads | 3.7.3.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| GiveWP | 4.21.1.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| Charitable | 1.8.16 | Screens | ✅ | ✅ | ✅ | ✅ |
| Download Monitor | 5.4.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| Welcart e-Commerce | 2.12.12 | Functions | ✅ | ✅ | ✅ | ✅ |
| Japanized for WooCommerce | 3.6.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| Pochipp | 1.21.0 | Screens | ✅ | ✅ | ✅ | ✅ |

### Members, courses, bookings and events

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Ultimate Member | 2.14.4 | Functions | ✅ | ✅ | ✅ | ✅ |
| Members | 3.3.7 | Screens | ✅ | ✅ | ✅ | ✅ |
| User Registration & Membership | 5.3.5 | Screens | ✅ | ✅ | ✅ | ✅ |
| ProfilePress | 4.18.3 | Screens | ✅ | ✅ | ✅ | ✅ |
| Restrict Content | 4.0.8 | Screens | ✅ | ✅ | ✅ | ✅ |
| Simple Membership | 4.9.5 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP-Members | 3.5.8.4 | Screens | ✅ | ✅ | ✅ | ✅ |
| User Role Editor | 4.68 | Screens | ✅ | ✅ | ✅ | ✅ |
| LearnPress | 4.5.2 | Functions | ✅ | ✅ | ✅ | ✅ |
| Tutor LMS | 4.2.5 | Functions | ✅ | ✅ | ✅ | ✅ |
| MasterStudy LMS | 3.7.61 | Screens | ✅ | ✅ | ✅ | ✅ |
| Amelia | 2.4.17 | Screens | ✅ | ✅ | ✅ | ✅ |
| Bookly | 29.3 | Screens | ✅ | ✅ | ✅ | ✅ |
| Booking Calendar | 12.1.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| The Events Calendar | 6.18.7.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| Event Tickets | 5.31.4.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP Job Manager | 2.4.13 | Functions | ✅ | ✅ | ✅ | ✅ |
| Booking Package | 1.7.58 | Functions | ✅ | ✅ | ✅ | △ |
| My Calendar | 3.8.18 | Functions | ✅ | ✅ | ✅ | ✅ |
| Simple Calendar | 4.3.5 | Screens | ✅ | ✅ | ✅ | ✅ |

- **Booking Package** (Aurora DSQL): Copying a calendar does not work, because it uses temporary tables

### Communities and comments

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| BuddyPress | 14.5.7 | Functions | ✅ | ✅ | ✅ | ✅ |
| bbPress | 2.6.25 | Functions | ✅ | ✅ | ✅ | ✅ |
| wpDiscuz | 7.8.1 | Functions | ✅ | ✅ | ✅ | ✅ |

### Mail and marketing

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| MailPoet | 5.48.0 | Functions | ✅ | ✅ | ✅ | △ |
| Newsletter | 9.6.2 | Functions | ✅ | ✅ | ✅ | ✅ |
| FluentCRM | 3.3.7 | Functions | ✅ | ✅ | ✅ | ✅ |
| Icegram Express | 5.9.48 | Functions | ✅ | ✅ | ✅ | ✅ |
| MC4WP | 4.15.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP Mail SMTP | 4.11.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| FluentSMTP | 2.6.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| Post SMTP | 4.0.4 | Screens | ✅ | ✅ | ✅ | ✅ |
| Popup Maker | 1.25.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| Hustle | 7.8.14.7 | Screens | ✅ | ✅ | ✅ | ✅ |
| OptinMonster | 2.18.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| SeedProd | 6.20.14 | Screens | ✅ | ✅ | ✅ | ✅ |

- **MailPoet** (Aurora DSQL): The help screen does not work, because it uses a temporary table

### Building and showing pages

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Elementor | 4.4.4 | Functions | ✅ | ✅ | ✅ | ✅ |
| Essential Addons for Elementor | 6.8.14 | Functions | ✅ | ✅ | ✅ | ✅ |
| SiteOrigin Page Builder | 2.39.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| Spectra | 2.20.10 | Screens | ✅ | ✅ | ✅ | ✅ |
| TablePress | 3.5.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| Ninja Tables | 5.5.4 | Screens | ✅ | ✅ | ✅ | ✅ |
| Smart Slider 3 | 3.5.1.43 | Screens | ✅ | ✅ | ✅ | ✅ |
| MetaSlider | 3.116.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| NextGEN Gallery | 4.8.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| FooGallery | 3.3.48 | Screens | ✅ | ✅ | ✅ | ✅ |
| Modula | 3.0.27 | Screens | ✅ | ✅ | ✅ | ✅ |
| Envira Gallery Lite | 1.18.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP Go Maps | 10.2.08 | Screens | ✅ | ✅ | ✅ | ✅ |
| Strong Testimonials | 3.3.23 | Screens | ✅ | ✅ | ✅ | ✅ |
| Ultimate FAQ | 2.8.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP RSS Aggregator | 5.8.1 | Screens | ✅ | ✅ | ✅ | ✅ |

### Editor and content

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Classic Editor | 1.7.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| Advanced Editor Tools | 5.10.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| AddQuicktag | 2.6.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| Highlighting Code Block | 2.2.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| Snow Monkey Blocks | 26.0.5 | Screens | ✅ | ✅ | ✅ | ✅ |
| Snow Monkey Editor | 13.0.3 | Screens | ✅ | ✅ | ✅ | ✅ |
| VK Blocks | 1.133.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| VK Block Patterns | 1.39.3 | Screens | ✅ | ✅ | ✅ | ✅ |
| VK All in One Expansion Unit | 9.126.5 | Screens | ✅ | ✅ | ✅ | ✅ |
| VK Post Author Display | 1.28.4 | Screens | ✅ | ✅ | ✅ | ✅ |
| Useful Blocks | 1.9.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| Table of Contents Plus | 202609.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| Easy Table of Contents | 2.0.91 | Screens | ✅ | ✅ | ✅ | ✅ |
| Rich Table of Contents | 1.4.5 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP-PageNavi | 3.0.1 | Screens | ✅ | ✅ | ✅ | ✅ |

### Social feeds

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Smash Balloon Instagram Feed | 6.19.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| Smash Balloon Facebook Feed | 4.19.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| Smash Balloon YouTube Feeds | 2.14.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| Smash Balloon Twitter Feeds | 2.14.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| Smash Balloon Reviews Feed | 2.22.0 | Screens | ✅ | ✅ | ✅ | ✅ |

### Analytics

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| WP Statistics | 14.17.3 | Functions | ✅ | ✅ | ✅ | ✅ |
| Matomo Analytics | 5.13.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| Independent Analytics | 2.18.1 | Screens | ✅ | ✕ | ✕ | ✕ |
| Burst Statistics | 3.7.8 | Screens | ✅ | ✅ | ✅ | ✅ |
| Site Kit by Google | 1.194.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| MonsterInsights | 11.3.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP Popular Posts | 7.4.5 | Functions | ✅ | ✅ | ✅ | ✅ |
| Jetpack | 16.5.3 | Screens | ✅ | ✅ | ✅ | ✅ |
| SlimStat Analytics | 6.1.5 | Functions | ✅ | ✅ | ✅ | ✅ |
| Aurora Heatmap | 1.7.3 | Screens | ✅ | ✅ | ✅ | ✅ |

- **Independent Analytics** (SQLite, PostgreSQL, Aurora DSQL): Does not work, because it opens its own connection to MySQL instead of using `$wpdb`

### Security and logs

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Wordfence Security | 9.2.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| Solid Security (Kadence Security Basic) | 10.0.10 | Screens | ✅ | ✅ | ✅ | ✅ |
| All-In-One Security | 5.5.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| Really Simple Security | 9.8.5 | Screens | ✅ | ✅ | ✅ | ✅ |
| Limit Login Attempts Reloaded | 3.4.14 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP Activity Log | 5.7.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| Simple History | 5.39.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| Complianz | 7.5.10 | Screens | ✅ | ✅ | ✅ | ✅ |
| CookieYes | 3.6.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| SiteGuard WP Plugin | 1.8.12 | Functions | ✅ | ✅ | ✅ | ✅ |
| XO Security | 3.11.2 | Functions | ✅ | ✅ | ✅ | ✅ |
| CloudSecure WP Security | 1.4.21 | Functions | ✅ | ✅ | ✅ | ✅ |
| Throws SPAM Away | 3.9 | Functions | ✅ | ✅ | ✅ | ✅ |
| Akismet Anti-spam: Spam Protection | 5.7.2 | Functions | ✅ | ✅ | ✅ | ✅ |

### Languages

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Polylang | 3.9.3 | Functions | ✅ | ✅ | ✅ | ✅ |
| TranslatePress | 3.4.5 | Functions | ✅ | ✅ | ✅ | ✅ |
| Weglot | 6.5.3 | Screens | ✅ | ✅ | ✅ | ✅ |
| Loco Translate | 2.8.11 | Screens | ✅ | ✅ | ✅ | ✅ |
| Bogo | 4.0.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| WP Multibyte Patch | 2.9.4 | Screens | ✅ | ✅ | ✅ | ✅ |

### Search

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| Relevanssi | 4.28.12 | Functions | ✅ | ✅ | ✅ | ✅ |
| VK Filter Search | 2.22.4 | Screens | ✅ | ✅ | ✅ | ✅ |

### Caching and images

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| LiteSpeed Cache | 7.9.5 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP Fastest Cache | 1.5.7 | Screens | ✅ | ✅ | ✅ | ✅ |
| Autoptimize | 3.1.18 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP-Optimize | 4.7.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| Smush | 4.4.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| EWWW Image Optimizer | 8.9.4 | Screens | ✅ | ✅ | ✅ | ✅ |
| Imagify | 2.3.6 | Screens | ✅ | ✅ | ✅ | ✅ |
| ShortPixel Image Optimizer | 6.6.4 | Screens | ✅ | ✅ | ✅ | ✅ |
| Regenerate Thumbnails | 3.1.6 | Screens | ✅ | ✅ | ✅ | ✅ |
| XO Featured Image Tools | 1.15.3 | Screens | ✅ | ✅ | ✅ | ✅ |

### Backups, migration and maintenance

| Plugin | Version | Tested | MySQL | SQLite | PostgreSQL | Aurora DSQL |
|---|---|---|:---:|:---:|:---:|:---:|
| UpdraftPlus | 1.26.17 | Screens | ✅ | ✅ | ✅ | ✅ |
| Duplicator | 5.3.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| BackWPup | 5.7.10 | Screens | ✅ | ✅ | ✅ | ✅ |
| WPvivid Backup | 0.9.141 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP Migrate Lite | 2.7.12 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP All Import | 4.2.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| Advanced Database Cleaner | 4.3.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| Redirection | 5.10.1 | Functions | ✅ | ✅ | ✅ | ✅ |
| Broken Link Checker | 2.4.15.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| Yoast Duplicate Post | 4.7 | Functions | ✅ | ✅ | ✅ | ✅ |
| Code Snippets | 4.2.0 | Functions | ✅ | ✅ | ✅ | ✅ |
| PublishPress | 4.9.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| WP Crontrol | 2.0.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| Query Monitor | 4.2.0 | Screens | ✅ | ✅ | ✅ | ✅ |
| All-in-One WP Migration and Backup | 7.115 | Functions | ✅ | ✅ | ✅ | ✅ |
| Really Simple CSV Importer | 1.3.1 | Screens | ✅ | ✅ | ✅ | ✅ |
| Public Post Preview | 3.1.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| Show Current Template | 0.5.4 | Screens | ✅ | ✅ | ✅ | ✅ |
| Post Types Order | 2.6.2 | Screens | ✅ | ✅ | ✅ | ✅ |
| Intuitive Custom Post Order | 3.2.0 | Functions | ✅ | ✅ | ✅ | ✅ |
