/* Feature: Booking conveniences. Server validation and database idempotency remain authoritative. */
(() => {
  const form = document.querySelector('#booking-form');
  if (!form) return;
  const date = form.querySelector('#booking-date');
  const feedback = form.querySelector('[data-booking-date-feedback]');
  const notes = form.querySelector('#booking-notes');
  const count = form.querySelector('[data-booking-notes-count]');
  function updateDate() {
    if (!date.value || !date.validity.valid) {
      feedback.textContent = '';
      return;
    }
    // Treat the input as a calendar date, without a UTC conversion shifting its day.
    const [year, month, day] = date.value.split('-').map(Number);
    const formatted = new Intl.DateTimeFormat('en', { dateStyle: 'full' }).format(new Date(year, month - 1, day));
    feedback.textContent = `Preferred date: ${formatted}. This is not a confirmed appointment.`;
  }
  function updateCount() {
    count.textContent = `${Array.from(notes.value).length.toLocaleString('en')} / 2,000`;
  }
  date.addEventListener('change', updateDate);
  notes.addEventListener('input', updateCount);
  updateDate();
  updateCount();
  // Shared interface.js handles loading labels, disabled controls and repeat clicks,
  // including the submit button associated with this form through its form attribute.
})();
