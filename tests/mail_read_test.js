// Runs the portal's email-file reader (from source/portal-app.jsx) on tests/fixtures/mail.
// Run: node tests/mail_read_test.js
const fs = require('fs'), path = require('path');
const src = fs.readFileSync(path.join(__dirname, '../source/portal-app.jsx'), 'utf8');
const a = src.indexOf('const MAIL_MAX_BYTES'), b = src.indexOf('const INTAKE_STATUS');
const lib = new Function(src.slice(a, b) + '\nreturn { readMailFile };')();
const want = {
  'order-fr.eml': ['Priya Shah', '6630481', /Instruction Beginner \/ débutant/],
  'order-en-html-only.eml': ['Tyler Okafor', '6702215', /Instruction Beginner/],
  'order-ci-forwarded.eml': ['Marc Bélanger', '5512093', /Competition Introduction|Compétition/],
  'order-merch.eml': [null, null, /./],
  'order-fr-outlook.msg': ['Priya Shah', '6630481', /Instruction Beginner \/ débutant/],
  'order-en-forwarded-outlook.msg': ['Tyler Okafor', '6702215', /Instruction Beginner/],
};
(async () => {
  let fails = 0;
  for (const [f, [name, nccp, re]] of Object.entries(want)) {
    const buf = fs.readFileSync(path.join(__dirname, 'fixtures/mail', f));
    const file = { name: f, size: buf.length, type: '', arrayBuffer: async () => buf.buffer.slice(buf.byteOffset, buf.byteOffset + buf.length) };
    try {
      const m = await lib.readMailFile(file);
      const all = m.subject + '\n' + m.text + '\n' + m.html;
      const ok = (!name || all.includes(name)) && (!nccp || all.includes(nccp)) && re.test(all);
      if (!ok) fails++;
      console.log(ok ? 'ok  ' : 'FAIL', f, '|', m.subject.slice(0, 60), '|', m.from.slice(0, 50), '| text', m.text.length, 'html', m.html.length);
    } catch (e) { fails++; console.log('FAIL', f, e.message); }
  }
  console.log(fails + ' failure(s)'); process.exit(fails ? 1 : 0);
})();
