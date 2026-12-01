# Eight golden rules review

This review uses [Shneiderman's eight golden rules](https://www.cs.umd.edu/users/ben/goldenrules.html).
It records implementation evidence and limits, rather than claiming formal usability certification.

| Rule | Implemented behavior | Verification |
| --- | --- | --- |
| Consistency | Shared tokens, controls, navigation, asset loader and error summary; feature-specific assets use predictable paths. | Rendered pages and asset registry checks. |
| Universal usability | Responsive layouts, semantic labels, visible focus, keyboard menus/tabs, Escape dismissal and reduced-motion fallback. | Desktop/narrow browser checks and keyboard interaction checks. |
| Informative feedback | Busy state during submission; field-specific error associations; status labels and booking-filter counts. | Invalid form recovery and browser interaction checks. |
| Closure | Registration confirms account creation; profile and bidding operations redirect to clear success messages. | Authentication/profile/bidding feature tests. |
| Error prevention | Native input constraints plus server validation, role/ownership checks, locked state transitions and confirmations for close/cancel/photo removal. | Rejected values, ownership and state tests. |
| Easy reversal | Reset filters, cancel edits, profile reset, auth Back navigation and conditional reopening of closed/cancelled posts. | Reopen tests and navigation checks. |
| User control | User-initiated submissions and service tabs; confirmations can be declined; no automatic booking or payment; motion preferences respected. | Confirmation cancellation and reduced-motion checks. |
| Reduced memory load | Persistent form labels/hints, retained safe input, visible selected filters and budgets, category navigation and a shared error summary. | Registration recovery and filtered catalog tests. |

Reopening cannot bypass an expired deadline or existing offers. Profile photo
removal has no retained-file undo; the user can upload the file again. Password
and email changes require another verified change to reverse them. These limits
are described in the feature guide and confirmation messages.

The cinematic homepage uses still-image transforms rather than actual 3D camera
motion. The no-motion path retains the content and calls to action. Human testing
with assistive technologies and real users is still needed before claiming full
accessibility or production usability compliance.
