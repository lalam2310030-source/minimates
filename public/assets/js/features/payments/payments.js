/* Refresh server-calculated method/offer preview; the GET form also works without JavaScript. */
document.querySelectorAll('[data-payment-preview]').forEach(form => {
  form.querySelectorAll('input[name="method"]').forEach(input => {
    input.addEventListener('change', () => form.requestSubmit());
  });
});
