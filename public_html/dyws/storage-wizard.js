const wizard = document.querySelector('[data-storage-wizard]');
const steps = [...wizard.querySelectorAll('[data-storage-step]')];
const labels = [...wizard.querySelectorAll('.dyws-storage-steps li')];
const buttons = [...wizard.querySelectorAll('[data-storage-action]')];
const direction = wizard.querySelector('[data-storage-direction]');
const filter = wizard.querySelector('[data-storage-filter]');
const status = wizard.querySelector('[data-storage-status]');
const number = new Intl.NumberFormat(document.documentElement.lang);
const headers = [...wizard.querySelectorAll('thead th')].map(header => header.textContent);
let current = 0;
let snapshot;

function show(index) {
  current = index;
  steps.forEach((step, position) => {
    step.hidden = position !== index;
    if (position === index) labels[position].setAttribute('aria-current', 'step');
    else labels[position].removeAttribute('aria-current');
  });
  steps[index].querySelector('h3').focus();
}

function renderTables() {
  const body = wizard.querySelector('[data-storage-tables]');
  const visible = snapshot.tables.filter(row => filter.value === 'all' || !row.compatible || row.sourceOnly || row.destinationOnly || row.different);
  body.replaceChildren();
  for (const row of visible) {
    const tr = body.insertRow();
    const name = document.createElement('th');
    name.scope = 'row';
    name.textContent = row.compatible ? row.table : `${row.table} (schema differs)`;
    tr.append(name);
    ['source', 'destination', 'sourceOnly', 'destinationOnly', 'matching', 'different'].forEach((key, index) => {
      const label = document.createElement('span');
      label.className = 'dyws-storage-cell-label';
      label.setAttribute('aria-hidden', 'true');
      label.textContent = headers[index + 1];
      const value = row[key] === null ? 'Unavailable' : number.format(row[key]);
      tr.insertCell().append(label, value);
    });
  }
  if (!visible.length) {
    const empty = body.insertRow().insertCell();
    empty.colSpan = 7;
    empty.textContent = filter.value === 'all' ? 'Neither database has any tables.' : 'No differences in the compared tables.';
  }
}

function render() {
  const {source, destination, totals, checkedAt, blockers, checks} = snapshot;
  wizard.querySelector('[data-storage-pair]').textContent =
    `Source: ${source}, ${number.format(totals.source)} records. Destination: ${destination}, ${number.format(totals.destination)} records.`;
  wizard.querySelector('[data-storage-final-pair]').textContent = `${source} to ${destination}`;
  wizard.querySelector('[data-storage-time]').textContent = `Checked ${new Date(checkedAt).toLocaleString()}`;
  wizard.querySelector('[data-storage-impact]').textContent = blockers.length
    ? `Transfer blocked. To copy ${number.format(totals.source)} records from ${source}, resolve the final checks first.`
    : `${number.format(totals.source)} records will be inserted into the empty ${destination} destination.`;
  wizard.querySelector('[data-storage-decision]').textContent = blockers.length
    ? 'Resolve these checks before moving data.'
    : 'The destination meets the preview checks.';
  wizard.querySelector('[data-storage-checks]').replaceChildren(...checks.map(check => {
    const item = document.createElement('li');
    item.textContent = `${check.label} · ${check.passed ? 'Passed' : 'Needs attention'}`;
    return item;
  }));
  const list = wizard.querySelector('[data-storage-blockers]');
  list.replaceChildren(...blockers.map(message => {
    const item = document.createElement('li');
    item.textContent = message;
    return item;
  }));
  list.hidden = blockers.length === 0;
  wizard.querySelector('[data-storage-instructions]').hidden = blockers.length !== 0;
  renderTables();
}

async function refresh(next) {
  buttons.forEach(button => { button.disabled = true; });
  direction.disabled = true;
  status.textContent = 'Reading both databases…';
  try {
    const url = new URL('storage-preview.php', window.location.href);
    url.searchParams.set('direction', direction.value);
    if (next === 3) url.searchParams.set('check', '1');
    const response = await fetch(url, {cache: 'no-store'});
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'The preview could not be loaded.');
    snapshot = result;
    render();
    show(next);
    status.textContent = 'Database preview updated.';
  } catch (error) {
    snapshot = null;
    show(0);
    status.textContent = error instanceof SyntaxError ? 'The preview could not be loaded. Sign in again and retry.' : error.message;
  } finally {
    buttons.forEach(button => { button.disabled = false; });
    direction.disabled = false;
  }
}

filter.addEventListener('change', renderTables);
for (const button of buttons) {
  button.addEventListener('click', () => {
    switch (button.dataset.storageAction) {
      case 'back': show(current - 1); break;
      case 'next': show(current + 1); break;
      case 'check': refresh(3); break;
      default: refresh(1);
    }
  });
}
