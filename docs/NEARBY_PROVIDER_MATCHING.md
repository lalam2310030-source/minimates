# F12: Nearby provider matching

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
