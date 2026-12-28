# F12: Nearby provider matching

The F12 section records the original area-only implementation. See F12.1 below
for the current optional distance-ranking behavior.

F12 adds a customer-only provider discovery page at `/customer/providers` and a
link from the existing service catalog. It filters real `provider_profiles` by
their saved category list and, when entered, a literal substring of the provider's
configured service area. Results include active provider accounts only and are
paginated. Existing discovery and sample catalog behavior remain available.

The current schema stores provider service areas as free text. It has no customer
saved addresses, coordinates, provider coverage radius or current availability
records. F12 therefore labels a location result as an **area match**, does not
calculate or sort by distance, and does not offer an “Available now” filter. With
no area selected, category matching (or all active provider profiles) is retained.
No browser geolocation, external map/geocoding service or API key is used. There
is no migration and no location data is added or fabricated.

The area filter compares the customer-entered area against the provider's broad
configured service-area text. The customer address is not saved or shown to
providers. Provider home addresses and coordinates are not stored or returned.
An area match does not indicate travel distance or arrival time.

Existing provider verification is managed as a separate workflow and is not an
eligibility requirement for provider profile discovery, provider bidding or the
current unassigned booking request flow. Discovery excludes suspended/inactive
accounts and non-provider accounts. The current booking flow does not book a
selected provider, and the application has no public provider profile page; F12
states those limits rather than implying assignment.

## Checks

Focused automated coverage is in `tests/Feature/ProviderMatching` and covers
category/area matching, inactive and suspended exclusion, the existing
verification policy, missing location labels, authorization, and malformed
filters.

- `composer check`: passed, 421 tests / 4,031 assertions, strict Composer
  validation, project PHP/assets checks, Blade compilation and Pint.
- F12 tests use the in-memory SQLite environment configured by `phpunit.xml`;
  no working database or QA records were used.
- Browser/responsive status: **BLOCKED**. No F12 browser/responsive run was
  performed.


## F12.1: straight-line distance ranking

F12 was merged in PR #24; its original behavior is area matching only. F12.1
extends that flow with optional distance ranking. Inspection of the develop
schema and models found no coordinate columns or saved-address model, service
radius, or reliable live availability. Verification remains a separate admin
workflow, not an existing discovery/bid acceptance gate. Active provider role
checks and the existing suspension middleware remain in force.

Providers can deliberately save a public service-area center in their own
professional profile. Server validation requires a pair, latitude within -90..90
and longitude within -180..180. Values are rounded to two decimal places before
storage, approximately kilometer precision, with longitude precision varying by
latitude. They are hidden from model serialization and never printed on customer
cards. They are not mass assignable; the authenticated owner's validated profile
update explicitly writes them. Clear both fields to remove the location.

Customers can deliberately enter service coordinates on the matching form.
No browser geolocation is called, so declining or not granting location permission
requires no special action: leave both fields blank and use area matching.
Coordinates are not persisted to customer profiles or shared with providers.
They are GET search parameters and may occur in browser history and server access
logs; the form warns against sharing the URL. Responses use private/no-store and
no-referrer headers. Application operators should restrict access to request logs.

Distance searches require an area name. Existing category and literal service-area
filters and active provider eligibility run first. No new radius policy is
invented. Eligible profiles with coordinates are sorted by Haversine distance,
then area and ID for ties, before pagination; profiles without coordinates follow
as area matches. Customer cards display whole rounded approximate kilometers,
including 0 km for nearby approximate centers. This is straight-line distance,
not road distance, current availability, emergency response or an ETA. No paid
services, maps, geocoding, or API keys are needed. Providers must opt in with real
service-center coordinates before distance results can appear. No backfill occurs.

The ranking implementation computes the filtered eligible set in PHP for portable
SQLite/MariaDB behavior. It uses memory proportional to that set; a larger catalog
may require database distance ordering or spatial indexing later.

### Booking gap and smallest compatible follow-up

This provides area matching and straight-line nearest-first ranking. It does not
provide a complete selected-provider booking path. Existing catalog bookings save
sample-provider snapshots. Real assignments are created only when a customer
accepts a submitted bid on their own bidding post. A compatible future extension
is an invitation linking an owned bidding post to a discovered provider, allowing
that provider to submit a normal bid. The customer would then use existing F4
acceptance; discovery must not create assignments or auto-accept a bid.

### Migration and checks

`2026_12_28_000000_add_provider_service_coordinates.php` adds two nullable decimal
columns on provider_profiles. Existing records stay null. Its down method drops
only these new columns. Deployment requires the additive migration before serving
the new code; no working database migration was run during implementation.

Focused tests cover Haversine known values/boundaries, nearest ordering across
pagination, category/area/account exclusion, omitted location fallback, validation,
owner-only updates, stored precision, output privacy, removal and reversal.
Browser/responsive checks remain **BLOCKED**; no browser run was performed.

A read-only working-schema inspection was blocked by an unavailable database
server. The absence of prior coordinate fields is established from repository
migrations/models; unmanaged working database columns could not be verified.

F12.1 final `composer check`: **passed**, 428 tests / 4,079 assertions, including
existing booking, bid acceptance and role authorization regressions; Composer
validation, project PHP/assets checks, Blade compilation and Pint all passed.
Tests used forced in-memory SQLite; no working database QA records were written.
