/* Learning player: mark lessons complete via AJAX and update progress UI. */
(function () {
  'use strict';
  const CMS = window.CMS;
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-complete-lesson]');
    if (!btn) return;
    btn.classList.add('is-loading');
    const res = await CMS.api('api/lesson.php', { data: { action: 'complete', lesson_id: btn.dataset.completeLesson } });
    btn.classList.remove('is-loading');
    if (!res.ok) return CMS.toast(res.message || 'Could not update progress.', 'error');

    btn.className = 'btn btn-success-soft';
    btn.disabled = true;
    btn.innerHTML = '<i data-lucide="circle-check"></i>Completed';
    const row = document.querySelector(`[data-lesson-row="${btn.dataset.completeLesson}"]`);
    if (row) {
      row.classList.add('is-done');
      row.querySelector('.lr-icon').innerHTML = '<i data-lucide="check"></i>';
    }
    const bar = document.querySelector('[data-progress-bar] > span');
    if (bar) bar.style.width = res.progress + '%';
    if (res.progress >= 100) document.querySelector('[data-progress-bar]').classList.add('is-complete');
    const label = document.querySelector('[data-progress-label]');
    if (label) label.textContent = res.progress + '% complete';
    const cnt = document.querySelector('[data-done-count]');
    if (cnt) cnt.textContent = document.querySelectorAll('.lesson-row.is-done[data-lesson-row]').length;
    // unlock next lesson
    const next = document.querySelector('[data-next-lesson]');
    if (next) next.classList.remove('disabled');
    document.querySelectorAll('.lesson-row.is-locked[data-lesson-row]').forEach((r, i) => {
      if (i === 0) { r.classList.remove('is-locked'); r.querySelector('.lr-icon').innerHTML = '<i data-lucide="circle-play"></i>'; }
    });
    CMS.icons();

    if (res.newly_completed) {
      const link = document.querySelector('[data-cert-link]');
      if (link && res.certificate_url) link.href = res.certificate_url;
      CMS.openModal('#celebrateModal');
    } else {
      CMS.toast(res.message, 'success', 2500);
    }
  });
})();
