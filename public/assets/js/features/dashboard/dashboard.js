/*
 * Feature: Customer dashboard interactions.
 * How it works: Filters the rendered recent booking rows by status without fetching other account data.
 */
// Feature: Dashboard. Filter only the recent bookings already rendered for this customer.
// Filter only the recent records already rendered for this signed-in customer.
const bookingStatusFilter = document.querySelector("#booking-status-filter");
if (bookingStatusFilter) {
  const rows = [
    ...document.querySelectorAll(".booking-table tr[data-booking-status]"),
  ];
  const result = document.querySelector("#booking-filter-result");
  const empty = document.querySelector(".booking-filter-empty");
  function filterRecentBookings() {
    const status = bookingStatusFilter.value;
    let visible = 0;
    rows.forEach((row) => {
      row.hidden = status !== "all" && row.dataset.bookingStatus !== status;
      if (!row.hidden) visible++;
    });
    result.textContent = `Showing ${visible} of ${rows.length} recent ${rows.length === 1 ? "record" : "records"}`;
    empty.hidden = visible > 0;
  }
  bookingStatusFilter.addEventListener("change", filterRecentBookings);
  document
    .querySelector("[data-reset-booking-filter]")
    .addEventListener("click", () => {
      bookingStatusFilter.value = "all";
      filterRecentBookings();
      bookingStatusFilter.focus();
    });
  window.addEventListener("pageshow", filterRecentBookings);
}
