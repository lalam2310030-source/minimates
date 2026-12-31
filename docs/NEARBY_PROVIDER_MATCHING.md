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


## F12.2: provider nearby open service requests

Prerequisite verified: GitHub PR #25 is merged into develop at `0cd308d`;
F12.2 starts from that commit. Repository inspection found request coordinates
absent from bidding_posts. Existing customer requests are bidding posts, not
catalog bookings. F12.2 uses `BiddingPost::available()`, the original bid form,
`BidService`, unique (post, provider) bid constraint, F4 customer acceptance and
assignment service. No new booking, assignment, notification or acceptance flow
is introduced.

### Customer location choice

The existing create/edit bidding-post form now offers optional public service-area
text and a deliberate service latitude/longitude choice. No browser geolocation,
geocoder, paid map or API key is used. Both coordinates must be supplied together,
within latitude -90..90 and longitude -180..180; coordinate submissions require a
public service area. Omitting coordinates preserves area matching. Clearing both
coordinates removes them while the post is still editable under existing rules.
The normal ownership lock and edit restriction after bids/selection apply.
Coordinates and public area are explicitly assigned from validated owner input,
not added to the mass-assignment list. Coordinate columns are hidden from model
serialization.

Migration `2026_12_28_000001_add_bidding_post_service_location.php` adds nullable
public_service_area VARCHAR(255), service_latitude DECIMAL(9,6) and
service_longitude DECIMAL(9,6) to bidding_posts. Its reverse drops only these
columns. Original location data is retained; no invented coordinates or backfill
are written. Apply the F12.1 migration and this additive migration as a separate
deployment operation before serving the new code. Neither was run on working data
as part of F12.2.

### Provider discovery and privacy

`GET /provider/nearby-requests` is linked from the existing provider navigation.
It reuses auth, provider role and persisted suspension middleware. The existing
active provider policy does not require professional verification; F12.2 does not
invent that requirement or an available-now signal. Requests must be visible,
open, unexpired, dated today or later, unassigned and owned by an active customer.
The provider's saved categories are mandatory; another selected category cannot
expand them. Self-owned requests and all previously bid-on requests, including
withdrawn bids, are excluded. A missing profile or service area yields no matches.

Service-area matching uses literal, case-insensitive phrases. The provider area
must contain the request's public area or vice versa; this is approximate free-text
coverage, not geographic boundary validation. Comma-separated areas are not
interpreted as polygons or geocoded. No radius exists in F12.1, so none is invented.
For legacy requests without a public area, the existing location text can be used
internally for coverage matching, but is never returned by the nearby endpoint;
its label is simply Configured service area match. Broad profile area names work
best. Nearby optional title, area, category and overlapping-budget filters narrow
these results; alternate existing sort options remain available.

When valid coordinates exist on both sides, F12.1's Haversine helper is reused.
Nearest-first ordering uses full computed distance with an ID tie-breaker before
12-row pagination. Missing/invalid request coordinates follow as area matches;
missing/invalid provider coordinates make all eligible matches area matches.
Only rounded whole approximate kilometers enter the Blade view. Straight-line
distance is not driving distance, ETA, emergency response time or acceptance.
Provider centers already have F12.1's coarse two-decimal precision.

The nearby endpoint uses an explicit public projection: request ID, category,
public service area, budget, date and rounded distance. Customer names, phone,
email, raw coordinates, legacy addresses, titles and descriptions are not passed
to the nearby view. Responses are private/no-store with no-referrer. Public area
text is deliberately published by the customer; the form instructs them to keep
exact addresses and contact details out of public fields. Existing provider task
and proposal pages use a new public area when present; legacy authorization and
legacy detail visibility remain as before. This feature does not parse or redact
personal data that a customer voluntarily enters in public free text.

### Query behavior and checks

Eligibility runs in SQL before distance ordering and LIMIT/OFFSET pagination; no
full request collection is hydrated in PHP. MariaDB uses a safely bound clamped
SQL Haversine expression added to the existing distance helper, sharing its Earth
radius. SQLite in this PHP build lacks native trigonometry, so its connection
registers a function that invokes the existing PHP helper; sorting/pagination still
run in SQLite. An isolated test also executes the MariaDB-form expression using
SQLite-registered math functions and checks it against the PHP helper for ordinary,
dateline and antipodal cases. This does not claim native MariaDB integration QA.
Text coverage and trigonometric ranking may still scan the filtered set; large
request volumes may benefit from future spatial indexing.

Focused tests cover eligibility, precise order, cross-page ranking, prior bids,
withdrawn bids, assignment exclusion, fallback, malformed/out-of-range/partial
coordinates, privacy projections, customer ownership/edit/removal, role and
suspension restrictions, migration reversal, query limits, SQL/helper agreement,
and the normal submit-bid/customer-acceptance path.
Browser/responsive status: **BLOCKED** (not run).


F12.2 final results:

- `php artisan test --filter=NearbyRequestsTest`: **9 passed / 83 assertions**.
- `composer check`: **437 passed / 4,162 assertions**, Composer strict validation,
  279 PHP/project asset checks, Blade compilation and Pint passed.
- `git diff --check`: passed.
- All automated database tests ran on forced in-memory SQLite from phpunit.xml.
  No QA data, migrations, resets or seeders ran against working minimates_db.
- Browser/responsive: **BLOCKED** (not run). Native MariaDB integration was not
  run; the SQL expression was checked in the isolated test environment as above.

## F12.3: customer-to-provider invitations

On Find providers, a customer chooses one of their eligible open bidding posts.
Only providers matching that request under F12.2's active account, category,
service-area, deadline, date, moderation, assignment and prior-bid rules receive
an Invite to bid action. Server-side ownership and eligibility checks run again
under the post lock when the form is submitted. The invitation is a request to
review and optionally submit a proposal, not a booking or availability claim.

Each post/provider pair has one historical invitation record, protected by a
database unique key. States are pending, accepted, declined and cancelled.
Pending invitations can be cancelled by the owning customer or accepted/declined
by the addressed provider while the request remains eligible. Closed or overdue
pending/accepted invitations display as expired without rewriting their recorded
state. Declined, cancelled and expired invitations cannot be reactivated or sent
again for the same pair. Repeated submissions receive a clear validation error.
There are no invitation emails or SMS: this branch uses the provider dashboard
inbox and the existing on-page status messages.

Accepting means only that a provider is interested in reviewing or bidding.
It opens the existing proposal form, which retains its commission terms,
deadline checks, unique bid constraint and validation. A customer must still
accept a submitted bid through F4 before an assignment is created. Find tasks
and nearby discovery continue to work independently of invitations.

The provider inbox passes only request ID, category, public area (or a generic
legacy-area label), budget, preferred date and invitation status to the view.
Customer contact details, private address, description and raw coordinates are
excluded. Responses are private/no-store with no-referrer. As in F12.2, customers
must keep contact details out of the deliberately public area field.

Deployment: apply the additive `2026_12_31_000000_create_provider_invitations_table.php`
migration before serving F12.3. It uses restricted foreign keys and a unique
post/provider pair. Rollback is blocked while history exists; preserve and review
those records before a deliberate rollback. The migration was verified only by
the isolated test database, not run against the working database.

## F12.4: Provider-declared working schedules

Providers manage a private weekly schedule from the Working schedule dashboard
page. Each weekday accepts up to 12 same-day, non-overlapping `HH:MM-HH:MM`
intervals; adjacent intervals are allowed. Blank weekdays are non-working days.
Providers may list up to 50 full-day unavailable dates, which override the
recurring weekly pattern. There is no date-specific available override in this
MVP. Saving replaces only the signed-in Provider's schedule in one transaction
after validation. A provider row lock serializes simultaneous replacements;
database uniqueness protects duplicate starts and unavailable dates. Portable
SQL cannot enforce arbitrary interval non-overlap, so server validation handles
that rule. MariaDB also checks weekday range and start-before-end at the table.

Times are Bangladesh local wall-clock times (`Asia/Dhaka`, UTC+6). Weekly hours
are stored in SQL `TIME` columns, exceptions in `DATE`, and the Customer request
has two optional `TIME` columns. Customers must enter both start and end, with
start before end on the same service date, or leave both blank. Existing posts
without times remain valid. Existing service-date and bidding-deadline rules
remain in place. No overnight windows or calendar integrations are supported.

The Customer's Find providers page compares only an owned, eligible open post
with Providers eligible under F12.2. A full-day unavailable exception yields
`Schedule conflict`. Otherwise the requested window must fit wholly inside one
weekly interval to show `Schedule matches`; a time mismatch shows `Schedule
conflict`. Without a request time window, any interval on that weekday shows
`Schedule matches (date only)`. No interval on that weekday shows `No schedule
match for this date`; no declared schedule shows `Availability not provided`.
Providers without schedules remain in the normal area/category/distance results.
No raw weekly intervals, exception dates, private notes, precise coordinates or
Customer addresses enter the public match summary. Existing matching, area
fallback, distance ordering and invitation actions remain independent.

Schedules are self-declared and can change. A match is not live availability,
travel time, a reservation or a capacity guarantee. It does not send an
invitation, create a bid, accept a bid or assign a Provider. Participants must
confirm through the existing invitation, proposal and Customer selection flow.

Deployment: apply the additive
`2026_12_31_000001_add_provider_schedules.php` migration after F12.1, F12.2
and F12.3 migrations. It adds nullable request time columns and two schedule
tables with restricted Provider foreign keys. No existing records are modified.
Rollback refuses to discard populated schedule tables or request time windows. Migration behavior was
tested only in isolated in-memory SQLite; the recovered working database was
not migrated or used for QA. Browser/responsive verification is **BLOCKED**.
