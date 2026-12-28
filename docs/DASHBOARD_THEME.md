# Shared dashboard theme

All authenticated customer, provider and administrator page layouts load
`public/assets/css/features/dashboard-theme/dashboard-theme.css` after their
feature CSS. It supplies a lavender-gray canvas, white rounded surfaces, mint
accents, shared form controls, visible focus styles and responsive spacing. Its
color tokens also replace the old navy booking tokens and beige shared catalog
tokens inside authenticated workspaces, while page layouts and status colors
remain feature-owned. `mmAsset()` adds the file modification timestamp to this
stylesheet URL for cache busting.

At widths of 900px and below, customer and provider navigation opens in an
off-canvas panel. The topbar Menu button exposes state with `aria-expanded`;
Escape, choosing a navigation link or activating the backdrop closes the panel.
The existing administrator menu script continues to control admin navigation.
Reduced-motion preferences disable the added transitions.

## Route and view coverage

`php artisan route:list --json` contained 82 authenticated GET route entries at
the time of this audit: 37 administrator, 21 provider, 23 customer/member and
one authenticated evidence-download route. Route aliases and parameterized
details are listed as separate entries.

| Role and route entries | Blade view(s) | Layout or shell |
| --- | --- | --- |
| Customer: `/customer/assignments/{assignment}`, `/customer/assignments/{assignment}/progress` | `features.task-assignment.customer-show`, `features.task-progress.show` | `layouts.customer` |
| Customer: `/customer/bidding-posts`, `/customer/bidding-posts/{post}` | `features.bidding-posts.index`, `features.bidding-posts.show` | Standalone customer shell; `layouts.customer` |
| Customer: `/customer/bidding-posts/{post}/bids`, `/customer/bidding-posts/{post}/bids/{bid}/confirm`, `/customer/bidding-posts/{post}/selection` | `features.bid-acceptance.index`, `.confirm`, `.show` | `layouts.customer` |
| Customer: `/customer/bookings`, `/customer/bookings/create`, `/customer/bookings/{booking}` | `features.booking.index`, `.create`, `.show` | `layouts.customer` |
| Customer: `/customer/dashboard`, `/customer/profile`, `/customer/providers` | `features.dashboard.index`, `features.profile.edit`, `features.provider-matching.index` | Standalone customer shell |
| Customer/member: `/disputes`, `/disputes/create`, `/disputes/{dispute}` | `features.disputes.index`, `.create`, `.show` | `layouts.customer` or `layouts.provider`, selected by authenticated role |
| Customer/member: `/disputes/{dispute}/evidence/{evidence}` | Private evidence download response | File response, not a page |
| Customer: `/payments`, `/payments/{payment}`, `/payments/{payment}/refund`, `/refunds/{refund}` | `features.payments.index`, `.show`, `features.refunds.create`, `.show` | `layouts.customer` |
| Customer/member: `/reports`, `/reports/create` | `features.reports.index`, `.create` | `layouts.customer` or `layouts.provider`, selected by authenticated role |
| Provider: `/provider/assignments`, `/provider/assignments/{assignment}`, `/provider/assignments/{assignment}/progress` | `features.task-assignment.provider-index`, `.provider-show`, `features.task-progress.show` | `layouts.provider` |
| Provider: `/provider/bids`, `/provider/bids/{bid}`, `/provider/tasks/{post}/bid` | `features.provider.bids`, `features.provider-bidding.show`, `.create` | `layouts.provider` |
| Provider: `/provider/commissions`, `/provider/commissions/{obligation}`, `/provider/commissions/{obligation}/attempts/{attempt}`, `/provider/commissions/{obligation}/checkout`, `/provider/commissions/{obligation}/receipt` | `features.provider-commission.index`, `.show`, `.attempt` | `layouts.provider` |
| Provider: `/provider/dashboard`, `/provider/earnings`, `/provider/earnings/{payment}`, `/provider/nearby-requests`, `/provider/payouts`, `/provider/payouts/{payout}`, `/provider/profile`, `/provider/tasks`, `/provider/tasks/{post}`, `/provider/verification` | `features.provider.dashboard`, `features.provider-earnings.index/.show`, `features.provider.nearby`, `features.provider-payouts.index/.show`, `features.provider.profile`, `.tasks`, `.task`, `features.provider-verification.index` | `layouts.provider`, except `features.provider.nearby` uses its standalone shell |
| Admin: `/admin`, `/admin/dashboard`, `/admin/audit` | `features.admin-dashboard.index`, `.audit` | `layouts.admin` |
| Admin: `/admin/analytics`, `/admin/financial-analytics` | `features.admin-analytics.index`, `features.admin-financial-analytics.index` | `layouts.admin` |
| Admin: `/admin/assignments`, `/admin/assignments/{assignment}`, `/admin/bids`, `/admin/bookings`, `/admin/bookings/{booking}`, `/admin/tasks`, `/admin/tasks/{post}` | `features.admin-assignments.index/.show`, `features.admin-tasks.bids`, `features.admin-bookings.index/.show`, `features.admin-tasks.index/.show` | `layouts.admin` |
| Admin: `/admin/customers`, `/admin/customers/{user}`, `/admin/providers`, `/admin/providers/{user}`, `/admin/verification`, `/admin/verification/{verification}` | `features.admin-users.index/.show`, `features.admin-verification.index/.show` | `layouts.admin` |
| Admin: `/admin/disputes`, `/admin/disputes/{dispute}`, `/admin/reports`, `/admin/reports/{report}` | `features.admin-disputes.index/.show`, `features.admin-reports.index/.show` | `layouts.admin` |
| Admin: `/admin/cash-payments`, `/admin/commission`, `/admin/commission-settlements`, `/admin/minipay`, `/admin/minipay/offers`, `/admin/commission-wallet`, `/admin/commissions`, `/admin/commissions/{obligation}`, `/admin/unsettled-assignments` | `features.admin-finance.index`, `features.admin-commissions.wallet/.index/.show` | `layouts.admin` |
| Admin: `/admin/payments`, `/admin/payments/{payment}`, `/admin/payouts`, `/admin/payouts/{payout}`, `/admin/refunds`, `/admin/refunds/{refund}` | `features.admin-payments.index/.show`, `features.admin-payouts.index/.show`, `features.admin-refunds.index/.show` | `layouts.admin` |
| Provider/admin: `/verification/{verification}/evidence` | Private verification evidence download response | File response, not a page |

The catalog routes `/services` and `/services/details` are public. They load the
workspace theme only when a customer is signed in; guest catalog rendering keeps
its existing public styling. The landing page, login, registration and admin
login are intentionally outside the authenticated workspace theme.

The asset review found no inline `style=` color declarations in the workspace
views. The relevant existing stylesheet conflicts and their scoped treatment are:

| Existing stylesheet | Previous workspace colors | Shared-theme treatment |
| --- | --- | --- |
| `public/assets/css/shared/theme.css` | Beige page, navigation and form tokens | Workspace body aliases the old tokens to the shared theme after feature CSS |
| `public/assets/css/landing/catalog-theme.css` | Beige surface and red accent on customer catalog shell | The customer workspace stylesheet loads after it; guest catalog pages do not load the workspace stylesheet |
| `public/assets/css/features/booking/booking.css` | Navy canvas, dark form fields and blue controls | Booking body receives the light workspace tokens and targeted white surfaces/mint focus and action colors |
| `public/assets/css/features/task-progress/task-progress.css` | Navy panels, forms, dialogs and dark text overrides | Progress surfaces, fields and dialogs use shared tokens; lifecycle status colors remain unchanged |
| `public/assets/css/features/admin-dashboard/admin-dashboard.css` | Beige admin sidebar, welcome area, filters and table headings | Shared theme updates those shell/surface colors while keeping admin status pills and validation alerts intact |
| `public/assets/css/features/bid-acceptance/bid-acceptance.css`, `public/assets/css/features/provider-bidding/provider-bidding.css` | Dark proposal cards/dialogs and blue link accents | Targeted dialog/review/link rules use shared white, text and mint tokens; status styles remain feature-specific |

The supplied Sedap archive was not present in the provided attachment directory,
so this implementation uses the visual direction in the request and adds no
third-party assets or dependencies.

Verification uses isolated feature-test databases. The responsive browser check
is BLOCKED because Playwright and Puppeteer are not installed, and the available
browser scripts require a running app setup that was not safe to point at the
working database.
