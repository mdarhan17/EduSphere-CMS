/* Quiz attempt: countdown timer, auto-submit, answered counter and leave-page guard. */
(function () {
  'use strict';
  const form = document.getElementById('quizForm');
  if (!form) return;
  const CMS = window.CMS;
  const total = form.querySelectorAll('[data-question]').length;
  let submitting = false;

  function updateAnswered() {
    const answered = new Set(Array.from(form.querySelectorAll('input[type=radio]:checked')).map((r) => r.name)).size;
    form.querySelector('[data-answered]').textContent = answered;
    const bar = form.querySelector('[data-answer-progress] > span');
    if (bar) bar.style.width = (total ? (answered / total) * 100 : 0) + '%';
    return answered;
  }
  form.addEventListener('change', updateAnswered);
  updateAnswered();

  function doSubmit() {
    submitting = true;
    HTMLFormElement.prototype.submit.call(form);
  }

  form.addEventListener('submit', async (e) => {
    if (submitting) return;
    e.preventDefault();
    const answered = updateAnswered();
    const msg = answered < total ? `You have answered ${answered} of ${total} questions. Unanswered questions score zero. Submit anyway?` : 'Submit your answers now? You cannot change them afterwards.';
    if (await CMS.confirm(msg, { title: 'Submit quiz?', ok: 'Submit', tone: 'primary' })) {
      form.querySelectorAll('[data-quiz-submit]').forEach((b) => b.classList.add('is-loading'));
      doSubmit();
    }
  });

  window.addEventListener('beforeunload', (e) => {
    if (!submitting) { e.preventDefault(); e.returnValue = ''; }
  });

  if (form.dataset.timed === '1') {
    let remaining = parseInt(form.dataset.remaining, 10) || 0;
    const end = Date.now() + remaining * 1000;
    const timer = form.querySelector('[data-timer]');
    const text = form.querySelector('[data-timer-text]');
    let warned = false;
    const tick = () => {
      remaining = Math.max(0, Math.round((end - Date.now()) / 1000));
      const m = Math.floor(remaining / 60), s = remaining % 60;
      text.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
      timer.classList.toggle('warn', remaining <= 120 && remaining > 30);
      timer.classList.toggle('danger', remaining <= 30);
      if (remaining <= 60 && !warned) { warned = true; CMS.toast('Less than a minute left!', 'warning'); }
      if (remaining <= 0) {
        clearInterval(iv);
        CMS.toast('Time is up — submitting your answers…', 'info');
        setTimeout(doSubmit, 600);
      }
    };
    const iv = setInterval(tick, 1000);
    tick();
  }
})();
