// Test combining the Projects / Add project section into the Workers & Rates Project dropdown.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/assets/app.js'), 'utf8');
const cut = source.indexOf("$('#menu').onclick=");
assert.ok(cut > 0);

const nodes = new Map();
function element(selector) {
 if (!nodes.has(selector)) {
  nodes.set(selector, {
   textContent: '',
   innerHTML: '',
   value: '',
   disabled: false,
   hidden: false,
   open: false,
   focused: false,
   focus() { this.focused = true; },
   classList: { add() {}, remove() {}, toggle() {} },
   showModal() { this.open = true; },
   close() { this.open = false; },
  });
 }
 return nodes.get(selector);
}

const seed = {
 today: '2026-12-24',
 user: { role: 'admin', name: 'Admin' },
 projects: ['Hospital Pulau Pinang', 'Site Office'],
 reports: [],
 workers: [
  { id: 'W001', name: 'Ahmad Ismail', project: 'Hospital Pulau Pinang', role: 'General worker', rate: 10, ot: 15, profilePhoto: null },
  { id: 'W002', name: 'Kumar Raj', project: 'Hospital Pulau Pinang', role: 'General worker', rate: 11, ot: 16.5, profilePhoto: null },
  { id: 'W003', name: 'Hafiz Azman', project: 'Site Office', role: 'Site assistant', rate: 11, ot: 16.5, profilePhoto: null },
 ],
};

const context = vm.createContext({
 assert,
 console,
 window: { SITEWAGE_BOOT: seed },
 document: { querySelector: element, querySelectorAll: () => [] },
 setTimeout() {},
 clearTimeout() {},
});

vm.runInContext(source.slice(0, cut) + `
(async () => {
 const calls = [];
 api = async (path, method, payload) => {
  calls.push({ path, method, payload });
  if (path === 'projects' && method === 'POST') {
   db.projects = [...db.projects, payload.name];
  }
  return { data: db };
 };
 render = () => workers();

 workers();
 const html = $('#content').innerHTML;
 assert.doesNotMatch(html, /<h2>Projects<\\/h2>/);
 assert.match(html, /All projects \\(3 workers\\)/);
 assert.match(html, /Hospital Pulau Pinang \\(2 workers\\)/);
 assert.match(html, /Site Office \\(1 worker\\)/);
 assert.match(html, /value="__add_project__">\\+ Add project/);

 // Selecting a normal project filters the directory
 const select = $('#directoryProject');
 select.value = 'Site Office';
 select.onchange({ target: select });
 assert.equal(directoryProject, 'Site Office');
 assert.match($('#content').innerHTML, /Hafiz Azman/);
 assert.doesNotMatch($('#content').innerHTML, /Ahmad Ismail/);

 // Selecting "+ Add project…" reverts dropdown value and opens Add project dialog
 select.value = '__add_project__';
 select.onchange({ target: select });
 assert.equal(select.value, 'Site Office');
 assert.equal($('#dialog').open, true);
 assert.match($('#dialogContent').innerHTML, /Add project/);
 assert.equal($('#newproject').focused, true);

 // Submitting a new project saves it, selects it, and renders empty worker state cleanly
 $('#newproject').value = 'New Clinic';
 await $('#projectform').onsubmit({ preventDefault() {} });
 assert.equal(calls.length, 1);
 assert.deepEqual(calls[0], { path: 'projects', method: 'POST', payload: { name: 'New Clinic' } });
 assert.equal($('#dialog').open, false);
 assert.equal(directoryProject, 'New Clinic');
 assert.match($('#content').innerHTML, /New Clinic \\(0 workers\\)/);
 assert.match($('#content').innerHTML, /No workers assigned to this project yet\\./);

 console.log('PASS: add project combined into project dropdown with worker counts, dialog trigger, and post-save selection');
})()
`, context).catch(error => { console.error(error); process.exitCode = 1; });
