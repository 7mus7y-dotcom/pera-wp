'use strict';
const assert = require('node:assert/strict');
const vm = require('node:vm');
const path = require('node:path');
const source = require('node:fs').readFileSync(path.resolve(__dirname, '../../../themes/hello-elementor-child/js/favourites.js'), 'utf8');
const key = 'pera_guest_favourites_v2';
const store = new Map([[key, '[12,15]'], ['pera_favourites', '[90]']]);
async function run(logged, merged) {
  let sent;
  const localStorage = {getItem:k=>store.get(k), removeItem:k=>store.delete(k), setItem:(k,v)=>store.set(k,v)};
  const document = {getElementById:()=>null, querySelector:()=>null, querySelectorAll:()=>[], addEventListener:()=>{}};
  const window = {localStorage, peraFavourites:{ajax_url:'/ajax', is_logged_in:logged}};
  const fetch = async (_, {body}) => {
    sent = body.getAll('guest[]');
    return {json:async()=>({success:true, data:{merged, favourites:[3,12,15]}})};
  };
  vm.runInNewContext(source, {window, document, URLSearchParams, fetch});
  await new Promise(resolve=>setImmediate(resolve));
  return sent;
}
(async()=>{
  assert.equal(await run(false,false), undefined);
  assert.deepEqual(await run(true,false), ['12','15']);
  assert.equal(store.get(key),'[12,15]');
  assert.deepEqual(await run(true,true), ['12','15']);
  assert.equal(store.has(key),false);
  assert.equal(store.get('pera_favourites'),'[90]');
  assert.deepEqual(await run(true,false),[]);
  console.log('Guest transfer and shared-device checks passed');
})();
