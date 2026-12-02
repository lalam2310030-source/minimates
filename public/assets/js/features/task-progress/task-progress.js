const progressDialog = document.createElement('dialog');
progressDialog.className = 'task-progress-dialog';
progressDialog.setAttribute('aria-labelledby', 'progress-dialog-title');
progressDialog.innerHTML = '<h2 id="progress-dialog-title">Review your action</h2><p></p><div><button type="button" data-progress-cancel>Cancel</button><button type="button" data-progress-accept>Confirm</button></div>';
document.body.append(progressDialog);
let pendingProgressForm;
let progressTrigger;
progressDialog.querySelector('[data-progress-cancel]').addEventListener('click', () => progressDialog.close());
progressDialog.querySelector('[data-progress-accept]').addEventListener('click', () => {
  const form = pendingProgressForm;
  progressDialog.close();
  form.dataset.progressConfirmed = 'true';
  form.requestSubmit();
});
progressDialog.addEventListener('close', () => progressTrigger?.focus());
document.querySelectorAll('.task-progress-page form').forEach(form => {
  form.addEventListener('submit', event => {
    if (form.dataset.progressConfirm && form.dataset.progressConfirmed !== 'true') {
      event.preventDefault();
      pendingProgressForm = form;
      progressTrigger = form.querySelector('button[type="submit"]');
      progressDialog.querySelector('p').textContent = form.dataset.progressConfirm;
      progressDialog.showModal();
      return;
    }
    // Shared interface.js supplies loading states after confirmation succeeds.
  }, { capture: true });
});
window.addEventListener('pageshow', event => {
  if (event.persisted) window.location.reload();
});
