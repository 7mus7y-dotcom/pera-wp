// Disposable real WordPress browser checks; synthetic fixture credentials only.
module.exports = async function ({browser}) {
 const fixture = await (await fetch('http://fixture.test/client-panels-fixture.json')).json();
 const target = fixture.target.replace(/\/$/,'');
 const context = await browser.newContext();
 const page = await context.newPage();
 const errors=[];
 const clientURL=target+'/crm/client/'+fixture.client+'/';
 page.on('pageerror',error=>errors.push(page.url()+'\n'+(error.stack||error.message)));
 // Login directly to the workspace being tested, avoiding unrelated dashboard scripts.
 await page.goto(target+'/wp-login.php?redirect_to='+encodeURIComponent(clientURL));
 await page.locator('#user_login').fill('panel-employee');
 await page.locator('#user_pass').fill('synthetic-panel-only');
 await Promise.all([page.waitForURL(url=>!url.pathname.endsWith('wp-login.php')),page.locator('#wp-submit').click()]);
 const panel=key=>page.locator('[data-crm-optional-panel="'+key+'"]');
 const toggle=key=>page.locator('[data-crm-panel-toggle="'+key+'"]');
 const settle=async()=>{await page.waitForFunction(()=>document.querySelector('[data-crm-manage-panels]').getAttribute('aria-busy')==='false');};
 const assertLayout=async(label,checkPage=true)=>{
  const metrics=await page.evaluate(()=>{
   const width=document.documentElement.clientWidth,sticky=document.querySelector('[data-crm-client-sticky-name]');
   const bound=sticky.getBoundingClientRect();
   const active=sticky.closest('#site-header').classList.contains('is-scrolled');
   const parts=[...sticky.querySelectorAll('.crm-client-sticky-name__title, .crm-client-sticky-name__id, [data-crm-sticky-meta], [data-crm-date-pill]')].filter(part=>getComputedStyle(part).visibility!=='hidden').map(part=>{const r=part.getBoundingClientRect();return {label:part.textContent.trim(),left:r.left,right:r.right,width:r.width,height:r.height};}).filter(part=>part.width>0&&part.height>0);
   const offenders=[...document.querySelectorAll('body *')].filter(el=>{const r=el.getBoundingClientRect();return r.width>0 && getComputedStyle(el).visibility!=='hidden' && (r.right>width+1 || r.left<-1);}).slice(0,15).map(el=>{const r=el.getBoundingClientRect();return {selector:el.tagName+'.'+String(el.className).slice(0,120),left:r.left,right:r.right};});
   return {viewport:width,pageWidth:document.documentElement.scrollWidth,sticky:{left:bound.left,right:bound.right,height:bound.height},active,parts,offenders};
  });
  const stickyFits=metrics.sticky.left>=-1 && metrics.sticky.right<=metrics.viewport+1 && metrics.parts.length===(metrics.active?4:1) && metrics.parts.every(part=>part.left>=metrics.sticky.left-1 && part.right<=metrics.sticky.right+1) && metrics.sticky.height<=72;
  if(!stickyFits || (checkPage && metrics.pageWidth>metrics.viewport+1)) {
   console.log('Client panel overflow diagnostics '+label+' '+JSON.stringify(metrics));
   await page.screenshot({path:'/evidence/client-panels-overflow-'+label+'.png',fullPage:true});
   throw Error('Client panels horizontal overflow '+label);
  }
 };

 await page.goto(clientURL);
 await page.locator('[data-crm-manage-panels]').waitFor();
 // Exercise both actual search paths against a synthetic seller whose name has no numeric ID.
 const recordID=String(fixture.client);
 const searchInput=page.locator('[data-peracrm-header-search-input]');
 for(const term of [recordID,'#'+recordID]) {
  const [response]=await Promise.all([
   page.waitForResponse(r=>r.url().includes('admin-ajax.php') && (r.request().postData()||'').includes('peracrm_header_search')),
   searchInput.fill(term)
  ]);
  const payload=await response.json();
  if(!payload.success || String(payload.data.results[0]?.id)!==recordID) throw Error('Header ID search did not prioritize exact record '+term);
  if(term.startsWith('#') && payload.data.results.length!==1) throw Error('Explicit header ID returned other records');
 }
 for(const term of [recordID,'#'+recordID]) {
  await page.goto(target+'/crm/clients/?type=leads&client_group=seller&q='+encodeURIComponent(term));
  const rows=page.locator('table.crm-leads-table tr[data-row-url]');
  const expectedCount=term.startsWith('#')?1:2;
  if(await rows.count()!==expectedCount || new URL(await rows.first().getAttribute('data-row-url'),target).pathname!==new URL(clientURL).pathname) throw Error('Scoped list ID search did not prioritize the exact seller '+term);
  if(!term.startsWith('#') && new URL(await rows.nth(1).getAttribute('data-row-url'),target).pathname!==new URL(target+'/crm/client/'+fixture.other+'/').pathname) throw Error('More-recent email collision is missing from numeric results');
 }
 await page.goto(target+'/crm/clients/?crm_client_search='+encodeURIComponent('#'+recordID));
 const globalRows=page.locator('table.crm-leads-table tr[data-row-url]');
 if(await globalRows.count()!==1 || new URL(await globalRows.first().getAttribute('data-row-url'),target).pathname!==new URL(clientURL).pathname) throw Error('Full header ID search did not return the exact record');
 if(await page.locator('[data-crm-date-pill]').count()!==1 || await page.locator('[data-crm-client-sticky-name]').count()) throw Error('Non-client shell should keep only its original date');
 // Optional module absence must not leave unused button slots.
 await page.setViewportSize({width:390,height:844});
 await page.waitForFunction(()=>document.querySelector('.crm-floating-dock > [data-peracrm-header-search]'));
 const searchOnly=await page.locator('.crm-floating-dock > [data-peracrm-header-search]').boundingBox();
 if(!searchOnly||searchOnly.width<350) throw Error('Search-only dock reserves absent shortcut slots');
 await page.setViewportSize({width:1280,height:900});
 // The disposable install has PeraCRM, not Pera Core or the website theme.
 // Supply their representative footer links (including the late core CSS)
 // without activating either module or changing their access checks.
 await page.addInitScript(()=>{
  document.addEventListener('DOMContentLoaded',()=>{
   if(!document.body.classList.contains('crm-route')) return;
   if(!document.querySelector('a.pera-jump')) {
    const workspace=document.createElement('a');
    workspace.className='pera-jump';
    workspace.href='/workspace/';
    workspace.textContent='My workspace ↗';
    const style=document.createElement('style');
    style.textContent='.pera-jump {position:fixed;z-index:900;right:14px;bottom:16px;background:#083574;color:white;font:600 14px system-ui;padding:10px 14px;border-radius:18px;text-decoration:none}';
    document.body.append(style,workspace);
   }
   if(!document.querySelector('a.crm-floating-toggle')) {
    const crm=document.createElement('a');
    crm.className='header-crm-toggle crm-floating-toggle';
    crm.href='/crm';
    crm.setAttribute('aria-label','CRM (1 overdue reminder)');
    crm.innerHTML='<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4" fill="currentColor"/><path d="M4 22v-3a8 8 0 0116 0v3" fill="currentColor"/></svg><span class="header-icon-dot" aria-hidden="true"></span>';
    document.body.append(crm);
   }
  },{once:true});
 });
 await page.goto(clientURL);
 await page.locator('[data-crm-manage-panels]').waitFor();
 const sticky=page.locator('[data-crm-client-sticky-name]');
 if(await sticky.locator('.crm-chip').count() || (await sticky.locator('.crm-client-sticky-name__id').textContent()).trim()!=='#'+recordID) throw Error('Sticky must use compact text and exact record ID');
 const header=page.locator('#site-header.peracrm-shell-header');
 const date=page.locator('[data-crm-date-pill]');
 const compactIdentity=sticky.locator('.crm-client-sticky-name__identity');
 const waitHeaderMotion=async()=>{
  await page.waitForFunction(()=>!document.querySelector('#site-header').getAnimations({subtree:true}).some(animation=>animation instanceof CSSTransition && animation.playState==='running'));
 };
 const assertNormalHeader=async()=>{
  await page.waitForFunction(()=>!document.querySelector('#site-header').classList.contains('is-scrolled'));
  await waitHeaderMotion();
  if(await compactIdentity.isVisible() || await sticky.locator('[data-crm-sticky-meta]').isVisible() || await date.count()!==1 || !await date.isVisible() || await header.evaluate(el=>el.classList.contains('is-scrolled'))) throw Error('Top of record must retain one date and not duplicate the visible summary');
 };
 await assertNormalHeader();
 const activateCompact=async()=>{
  await page.evaluate(()=>window.scrollTo(0,window.scrollY+document.querySelector('.crm-summary-header__title-row').getBoundingClientRect().bottom+48));
  await page.waitForFunction(()=>document.querySelector('#site-header').classList.contains('is-scrolled'));
  // Check consecutive animation frames: reflow must not collapse/expand in a loop.
  if(!await page.evaluate(async()=>{
   for(let i=0;i<5;i++){await new Promise(requestAnimationFrame);if(!document.querySelector('#site-header').classList.contains('is-scrolled')) return false;}
   return true;
  })) throw Error('Compact shell oscillates at scroll threshold');
 };
 const assertCompactHeader=async(label,small)=>{
  await page.waitForFunction(()=>document.querySelector('#site-header').classList.contains('is-scrolled'));
  await waitHeaderMotion();
  const metrics=await page.evaluate(()=>{
   const header=document.querySelector('#site-header'),card=header.querySelector('[data-crm-client-sticky-name]'),inner=header.querySelector('.header-inner');
   const rect=el=>{const r=el.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,height:r.height,width:r.width};};
   const style=getComputedStyle(inner);
   const identity=card.querySelector('.crm-client-sticky-name__identity'),date=card.querySelector('[data-crm-date-pill]'),meta=card.querySelector('[data-crm-sticky-meta]');
   const branding=header.querySelector('.peracrm-shell-branding'),menu=header.querySelector('.peracrm-header-actions');
   const headerSearch=header.querySelector('[data-peracrm-header-search]');
   return {header:rect(header),card:rect(card),inner:rect(inner),innerContentWidth:inner.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight),identity:rect(identity),date:rect(date),meta:rect(meta),brand:rect(branding),menu:rect(menu),logoWidth:rect(branding.querySelector('img,svg')||branding).width,search:headerSearch?rect(headerSearch):null,dateCount:document.querySelectorAll('[data-crm-date-pill]').length,background:getComputedStyle(header).backgroundColor,cardGlass:getComputedStyle(card).backdropFilter,cardBackground:getComputedStyle(card).backgroundColor,logoGlass:getComputedStyle(branding.querySelector('.peracrm-shell-logo-block')).backdropFilter,menuGlass:getComputedStyle(menu.querySelector('.peracrm-header-actions__cluster')).backdropFilter,dateBackground:getComputedStyle(date).backgroundColor,dateBorder:getComputedStyle(date).borderTopColor};
  });
  const inside=(x,y)=>x.left>=y.left-1&&x.right<=y.right+1&&x.top>=y.top-1&&x.bottom<=y.bottom+1;
  const common=metrics.dateCount===1 && inside(metrics.card,metrics.header) && [metrics.identity,metrics.date,metrics.meta].every(part=>part.width>0&&part.height>0&&inside(part,metrics.card)) && metrics.identity.right<=metrics.date.left+1 && Math.abs(metrics.identity.top-metrics.date.top)<=5 && metrics.meta.top>=Math.max(metrics.identity.bottom,metrics.date.bottom)-1 && metrics.card.height<=72 && metrics.background==='rgba(0, 0, 0, 0)' && metrics.cardGlass==='blur(16px)' && metrics.cardBackground!=='rgba(0, 0, 0, 0)' && metrics.logoGlass==='blur(16px)' && (!small||metrics.menuGlass==='blur(16px)') && metrics.dateBackground==='rgba(0, 0, 0, 0)' && metrics.dateBorder==='rgba(0, 0, 0, 0)';
  const geometry=small?Math.abs(metrics.card.width-metrics.innerContentWidth)<=2&&metrics.card.top-Math.max(metrics.brand.bottom,metrics.menu.bottom)<=8&&metrics.card.top>=Math.max(metrics.brand.bottom,metrics.menu.bottom)-1&&metrics.logoWidth<=106:metrics.brand.right<=metrics.card.left+1&&(!metrics.search||metrics.card.right<=metrics.search.left+1);
  if(!common||!geometry){console.log('Compact shell diagnostics '+label+' '+JSON.stringify(metrics));await page.screenshot({path:'/evidence/crm-compact-shell-failure-'+label+'.png'});throw Error('Client context/date are not aligned inside the shell '+label);}
 };
 const dock=page.locator('body > .crm-floating-dock');
 const assertDock=async(label,small)=>{
  await page.waitForFunction(small=>document.querySelector('[data-peracrm-header-search]').parentElement.classList.contains('crm-floating-dock')===small,small);
  const metrics=await page.evaluate(()=>{
   const dock=document.querySelector('body > .crm-floating-dock');
   const rect=el=>{const r=el.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,height:r.height,width:r.width};};
   const links=[...dock.children].map(el=>({name:el.className,rect:rect(el),hit:el.contains(document.elementFromPoint(el.getBoundingClientRect().left+el.getBoundingClientRect().width/2,el.getBoundingClientRect().top+el.getBoundingClientRect().height/2))}));
   return {width:document.documentElement.clientWidth,height:innerHeight,links,dock:rect(dock),inputCount:document.querySelectorAll('[data-peracrm-header-search-input]').length};
  });
  const ordered=metrics.links.map(x=>x.name);
  const expected=small?['peracrm-header-search','pera-jump','crm-floating-toggle']:['pera-jump','crm-floating-toggle'];
  if(metrics.links.length!==expected.length || !expected.every((name,i)=>ordered[i].split(' ').includes(name)) || metrics.inputCount!==1 || !metrics.links.every((x,i)=>x.rect.left>=-1 && x.rect.right<=metrics.width+1 && x.rect.top>=0 && x.rect.bottom<=metrics.height && x.rect.height>=44 && x.hit && (!i || metrics.links[i-1].rect.right<=x.rect.left-4) && Math.abs(x.rect.top-metrics.links[0].rect.top)<=2)) {
   console.log('CRM dock diagnostics '+label+' '+JSON.stringify(metrics));
   await page.screenshot({path:'/evidence/crm-dock-failure-'+label+'.png'});
   throw Error('Floating controls overlap, are obscured, or out of order '+label);
  }
 };
 await assertDock('desktop',false);
 await page.setViewportSize({width:390,height:844});
 await assertDock('mobile',true);
 if(!await dock.getByRole('link',{name:'My workspace ↗',exact:true}).count() || !await dock.getByRole('link',{name:'CRM (1 overdue reminder)',exact:true}).count()) throw Error('Shortcut accessible names lost');
 // Search in the original reparented input: live results remain above the
 // dock and a result can actually be reached with pointer/keyboard.
 await searchInput.fill('#'+recordID);
 const result=page.locator('[data-peracrm-header-search-result]').first();
 await result.waitFor();
 const resultBox=await result.boundingBox(),dockBox=await dock.boundingBox();
 if(!resultBox || !dockBox || resultBox.y+resultBox.height>dockBox.y) throw Error('Mobile results cover the dock');
 await searchInput.press('ArrowDown');
 if(!await result.evaluate(el=>document.activeElement===el)) throw Error('Dock result keyboard focus lost');
 await page.keyboard.press('Escape');
 await searchInput.fill('');
 await searchInput.blur();
 // The drawer outranks the dock and restores its availability when closed.
 await page.locator('#site-header [data-crm-nav-toggle]').click();
 await page.waitForFunction(()=>document.body.classList.contains('crm-nav-open'));
 if(await dock.isVisible()) throw Error('Dock sits above open menu');
 await page.keyboard.press('Escape');
 await dock.waitFor({state:'visible'});
 // A shallow scroll must animate straight to the client ghost, even while
 // the in-flow summary title is still below the header; no second threshold.
 await page.emulateMedia({reducedMotion:'no-preference'});
 await page.evaluate(()=>window.scrollTo({top:0,behavior:'instant'}));
 await assertNormalHeader();
 const motion=await page.evaluate(async()=>{
  const header=document.querySelector('#site-header'),logo=header.querySelector('.peracrm-shell-logo-block img, .peracrm-shell-logo-block svg'),identity=header.querySelector('.crm-client-sticky-name__identity');
  const read=()=>({scrolled:header.classList.contains('is-scrolled'),width:logo.getBoundingClientRect().width,opacity:Number(getComputedStyle(identity).opacity),y:window.scrollY});
  async function sample(top){
   window.scrollTo({top,behavior:'instant'});
   const frames=[],start=performance.now();
   do {await new Promise(requestAnimationFrame);frames.push(read());} while(performance.now()-start<300);
   return frames;
  }
  const initial=read(),forward=await sample(12);
  const summaryVisible=document.querySelector('.crm-summary-header__title-row').getBoundingClientRect().bottom>header.getBoundingClientRect().bottom;
  const reverse=await sample(0);
  return {initial,forward,summaryVisible,reverse};
 });
 const end=motion.forward.at(-1),back=motion.reverse.at(-1);
 const interpolates=frames=>frames.some(frame=>frame.width>Math.min(motion.initial.width,end.width)+1 && frame.width<Math.max(motion.initial.width,end.width)-1 && frame.opacity>0&&frame.opacity<1);
 if(!motion.summaryVisible||!end.scrolled||end.opacity!==1||end.width>106||!motion.forward.some(frame=>frame.scrolled)||!motion.forward.slice(motion.forward.findIndex(frame=>frame.scrolled)).every(frame=>frame.scrolled)||Math.abs(end.y-12)>1||!interpolates(motion.forward)||back.scrolled||back.opacity!==0||Math.abs(back.width-motion.initial.width)>1||!interpolates(motion.reverse)) {
  console.log('Header transition diagnostics '+JSON.stringify(motion));
  throw Error('Ghost and client context do not transition together in both directions');
 }
 await assertNormalHeader();
 await page.waitForFunction(()=>!document.querySelector('#site-header').classList.contains('is-header-morphing')&&getComputedStyle(document.documentElement).overflowAnchor!=='none');
 await page.emulateMedia({reducedMotion:'reduce'});
 await page.evaluate(()=>window.scrollTo({top:24,behavior:'instant'}));
 await page.waitForFunction(()=>document.querySelector('#site-header').classList.contains('is-scrolled'));
 if(!await header.evaluate(el=>['.peracrm-shell-logo-image','.crm-client-sticky-name','.crm-client-sticky-name__identity','.peracrm-header-actions__cluster'].every(selector=>getComputedStyle(el.querySelector(selector)).transitionDuration.split(',').every(duration=>parseFloat(duration)===0)))) throw Error('Reduced motion preference ignored');
 await assertCompactHeader('reduced-motion',true);
 await page.evaluate(()=>window.scrollTo({top:0,behavior:'instant'}));
 await assertNormalHeader();
 await page.emulateMedia({reducedMotion:'no-preference'});
 await activateCompact();
 await assertCompactHeader('mobile',true);
 await page.screenshot({path:'/evidence/crm-client-compact-mobile.png'});
 await page.setViewportSize({width:320,height:800});
 await assertDock('narrow',true);
 await activateCompact();
 await assertCompactHeader('narrow',true);
 await assertLayout('compact-sticky-narrow',false);
 await page.setViewportSize({width:820,height:1000});
 await assertDock('tablet',true);
 await activateCompact();
 await assertCompactHeader('tablet',true);
 await page.setViewportSize({width:1440,height:1000});
 await assertDock('desktop-restored',false);
 await activateCompact();
 await assertCompactHeader('desktop-restored',false);
 await page.evaluate(()=>window.scrollTo(0,0));
 await page.waitForFunction(()=>!document.querySelector('#site-header').classList.contains('is-scrolled'));
 await assertNormalHeader();
 const manager=page.locator('[data-crm-manage-panels]');
 if(await manager.locator('summary').count() || await manager.evaluate(el=>el.tagName!=='SECTION')) throw Error('Manage panels must be a permanent section');
 if(!await toggle('deals').isVisible()) throw Error('Visibility controls require expansion');
 for(const key of ['crm-client-summary','profile','status','reminders','notes','timeline']) {
  if(await page.locator('[data-crm-panel="'+key+'"]').getAttribute('hidden')!==null) throw Error('Protected panel hidden '+key);
  if(await page.locator('[data-crm-panel="'+key+'"] > header [data-crm-panel-hide]').count()) throw Error('Protected close button '+key);
 }
 const close=page.getByRole('button',{name:'Hide Deals panel',exact:true});
 await close.focus(); await page.keyboard.press('Enter'); await settle();
 if(await panel('deals').isVisible()) throw Error('Keyboard dismissal failed');
 if(!await manager.locator('.crm-section__title').evaluate(el=>el===document.activeElement)) throw Error('Dismissal focus must reach Manage panels heading');
 await page.reload(); await settle();
 if(await panel('deals').isVisible()) throw Error('Hidden preference did not survive reload');
 await toggle('deals').focus(); await page.keyboard.press('Space'); await settle();
 if(!await panel('deals').isVisible()) throw Error('Keyboard restore failed');
 await page.route('**/admin-ajax.php',async route=>{
  if((route.request().postData()||'').includes('peracrm_client_panels')) { await route.fulfill({status:500,contentType:'application/json',body:JSON.stringify({success:false,data:{message:'Synthetic save failure'}})}); }
  else { await route.continue(); }
 });
 await close.click(); await settle();
 if(!await panel('deals').isVisible() || !(await page.locator('[data-crm-panels-feedback]').innerText()).includes('Synthetic save failure')) throw Error('Failed save did not restore visible state and feedback');
 await page.unroute('**/admin-ajax.php');
 const ajax=async(data)=>page.evaluate(async({target,data})=>{
  const manager=document.querySelector('[data-crm-manage-panels]');
  const body=new URLSearchParams({action:'peracrm_client_panels',client_id:manager.dataset.clientId,nonce:manager.dataset.nonce,operation:'hide',panel:'deals',...data});
  const response=await fetch(target+'/wp-admin/admin-ajax.php',{method:'POST',body});
  return {status:response.status,json:await response.json()};
 },{target,data});
 if((await ajax({panel:'profile'})).status!==400) throw Error('Protected AJAX key accepted');
 if((await ajax({panel:'invalid'})).status!==400) throw Error('Unknown AJAX key accepted');
 if((await ajax({nonce:''})).status!==403 || (await ajax({nonce:'wrong'})).status!==403) throw Error('Missing/invalid AJAX nonce accepted');
 // Hide a property panel, then change type and stage with the existing status form.
 await page.getByRole('button',{name:'Hide Properties for sale panel',exact:true}).click(); await settle();
 await page.locator('#crm-status-form select[name="peracrm_client_type"]').selectOption('landlord');
 await page.locator('#crm-status-form select[name="lead_pipeline_stage"]').selectOption('qualified');
 await page.getByRole('button',{name:'Save status',exact:true}).click();
 await page.waitForFunction(()=>!document.querySelector('[data-crm-optional-panel="deals"]') && document.querySelector('[data-crm-optional-panel="sale_rental_properties"]'));
 if(await toggle('deals').count() || await toggle('seller_properties').count() || !await toggle('sale_rental_properties').count()) throw Error('Combined role panel eligibility is incorrect');
 if(!await page.getByText('Synthetic panel property',{exact:true}).first().isVisible()) throw Error('Historical instruction lost after type change');
 // AJAX reconciliation updates the compact meta instead of restoring pills.
 const roleMeta=await sticky.locator('[data-crm-sticky-meta]').textContent();
 const summaryStage=(await page.locator('[data-crm-summary-stage]').textContent()).trim();
 const summaryRoles=(await page.locator('[data-crm-summary-roles]').textContent()).trim();
 // The landlord's stored qualified stage is deliberately labelled Property assessed.
 if(summaryStage!=='Property assessed'||!/landlord/i.test(summaryRoles)||!/seller/i.test(summaryRoles)||!roleMeta.includes(summaryStage)||!roleMeta.includes(summaryRoles)||await sticky.locator('.crm-chip').count()) throw Error('Sticky metadata did not reconcile combined roles and role-specific stage: '+JSON.stringify({roleMeta,summaryStage,summaryRoles}));
 // Combined roles fit on a normal phone and the smallest supported viewport.
 await page.setViewportSize({width:390,height:844}); await activateCompact(); await assertCompactHeader('multi-role-mobile',true); await assertLayout('multi-role-mobile');
 await page.setViewportSize({width:320,height:800}); await activateCompact(); await assertCompactHeader('multi-role-narrow',true); await assertLayout('multi-role-narrow',false);
 await page.setViewportSize({width:1440,height:1000});

 await page.locator('#crm-status-form select[name="peracrm_client_type"]').selectOption('seller');
 await page.locator('#crm-status-form select[name="lead_pipeline_stage"]').selectOption('deal_closed');
 await page.getByRole('button',{name:'Save status',exact:true}).click();
 await page.waitForFunction(()=>document.querySelector('[data-crm-optional-panel="deals"]') && document.querySelector('[data-crm-optional-panel="sale_rental_properties"]'));
 await page.locator('.crm-party-roles input[value="landlord"]').uncheck();
 await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Save roles',exact:true}).click()]);
 await page.waitForFunction(()=>document.querySelector('[data-crm-optional-panel="seller_properties"]'));
 if(await panel('seller_properties').isVisible() || !await panel('deals').isVisible()) throw Error('Type/stage change reset preferences');
 await page.getByRole('button',{name:'Restore all panels',exact:true}).click(); await settle();
 if(!await panel('seller_properties').isVisible()) throw Error('Restore all failed');
 for (const [name,width,height,scheme] of [['desktop',1440,1000,'light'],['tablet',820,1100,'light'],['mobile',390,844,'light'],['mobile-dark',390,844,'dark']]) {
  await page.setViewportSize({width,height}); await page.emulateMedia({colorScheme:scheme});
  await activateCompact();
  await assertLayout(name);
  await assertCompactHeader(name,width<=1024);
  await assertDock(name,width<=1024);
  if(width===390) await page.screenshot({path:'/evidence/crm-compact-shell-'+name+'.png'});
  for(const key of ['deals','seller_properties','enquiries','theme_portfolio']) {
   const header=panel(key).locator(':scope > .crm-section__header');
   const heading=await header.locator(':scope > :first-child').boundingBox();
   const button=await header.locator('[data-crm-panel-hide]').boundingBox();
   if(!heading||!button||heading.x+heading.width>button.x+1) throw Error('Dismiss overlaps heading '+key+' '+name);
  }
  if(!await toggle('deals').isVisible() || !await page.getByRole('button',{name:'Restore all panels',exact:true}).isVisible()) throw Error('Manage controls hidden '+name);
  for(const key of ['deals','seller_properties','enquiries','theme_portfolio']) {
   const row=toggle(key).locator('..');
   const label=await row.locator('label').boundingBox();
   const checkbox=await toggle(key).boundingBox();
   if(!label||!checkbox||label.x+label.width>checkbox.x+1) throw Error('Manage row overlaps '+key+' '+name);
   if(!await toggle(key).getAttribute('aria-describedby')) throw Error('Missing state description '+key);
  }
  await page.screenshot({path:'/evidence/client-panels-'+name+'.png',fullPage:true});
 }
 // Another user and another client must retain the default workspace.
 await page.getByRole('button',{name:'Hide Deals panel',exact:true}).click(); await settle();
 await page.goto(target+'/crm/client/'+fixture.other+'/'); await settle();
 if(!await panel('deals').isVisible()) throw Error('Visibility leaked across clients');
 const adminContext=await browser.newContext(); const admin=await adminContext.newPage();
 await admin.goto(target+'/wp-login.php?redirect_to='+encodeURIComponent(clientURL)); await admin.locator('#user_login').fill('fixture-admin'); await admin.locator('#user_pass').fill('fixture-admin-only');
 await Promise.all([admin.waitForURL(url=>!url.pathname.endsWith('wp-login.php')),admin.locator('#wp-submit').click()]);
 await admin.goto(clientURL); await admin.locator('[data-crm-optional-panel="deals"]').waitFor();
 await adminContext.close();
 if(errors.length) throw Error(errors.join('\n'));
 await context.close();
 console.log('PASS browser: client panels persistence, protected controls, nonce checks, keyboard, rollback, eligibility, single reversible client ghost transition, integrated client/date header, unchanged floating dock and responsive/dark layouts');
};
