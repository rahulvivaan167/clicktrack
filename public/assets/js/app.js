// Clicktrack dashboard behaviour. Plain JavaScript, no build step.
(() => {
  'use strict';

  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));

  // Mobile navigation
  $('[data-menu-toggle]')?.addEventListener('click', (event) => {
    event.stopPropagation();
    $('#sidebar')?.classList.toggle('open');
  });
  document.addEventListener('click', (event) => {
    const sidebar = $('#sidebar');
    if (sidebar?.classList.contains('open') && !sidebar.contains(event.target)) sidebar.classList.remove('open');
  });

  // Copy buttons: data-copy="text" or data-copy-target="#element"
  document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy], [data-copy-target]');
    if (!button) return;
    const target = button.dataset.copyTarget ? $(button.dataset.copyTarget) : null;
    const text = target ? target.textContent.trim() : (button.dataset.copy || '');
    try {
      await navigator.clipboard.writeText(text);
    } catch (_) {
      const area = document.createElement('textarea');
      area.value = text;
      document.body.appendChild(area);
      area.select();
      document.execCommand('copy');
      area.remove();
    }
    const label = button.textContent;
    button.textContent = 'Copied';
    setTimeout(() => { button.textContent = label; }, 1200);
  });

  // Dismiss flash messages
  document.addEventListener('click', (event) => {
    const close = event.target.closest('[data-dismiss]');
    if (close) close.closest('.flash')?.remove();
  });

  // Confirm destructive actions: <form data-confirm="Delete this?">
  $$('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });

  // Tabs: <div data-tabs><button data-tab="a">…</button></div> + <div data-tab-panel="a">
  $$('[data-tabs]').forEach((tabs) => {
    const group = tabs.dataset.tabs;
    const buttons = $$('[data-tab]', tabs);
    const panels = $$(`[data-tab-panel][data-group="${group}"]`);
    const show = (name) => {
      buttons.forEach((b) => b.classList.toggle('active', b.dataset.tab === name));
      panels.forEach((p) => { p.hidden = p.dataset.tabPanel !== name; });
    };
    buttons.forEach((b) => b.addEventListener('click', () => show(b.dataset.tab)));
    if (buttons[0]) show(buttons[0].dataset.tab);
  });

  // Check form: switch between interval and cron schedules
  const scheduleInputs = $$('input[name="schedule_kind"]');
  const syncSchedule = () => {
    const kind = scheduleInputs.find((i) => i.checked)?.value || 'interval';
    $$('[data-schedule]').forEach((el) => { el.hidden = el.dataset.schedule !== kind; });
    if (kind === 'cron') previewCron();
  };
  scheduleInputs.forEach((input) => input.addEventListener('change', syncSchedule));

  // Live preview of the next cron runs
  const cronInput = $('#cron_expression');
  const tzInput = $('#timezone');
  const preview = $('#cron-preview');
  let timer = null;
  async function previewCron() {
    if (!cronInput || !preview) return;
    const expr = cronInput.value.trim();
    if (!expr) {
      preview.classList.remove('bad');
      preview.textContent = 'Enter an expression to see when the job is expected to run.';
      return;
    }
    const params = new URLSearchParams({ expr, tz: tzInput?.value || 'UTC' });
    try {
      const res = await fetch(`/checks/cron-preview?${params}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      const data = await res.json();
      preview.classList.toggle('bad', !data.valid);
      preview.replaceChildren();
      if (!data.valid) {
        preview.textContent = data.error;
        return;
      }
      preview.append('Next expected runs:');
      const list = document.createElement('ol');
      data.runs.forEach((run) => { const li = document.createElement('li'); li.textContent = run; list.appendChild(li); });
      preview.appendChild(list);
    } catch (_) {
      preview.textContent = 'Could not load a preview.';
    }
  }
  const schedulePreview = () => { clearTimeout(timer); timer = setTimeout(previewCron, 250); };
  cronInput?.addEventListener('input', schedulePreview);
  tzInput?.addEventListener('change', schedulePreview);
  $$('[data-cron]').forEach((button) => button.addEventListener('click', () => {
    if (!cronInput) return;
    cronInput.value = button.dataset.cron;
    previewCron();
  }));
  if (scheduleInputs.length) syncSchedule();

  // Channel form: switch the visible field set when the type changes
  const typeSelect = $('#channel-type');
  typeSelect?.addEventListener('change', () => {
    const url = new URL(window.location.href);
    url.searchParams.set('type', typeSelect.value);
    window.location.href = url.toString();
  });

  // Auto-refresh pages that show live status, unless the user is typing
  const refresh = document.body.dataset.autorefresh;
  if (refresh) {
    setInterval(() => {
      const active = document.activeElement;
      const typing = active && ['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName);
      if (!typing && document.visibilityState === 'visible') window.location.reload();
    }, Number(refresh) * 1000);
  }
})();
