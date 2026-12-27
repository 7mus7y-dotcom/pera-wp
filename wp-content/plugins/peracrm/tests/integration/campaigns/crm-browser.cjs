// Focused routine CRM browser checks using the same isolated fixtures as the full suite.
const { chromium } = require('playwright');

(async () => {
 const browser = await chromium.launch({args:['--no-sandbox']});
 try {
  await require('./client-panels-browser.cjs')({browser});
  await require('./client-mailing-browser.cjs')({browser});
  await require('./appointments-browser.cjs')({browser});
  console.log('PASS focused CRM browser: client search, panels, roles, mailing bridge and appointments');
 } finally {
  await browser.close();
 }
})().catch(error=>{console.error(error);process.exit(1)});
