// Budget feedback helps compare offers; the server validates price and task eligibility.
(() => {
  const form = document.querySelector('#proposal-form');
  if (!form) return;
  const amount = form.elements.amount;
  const message = form.elements.message;
  const feedback = document.querySelector('#budget-feedback');
  const summary = form.querySelector('[data-proposal-summary]');
  const counter = form.querySelector('[data-message-count]');
  const currency = new Intl.NumberFormat('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const refresh = () => {
    const price = amount.valueAsNumber;
    const valid = Number.isFinite(price) && amount.validity.valid;
    summary.textContent = valid ? `BDT ${currency.format(price)}` : 'Enter a valid amount above';
    const outside = valid && (price < Number(form.dataset.budgetMin) || price > Number(form.dataset.budgetMax));
    feedback.textContent = valid
      ? outside ? "Your offer is outside the customer's budget. You can still submit; explain your price below." : "Your offer is within the customer's budget."
      : '';
    feedback.classList.toggle('is-outside', outside);
    counter.textContent = `${message.value.length.toLocaleString()} / 2,000`;
  };
  amount.addEventListener('input', refresh);
  message.addEventListener('input', refresh);
  refresh();
})();
