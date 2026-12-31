# Feature roadmap

| Feature | Scope |
| --- | --- |
| F1 Booking | Existing customer booking requests and owned history retained. |
| F2 Provider dashboard | Existing discovery, real activity counts and professional profile retained. |
| F3 Provider bidding | Submitted/withdrawn proposals, private history and post-first locking retained. |
| F4 Customer bid acceptance | Owner comparison, confirmation, atomic single selection, customer summary and provider indicators. |
| F5 Assignment workflow | Provider assignment lists/details, secure receipt acknowledgement, customer visibility and dashboard integration. |
| F6 Work progress | Start acknowledged work, persistent progress/history, completion submission, owner confirmation and corrections. |
| F7 Admin authentication | Restricted CLI provisioning, dedicated login, role-aware redirects, protected Admin Home and secure logout. |
| F8 Admin dashboard | Live KPIs, customer/provider inspection, booking/task/bid/assignment/F6 monitoring, SQL analytics, audit foundation and responsive read-only management. |
| F8.1 Admin management | Audited suspension/reactivation, professional verification/private evidence, independent task moderation, eligible reports and transactional review. |
| F8.2 Service disputes | Participant complaints/responses/private evidence, admin investigation/internal notes, versioned decisions, case history and audit integration. |
| F8.3 Simulated finance | Completed-assignment checkout/history, refund approval and separate execution, held/net provider payouts, balanced journal, exact analytics and audited administration. |
| F12.2 Provider nearby requests | Eligible open bidding-post discovery by profile category/area, nearest-first rounded distance and private customer location; existing bids and acceptance retained. |
| F12.3 Provider invitations | Customers invite eligible matching providers to bid on owned open requests; providers accept or decline, then use the existing proposal flow. Acceptance alone never assigns a provider. |
| F12.4 Provider availability | Provider-declared weekly intervals and full-day unavailable dates; owned open requests can compare their optional service time window or date against matching providers without reserving capacity. |
| F12.1 Distance ranking | Optional approximate provider service centers and deliberate customer coordinates; nearest-first straight-line ranking within eligible area/category matches. |
| F12 Nearby provider matching | Customer-only category and configured service-area matching for active provider profiles; distance and live availability await reliable data. |

F4 does not record service completion, payments or provider earnings. Review the
feature branch against `develop`; merging is a separate review action.

F8.1 implements suspension/reactivation, professional verification, task moderation
and reports. F8.2 adds documented service dispute resolution. F8.3 adds simulated
payments/refunds/payouts. Real payment processing, post-payout adjustments,
automatic sanctions and case reopening remain future work.
See [F8](ADMIN_DASHBOARD.md), [F8.1](ADMIN_MANAGEMENT.md), [F8.2](DISPUTES.md)
and [F8.3](PAYMENTS.md). All F8.3 operations are Simulation Only.

## F8.3.1 payment upgrade

State-aware Pay Now, Cash/Digital/Card/MiniPay, platform-funded offers, agreed future
provider commission, earnings and cash reconciliation extend the common simulation.
Live payments, verified cash, post-settlement adjustments and additional subsidy
funding remain future work. See [F8.3.1](MINIPAY.md).
