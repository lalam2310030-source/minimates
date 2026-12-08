# Immersive MiniMates website

Implemented on `feature/immersive-website-redesign`, based on integration commit
`16811c6` from `origin/develop`. F1 landing, F2 registration, F3 authentication,
booking, provider tasks, administration, payments, MiniPay and mandatory provider
commission settlement were already integrated at that point.

## Design and scope

The public website follows the supplied reference's oversized editorial type,
red/black/off-white palette, alternating full-width panels, dimensional objects,
large service numbers and a continuous ribbon. All vector illustrations are
original inline SVGs: a metallic home, cleaning bottle, AC unit, wrench and plug.
No reference-company assets, 3D models, fabricated ratings or testimonials are used.

The page includes sticky navigation, a cinematic hero, about section, category
index, four service presentations, actual workflow explanation, six featured
catalog entries, customer/provider calls to action and a footer. Unavailable
contact details and policy pages are omitted. Existing service photographs are
reused with lazy loading and fixed aspect ratios.

The existing catalog is configured sample data in `config/catalog.php`, **not a
live service/provider listing database**. Categories, service IDs, descriptions,
images and prices come from that existing source. Prices are explicitly labelled
as samples; there are no claims about verified providers, ratings or customer
counts. Live database-backed featured providers are a separate dependency. An
empty catalog has an explicit empty state. No database or business logic was added.

The registration provider CTA selects the existing provider radio option through
`account_type=provider`. Server validation and previously entered form values
retain precedence. Role-specific dashboard URLs come from `AccountDestination`.
Authentication fields, CSRF, validation, hashing, throttles, intended redirects,
logout, account middleware and the existing form-switch/password scripts remain.
Dashboards, booking/payment controllers, wallets and financial forms were not edited.

## File map

New files:

- `resources/views/components/landing/`: navigation, hero, introduction, services,
  service-panel, object, ribbon, how-it-works, featured-services, call-to-action
  and footer Blade partials.
- `resources/js/landing/index.js`: motion entry point and lifecycle management.
- `resources/js/landing/ribbon-animation.js`: connected SVG geometry and drawing.
- `resources/js/landing/scroll-controller.js`: navigation, keyboard and header behavior.
- `public/assets/css/landing/tokens.css`: colors, locally hosted typeface, spacing,
  section padding, navigation height and motion tokens.
- `public/assets/css/landing/auth-theme.css` and `catalog-theme.css`: scoped
  authentication and public-discovery visual integration.
- `public/assets/fonts/manrope-latin-variable.woff2` and `Manrope-OFL.txt`:
  licensed self-hosted variable Manrope font and its SIL Open Font License.
- `package.json`, `package-lock.json`, `tools/build-frontend.mjs`: reproducible
  dependency installation and production asset bundling.
- `tests/Browser/landing.cjs`: browser regression checks using Chrome CDP.
- This document and `docs/screenshots/immersive/`: review evidence.

Modified files:

- `resources/views/features/home/index.blade.php`: semantic component-based landing shell.
- `public/assets/css/features/home/home.css`: responsive landing presentation.
- `public/assets/js/features/home/home.js`: generated, minified GSAP production bundle.
- `resources/views/components/assets.blade.php`: local typography for the redesigned
  public/auth pages and catalog-only theme; dashboard font loading stays intact.
- `resources/views/layouts/auth.blade.php`: load the scoped authentication design.
- `resources/views/features/registration/index.blade.php`: provider preselection.
- `tests/Feature/Home/HomePageTest.php`: landing links, three account roles,
  empty catalog and provider-CTA validation-state regressions.
- `.github/workflows/tests.yml`: locked npm install, production build and generated
  asset reproducibility check alongside the existing PHP and JS checks.
- `README.md`: frontend setup and redesign documentation link.

## Dependencies and build

Locked installed versions: GSAP **3.15.1**, `@fontsource-variable/manrope`
**5.3.2**, and build-only esbuild **0.28.2**. No Lenis, Three.js, WebGL or
additional browser automation package is needed. `npm audit` reports zero
vulnerabilities after upgrading esbuild during implementation.

```sh
npm ci
npm run build
```

The build bundles GSAP/ScrollTrigger locally and copies the licensed font. Built
assets are committed because XAMPP serves the existing `public/assets` structure;
no Vite server or Node runtime is needed to serve the Laravel site. Generated
bundle changes must accompany animation-source changes. CI rebuilds and verifies
the committed output. Public pages make no font or animation CDN requests.

## Animation architecture

One decorative, pointer-transparent SVG path runs through the landing page. Its
connection points use actual section offsets/heights, preserving continuity when
content changes. `getTotalLength()`, `stroke-dasharray` and `stroke-dashoffset`
map ScrollTrigger progress directly to the ribbon reveal in both directions.
The direct mapping avoids a second playhead drifting during resize or reversal.
The dimensional stroke uses a gradient. Text/buttons sit above the decorative
layer, while objects appear in front of the ribbon.

`gsap.matchMedia()` separates desktop/mobile behavior and reduced motion. GSAP
timelines coordinate hero text and CTA entrance; ScrollTrigger animates headings,
process steps, service numbers, masked card images and scrubbed object rotation
and translation. Mobile uses a thinner ribbon in a narrow right-hand lane and
shorter object movement. No sections are pinned. Native scrolling retains anchor,
touch, keyboard and browser-history behavior.

ResizeObserver refreshes on content-size changes; font readiness and ScrollTrigger
refresh events recalculate geometry. The animation module guards initialization,
disconnects its observer and kills media contexts/triggers on page exit, and
reinitializes on a restored browser-history page. Reduced motion shows the full
static ribbon, and content is visible before JavaScript runs. The mobile menu is
progressively enhanced, so its links remain visible if JavaScript is unavailable.

GSAP API behavior was checked against the official
[ScrollTrigger](https://gsap.com/docs/v3/Plugins/ScrollTrigger/) and
[matchMedia](https://gsap.com/docs/v3/GSAP/gsap.matchMedia()/) documentation.

## Verification

Completed on December 7, 2026 in the local Windows/XAMPP workspace:

| Check | Actual result |
| --- | --- |
| `php artisan test --compact` | 412 passed, 3,959 assertions, 52.59 seconds |
| `php tools/check-project.php` | 267 PHP files, feature assets and configured images passed |
| `composer validate --strict` | Passed |
| `php artisan view:cache` | Passed |
| `php vendor/bin/pint --test` | Passed |
| `php artisan route:list --except-vendor --json` | Succeeded; route declarations unchanged |
| `npm run build` | Passed |
| All public JavaScript `node --check` | Passed |
| `npm audit --omit=dev` | Zero vulnerabilities |
| `npm run test:browser` | Passed in headless Chrome using CDP |
| `git diff --check` | Passed |

Browser checks cover widths 360, 390, 768, 1024, 1440 and 1920; all major sections
without horizontal overflow; 16 service/category URLs returning HTTP 200; local
anchor targets; a single connected ribbon; forward/backward ribbon progress;
menu open/close, Escape focus return and anchor dismissal; static reduced-motion
output; no-JavaScript navigation/content; CSRF fields; password visibility;
provider preselection; and customer defaults. Browser exceptions and failed
script, stylesheet, image and font requests were absent. Backend regression
tests cover authentication, role authorization, booking, administration, task
progress, MiniPay, cash payments, refunds and commission integrity.

Screenshots were captured and visually reviewed. The final screenshots and exact
browser measurement output are saved in [the evidence folder](screenshots/immersive/).

![Desktop hero](screenshots/immersive/desktop-hero.webp)
![Service presentation](screenshots/immersive/desktop-service.webp)
![Mobile hero](screenshots/immersive/mobile-hero.webp)
![Desktop authentication](screenshots/immersive/desktop-login.webp)

### Repeat browser checks

Start a separate local Laravel server on `127.0.0.1:8110` and a disposable headless
Chrome instance exposing CDP on `127.0.0.1:9360`. Use a dedicated Chrome user-data
directory, never your regular browser profile. Run `npm run test:browser`.
Optional environment variables are `LANDING_BASE_URL` and `CHROME_DEBUG_URL`.
Outputs go to the ignored `storage/app/private/landing-qa/` directory. The test
uses public GET requests and does not create accounts or change database records.

### Performance and verification limits

The checked-in `browser-results.json` records one desktop local-loopback run with
browser cache disabled and no CPU/network throttling. Its resource totals cover
the initial viewport, not all lazy-loaded images. These are local lab observations,
not field Core Web Vitals or a Lighthouse score. INP, hosted/mobile-device
performance, Safari and Firefox were not measured. Physical touch devices and
assistive technology were not manually tested. The original supplied recording
was available as a screenshot sequence; visual principles were recreated from
those frames and the written brief.

That run recorded LCP **240 ms**, CLS **0**, and **165,522 bytes** across five
initial subresources (excluding the HTML document and later lazy-loaded images).

No live provider directory was introduced. The existing payment system remains
simulated, as the process copy states. Existing sample catalog image formats were
preserved; the new illustrations are inline vectors, the font is WOFF2, and review
screenshots are WebP. The legacy `config/home.php` remains available for existing
integrations, while the new presentation copy lives in the landing partials.

GitHub delivery uses a feature branch and a review pull request targeting `develop`;
there is no automatic merge or production deployment.
