# Feature flows and code reading order

Comments in the implementation identify the feature and important steps. Start
with its route, then follow the request/controller/action before reading its view.

## Home

1. `CatalogController::home` reads the catalog and `config/home.php`.
2. `features/home/index.blade.php` renders real catalog/request links and editable copy.
3. `home.js` links the image crop and statement to scroll position. Reduced motion uses a static hero.
4. Keyboard-accessible service tabs switch existing panels; no WebGL or model-generation service is needed.

## Authentication

1. `LoginRequest` and `RegistrationRequest` validate their own forms. Both use the shared `NormalizesEmail` concern.
2. `RegistrationController` creates accounts and `LoginController` authenticates credentials; a unique email index guards concurrent registrations. `Auth/Concerns/HashesPasswords.php` enables Laravel's automatic hash conversion through the User model.
3. Login regenerates the session before redirecting. The shared invokable `LogoutController` invalidates the session and rotates the CSRF token.
4. Each feature has its own Blade view, CSS and JavaScript. `layouts/auth.blade.php` and shared auth assets preserve the design and in-place switching, including browser Back/Forward and entered values. Password confirmation belongs to registration; password visibility is shared.
5. Server errors preserve non-secret input and never flash passwords. Only the active feature form and assets are rendered. Switching loads the destination feature on demand.

Both account types can register. Provider registration currently returns to the
public home after login; provider offers and a provider workspace are not built.

## Catalog

1. Read categories/services from `config/catalog.php`.
2. Normalize optional search/category/price/sort query values.
3. Filter and sort in memory, retaining selected filters in navigation links.
4. Service details return 404 for unknown IDs. Gallery buttons switch photographs.

Prices are sample BDT amounts. The Request Booking link opens a customer-only
request form; availability and provider confirmation remain unavailable.

## F1: Customer service booking

1. Open a catalog listing and choose Request Booking. Guests return to the selected
   service form after logging in; provider accounts receive 403.
2. `StoreBookingRequest` validates the catalog ID, today/future calendar date in the
   app timezone, trimmed address, optional notes and submission UUID.
3. `BookingService` resolves the listing again and creates an owned pending record.
   Service/provider names and the amount are server-side snapshots, never browser
   authority. A unique customer-scoped request key makes same-form retries return
   the existing record without inserting or overwriting it.
4. Confirmation shows saved details and explicitly states that provider confirmation
   is unavailable. My Bookings paginates owned records newest first; scoped details
   return 404 for missing/unowned records.
5. The existing dashboard queries immediately include the new request. Its recent
   references link to details, and shared navigation links to the full history.
6. Legacy records remain accessible with explanatory fallbacks for missing request
   details. New nullable columns and a nullable unique key preserve old data.

The form uses normal CSRF-protected POST/Redirect/GET and works without JavaScript.
Shared form code handles loading/repeat clicks; feature JS provides date feedback
and a notes counter. There is no payment, provider acceptance, cancellation or
status update action in F1. See [SERVICE_BOOKING.md](SERVICE_BOOKING.md).

## Dashboard

1. Scope every aggregate and booking query to the signed-in customer.
2. Render totals and the five newest saved booking records.
3. The dashboard script filters only those visible records by status.
4. Suggested service cards reuse the catalog component and its declared CSS dependency.

## Profile

1. `UpdateProfileRequest` checks identity fields and optional password/photo changes.
2. `UpdateProfile` locks the customer and rechecks the current password for sensitive changes.
3. Store the new photo, write allowed attributes and commit the transaction.
4. Remove the new photo on failure; remove an old photo only after success.
5. `ProfileController` refreshes session identity and confirms the update.

Reset changes returns to saved values. A removed/replaced photo must be uploaded
again to restore it; an old password is restored through another verified change.

## Bidding posts

1. `ManageBiddingPostRequest` authorizes customers and validates the requested action.
2. `BiddingPostController::index` restores form values and paginates owned requests.
3. `ManageBiddingPost` locks existing rows and rechecks state before any write.
4. Creation/editing saves request details. Closing/cancelling preserves history.
5. Reopening is allowed only for closed/cancelled requests with a future deadline and no offers.
6. The controller redirects with a specific created/updated/closed/cancelled/reopened message.

| State | Edit | Close/cancel | Reopen |
| --- | --- | --- | --- |
| Open, future deadline, no offers | Yes | Yes | No |
| Open, expired or has offers | No | Yes | No |
| Closed/cancelled, future deadline, no offers | No | No | Yes |
| Closed/cancelled, expired or has offers | No | No | No |

These operations never delete history, accept an offer or create a booking.
