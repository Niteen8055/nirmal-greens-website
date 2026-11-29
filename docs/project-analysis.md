    # Nirmal Greens Frontend: Project Analysis

    Date: 19 November 2026
    Branch: `feature/frontend-imp`

    ## 1. Summary

    The repository currently contains the marketing homepage for Nirmal Greens, a
    Bengaluru microgreens subscription business. It is a server-rendered PHP page
    with Bootstrap 5, SCSS compiled by Gulp, and vanilla JavaScript.

    The homepage is complete and visually finished: hero, benefits, process,
    microgreens grid, subscription plans, recipes, final call to action, footer,
    preloader, and scroll progress. Product, cart, checkout, authentication, and
    payment flows are not implemented.

    `plan.md` describes a Laravel 13 backend, but the `backend/` directory is
    absent from the working tree. Git tracks those files as deleted (uncommitted).
    Only the PHP frontend exists on disk.

    ## 2. Technology stack

    | Layer | Technology |
    |---|---|
    | Page rendering | PHP 8 templates, no framework |
    | CSS framework | Bootstrap 5.3.8, copied into `dist/vendor/bootstrap` |
    | Styling | SCSS modules compiled with Dart Sass |
    | Build | Gulp 5, `gulp-sass`, `gulp-clean-css`, `gulp-terser` |
    | Development server | PHP built-in server (`php -S 127.0.0.1:8000`) proxied by BrowserSync |
    | Scripting | Vanilla JavaScript (IIFE) |
    | Package manager | npm |

    No Composer, Laravel, database, API, test runner, or linter is configured in
    this working tree.

    ## 3. Build and run commands

    ```bash
    npm install
    npm run build   # compile CSS, minify JS, copy Bootstrap
    npm run watch   # build, then rebuild on source changes
    npm run dev     # build, start PHP server on port 8000, open BrowserSync
    ```

    `npm test` is a stub and exits with an error.

    Build output:

    - `dist/css/app.css` from `src/scss/app.scss`
    - `dist/js/app.js` from `src/js/app.js`
    - `dist/vendor/bootstrap/*` from `node_modules/bootstrap`

    `dist/` is listed in `.gitignore`, so a production deployment must run the
    build. The current `dist/css/app.css` is newer than the SCSS sources and
    contains the latest hero work.

    ## 4. Directory layout

    ```text
    index.php                 Homepage entry point
    includes/
    head.php                Doctype, head, opening body tag
    preloader.php           Global loading overlay
    header.php              Sticky navigation, search, cart link
    footer.php              Empty placeholder (unused)
    scripts.php             Bootstrap and app scripts, closing tags
    sections/
    hero.php                Main hero and four-week tray tracker
    benefits.php            Five benefit items
    how-it-works.php        Four process steps
    microgreens.php         Six variety cards
    subscriptions.php       Three plan cards
    recipes.php             Five recipe cards
    cta.php                 Closing call to action
    footer.php              Real footer markup
    src/scss/
    app.scss                Single entry point
    abstracts/              Variables, empty mixins/functions
    base/                   Reset, typography, global
    components/             Buttons, cards, preloader, scroll progress
    components/homepage/    Per-section styles
    layout/                 Header, footer, container
    src/js/app.js             Reveal animations, scroll progress, preloader
    img/                      Brand logo and homepage artwork
    dist/                     Generated assets (ignored by Git)
    ```

    ## 5. Request flow

    1. `index.php` includes `includes/head.php`, `preloader.php`, and `header.php`.
    2. Each homepage section in `sections/` is included in order inside `<main>`.
    3. A floating scroll-progress button is rendered after `<main>`.
    4. `sections/footer.php` and `includes/scripts.php` close the page.

    All paths are absolute (`/dist/...`, `/img/...`), so the site must be served
    from the domain root or a web server alias that preserves those paths.

    ## 6. Homepage sections

    | Section | Anchor | Content |
    |---|---|---|
    | Hero | `#home` | Headline, description, two CTAs, trust points, responsive hero images, four-week subscription tracker |
    | Benefits | none | Five items: freshly harvested, controlled environment, convenient delivery, nutrition-led, trusted quality |
    | How It Works | `#how-it-works` | We Grow, We Bring, We Harvest, You Enjoy |
    | Microgreens | `#microgreens` | Broccoli, Pink Radish, Mustard, Fenugreek, Sunflower, Spinach |
    | Subscriptions | `#subscriptions` | Nirmal Basics 50 g ₹1,499, Nirmal Health 100 g ₹2,499, Nirmal Personalized 200 g ₹3,499 |
    | Recipes | `#recipes` | Salad bowl, avocado toast, smoothie, sandwich, wrap |
    | Final CTA | `#final-cta` | Subscribe and shop buttons |
    | Footer | `#site-footer` | Brand, quick links, support links, newsletter form, policies |

    The subscription prices and plan names match `plan.md`. The variety list does
    not: the page shows Spinach, while `plan.md` notes the UI should use Radish
    (this is already listed as an open client question).

    ## 7. Navigation and links

    Header and footer link to `#about`, `#contact`, `#faq`, `#shipping`, `#returns`,
    `#subscription-help`, `#track-order`, `#privacy`, `#terms`, and `#cookies`.

    No elements with those IDs exist. These links currently do nothing. All
    subscription and shop CTAs point to `#subscriptions`; no product or checkout
    route exists.

    The search form submits `GET /` with a `q` parameter, but no handler reads it.
    The newsletter form uses `action="#"` and has no backend.

    ## 8. Styling system

    - Primary green `#297536`, secondary green `#253300`, background white.
    - Headings use a serif stack; body text uses a Segoe UI/Helvetica/Arial stack.
    - Base font size is 16 px, raised to 17 px at 1200 px and above.
    - Spacing, radius, and transition values are centralized in
    `src/scss/abstracts/_variables.scss`.
    - `_mixins.scss` and `_functions.scss` are placeholders with no content.
    - `_buttons.scss`, `_cards.scss`, and `_container.scss` are effectively empty;
    section styles own their own buttons and cards.
    - Responsive breakpoints follow Bootstrap values, with `prefers-reduced-motion`
    overrides in each animated section.
    - Bootstrap is used for grid, navbar collapse, and utility classes.

    ## 9. JavaScript behavior

    `src/js/app.js` is a single IIFE with three independent features:

    1. **Scroll reveal.** Elements marked `data-reveal` fade in via
    `IntersectionObserver` at 15% visibility. Disabled for reduced motion or
    missing observer support.
    2. **Scroll progress.** A fixed circular indicator shows page scroll
    percentage, updates on `scroll`/`resize` through `requestAnimationFrame`,
    and scrolls back to top on click.
    3. **Preloader.** Simulates progress, completes on `window.load`, and has a
    1400 ms fail-safe. Removes itself after a 420 ms fade, or immediately when
    reduced motion is set.

    The script uses defensive checks for missing elements and early-returns if the
    preloader is absent. There are no dependencies and no build-time transpilation
    beyond minification.

    ## 10. Assets

    - 41 files under `img/` (about 46 MB total).
    - Hero images are art-directed with `<picture>`: mobile WebP, tablet WebP, and
    desktop WebP.
    - Hero tray images are transparent WebP files layered over CSS.
    - Section artwork is PNG; several large above-the-fold images use
    `loading="eager"` and synchronous decoding.
    - Brand logo: `img/nirmal-greens-logo.png`.
    - `img/home/hero/subscription_tracker.png` exists but is intentionally replaced
    by HTML/CSS trays to avoid a baked-in checkerboard background.

    ## 11. Accessibility and SEO observations

    Implemented:

    - Semantic landmarks (`header`, `nav`, `main`, `section`, `footer`).
    - Labelled sections via `aria-labelledby` or `aria-label`.
    - Decorative images use empty `alt` and `aria-hidden`.
    - Visible focus and reduced-motion handling are present in section styles.
    - Skip-to-content is not obvious from the markup review; `#main-content`
    exists, but no skip link was found.

    Missing:

    - `<meta name="description">`, Open Graph tags, Twitter cards, canonical URL.
    - Favicon and web app manifest.
    - Structured data (`LocalBusiness`, `Product`, `Offer`).
    - A skip link before the header.
    - Localized or client-side form validation beyond native `required`.

    ## 12. Backend status

    `plan.md` specifies a Laravel 13 API with domain-driven contexts (Catalog,
    Customer, Subscription, Scheduling, Fulfilment, Billing, Notification), email
    OTP authentication, Razorpay subscriptions, and a Filament admin panel.

    Current repository state:

    - `backend/` is not present in the working tree.
    - `git status` reports every `backend/*` file as deleted.
    - Recent commits reference catalog and scheduling backend work.
    - `AGENTS.md` still instructs contributors to follow `backend/AGENTS.md`,
    which no longer exists.

    Do not restore or delete these files without the owner's decision. The deletion
    is uncommitted and may be intentional.

    ## 13. Risks and gaps

    | Severity | Finding |
    |---|---|
    | High | `backend/` tracked files are deleted in the working tree; the Laravel plan cannot be verified from this checkout. |
    | Medium | Navigation and footer links target missing anchors and dead sections. |
    | Medium | No end-to-end product flow: all CTAs only jump to the plans section. |
    | Medium | SEO metadata, favicon, canonical URL, and structured data are absent. |
    | Medium | Forms (search, newsletter) have no handlers and no backend. |
    | Low | `includes/footer.php` is an empty unused placeholder while the real footer is `sections/footer.php`; easy to edit the wrong file. |
    | Low | Empty SCSS partials (`_mixins`, `_buttons`, `_cards`, `_container`) add structure with no content. |
    | Low | No automated tests, linting, or CI for the frontend. |
    | Low | Some above-the-fold PNG artwork is heavy; only hero images use WebP and responsive sources. |

    ## 14. Recommended next steps

    1. Decide the status of `backend/` before frontend work continues.
    2. Replace dead navigation and footer anchors with real pages or remove them.
    3. Add SEO metadata, favicon, Open Graph tags, and canonical URL.
    4. Agree the canonical variety list (Spinach vs Radish) and update the catalog.
    5. Build the product/subscription selection flow and connect CTAs to it.
    6. Add cart, checkout, authentication, and Razorpay integration per `plan.md`.
    7. Add a frontend smoke test or at least an HTML/link checker in CI.
    8. Rebuild and verify `dist/` on every deployment.

    ## 15. Verification performed

    - Read `plan.md`, `README.md`, `AGENTS.md`, `package.json`, `gulpfile.js`, and
    all PHP includes and sections.
    - Read the full JavaScript entry point and SCSS variables, entry point, and
    global styles.
    - Listed all non-generated project files.
    - Checked Git status and ignored paths.
    - Confirmed dead anchors by searching for matching element IDs.
    - No build, test, or browser run was performed for this analysis.
