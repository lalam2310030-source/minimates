# Shared dashboard theme

The customer dashboard, provider dashboard and administrator workspace load
`public/assets/css/features/dashboard-theme/dashboard-theme.css`. It provides a
shared lavender-gray page background, mint accents, white rounded panels, soft
shadows, consistent form controls and visible keyboard focus. The styling is
scoped by the `dashboard-workspace` body class. Public landing, catalog and
authentication pages do not load this stylesheet.

At widths of 900px and below, customer and provider navigation becomes an
off-canvas panel. The header Menu button exposes its state with `aria-expanded`;
Escape, selecting a navigation link or activating the backdrop closes the panel.
The existing administrator menu script remains responsible for administrator
navigation. Reduced-motion preferences disable the added transitions.

The supplied Sedap archive was not present in the provided attachment directory,
so this implementation uses the visual description in the request and adds no
third-party assets or dependencies.

Verification: `npm run build`, `composer check` and `node --check
public/assets/js/shared/interface.js` passed. Automated feature tests run against
the configured isolated SQLite database. A responsive browser check was blocked:
no Playwright or Puppeteer package is installed, and the available browser test
scripts use a running application and database setup that was not safe to point
at the working database.
