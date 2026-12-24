(() => {
    'use strict';
    const cfg = window.PeraOffice;
    const panel = document.querySelector('#po-panel');
    const message = document.querySelector('#po-message');
    if (!panel || !cfg) return;
    const el = (tag, text = '', cls = '') => {
        const n = document.createElement(tag);
        n.textContent = text;
        n.className = cls;
        for (const role of ['card','row','grid','stat']) {
            if (n.classList.contains('po-'+role)) n.classList.add('pera-'+role);
        }
        if (tag==='button') n.classList.add('pera-btn','pera-btn--primary');
        if (tag==='select' || tag==='textarea') n.classList.add('pera-input');
        if (cls==='po-tag') n.dataset.tone=text;
        return n;
    };
    function box(cls,...children) {
        const n = el('div','',cls);
        n.append(...children);
        return n;
    }
    function link(text,href,cls='') {
        const n = el('a',text,cls);
        n.href = href;
        return n;
    }
    function button(text,action) {
        const n = el('button',cfg.labels?.[text]||text);
        n.type = 'button';
        n.onclick = action;
        return n;
    }
    function field(parent,label,name,value='',type='text',options=[]) {
        const wrap = el('label',cfg.labels?.[label]||label);
        const n = el(type==='select' ? 'select' : 'input');
        if (type==='select') {
            for (const [id,title] of options) n.add(new Option(title,id));
        } else n.type = type;
        if (type!=='checkbox') n.classList.add('pera-input');
        n.name = name;
        n.value = value ?? '';
        n.required = !['search','logo','receipt_ref','depositAmount'].includes(name);
        if (type==='number') { n.min='0'; n.step='0.01'; }
        wrap.append(n);
        parent.append(wrap);
        if (type==='tel') window.PeraPortalPhone?.attach(n);
        return n;
    }
    const section = key => cfg.home+'?office='+key;
    const date = stamp => new Date(Number(stamp)*1000).toLocaleString([],{dateStyle:'medium',timeStyle:'short'});
    const price = row => row.price == null ? 'No price' : row.currency+' '+Number(row.price).toLocaleString();
    const building = id => cfg.buildings.find(b=>Number(b.id)===Number(id));
    const unitLink = (b,row) => link(row.unit_code,b.url+'?'+new URLSearchParams({floor_id:row.floor_id,unit:row.unit_code}));
    let requests=0;
    async function api(path,body) {
        if (++requests===1) message.setAttribute('aria-busy','true');
        try {return await request(path,body);}
        finally {if (--requests===0) message.removeAttribute('aria-busy');}
    }
    async function request(path,body) {
        const res = await fetch(cfg.rest+path,{
            method:body?'POST':'GET', cache:'no-store',credentials:'same-origin',
            headers:{'X-WP-Nonce':cfg.nonce,'Content-Type':'application/json'},
            body:body ? JSON.stringify(body) : undefined
        });
        const data = await res.json();
        if (!res.ok) throw Error(data.message || 'Request failed. Refresh the page.');
        return data;
    }
    function save(form,title,action) {
        const submit = el('button',cfg.labels?.[title]||title);
        submit.type = 'submit';
        const error = el('span','','po-error');
        error.setAttribute('role','alert');
        form.append(submit,error);
        form.onsubmit = async event => {
            event.preventDefault();
            if (submit.disabled) return;
            submit.disabled = true;
            error.textContent = '';
            try {
                await action(Object.fromEntries(new FormData(form)));
            } catch (e) {
                error.textContent = e.message;
            } finally { submit.disabled = false; }
        };
    }
    function edit(title,fields,submit,action) {
        const dialog = el('dialog','','po-editor');
        const form = el('form','','po-card');
        form.append(el('h2',title));
        fields(form);
        form.append(button('Cancel',()=>dialog.close()));
        save(form,submit,async data=>{
            await action(data);
            dialog.close();
            await render('Saved');
        });
        dialog.append(form);
        panel.append(dialog);
        dialog.onclose = ()=>dialog.remove();
        dialog.showModal();
    }
    const label = text => cfg.labels?.[text] || text;
    const developments = cfg.developments || [];
    const inDevelopment = id => cfg.buildings.filter(b=>Number(b.development_id)===Number(id));
    const preferenceKey = 'pera-portal:office-selection:'+cfg.home+':'+cfg.advisor;
    function remembered() {
        try { return JSON.parse(localStorage.getItem(preferenceKey)) || {}; }
        catch (_) { return {}; }
    }
    function remember(project,id) {
        try { localStorage.setItem(preferenceKey,JSON.stringify({project,id})); }
        catch (_) { /* Navigation still works without storage. */ }
    }
    function preferredBuilding(project) {
        const options = inDevelopment(project);
        const old = remembered();
        return options.find(b=>Number(old.project)===Number(project) && Number(b.id)===Number(old.id)) || options[0];
    }
    function buildings() {
        const grid = box('po-grid');
        for (const development of developments) {
            const options = inDevelopment(development.id);
            const count = options.length===1 ? label('1 building') : label('{count} buildings').replace('{count}',options.length);
            const card = box('po-card po-development',el('h2',development.title),el('p',count));
            if (options.length) {
                const selected = preferredBuilding(development.id);
                const picker = field(card,'Building','building',selected.id,'select',options.map(b=>[b.id,b.title]));
                picker.disabled = options.length===1;
                const open = link(label('Open viewer →'),selected.url,'pera-btn pera-btn--primary po-development-open');
                picker.onchange = ()=>{
                    const choice = options.find(b=>String(b.id)===picker.value);
                    if (!choice) return;
                    open.href=choice.url;
                    remember(development.id,choice.id);
                };
                open.onclick = ()=>remember(development.id,picker.value);
                card.append(open);
            } else {
                card.append(el('p',label('No published buildings yet.')));
            }
            grid.append(card);
        }
        panel.append(grid);
        if (!developments.length) panel.append(el('p',label('No published developments yet.')));
    }
    function toggle(parent,label,checked) {
        const wrap=el('label','','pr-toggle');
        const control=el('input');
        control.type='checkbox';
        control.checked=checked;
        wrap.append(control,document.createTextNode(label));
        parent.append(wrap);
        return control;
    }
    async function routing() {
        const {users,settings:s,timezone,version}=await api('routing');
        const form=el('form','','po-card');
        form.append(el('h2','Assignment rules'),el('p','Route new enquiries by language and campaign. Equal matches rotate. Returning clients keep their advisor.'));
        const switches=box('po-row');
        const enabled=toggle(switches,'Automatic routing',s.enabled);
        const reassign=toggle(switches,'Reassign unanswered leads once',s.reassign);
        const fallback=field(switches,'Overflow advisor','fallback',s.fallback,'select',[[0,'Choose an advisor'],...users.map(u=>[u.id,u.name])]);
        fallback.required=false;
        form.append(switches,el('h2','Advisor availability'),
            el('p','Choose On duty to receive leads. Enter comma-separated languages and campaigns. Leave a field blank to accept any value. Overflow receives unmatched leads.'));
        const roster=box('pr-roster');
        const team=users.map(u=>{
            const member=s.team[u.id];
            const row=box('po-row',el('strong',u.name));
            const duty=field(row,'Availability','duty'+u.id,member?(member.available?'on':'off'):'out','select',
                [['out','Outside rotation'],['on','On duty'],['off','Off duty']]);
            const languages=field(row,'Languages','languages'+u.id,member?.languages||'');
            const campaigns=field(row,'Campaigns','campaigns'+u.id,member?.campaigns||'');
            languages.required=campaigns.required=false;
            languages.placeholder='English, Turkish';
            campaigns.placeholder='Launch, Search';
            roster.append(row);
            return {id:u.id,duty,languages,campaigns};
        });
        form.append(roster,el('h2','Response targets'),el('p','Minutes from receipt, in increasing order. Changes apply to future enquiries. Turning off reassignment pauses pending transfers.'));
        const times=box('po-row');
        const timers={};
        for (const [key,title] of Object.entries({reminder:'Reminder',deadline:'Overdue',escalation:'Manager escalation',transfer:'Reassignment'})) {
            const n=field(times,title,key,s[key],'number');
            n.step='1'; n.min='1'; n.max='1440';
            timers[key]=n;
        }
        const hours=box('po-row');
        const limited=toggle(hours,'Count only office hours · '+timezone,s.hours);
        const start=field(hours,'Opening time','start',s.start,'time');
        const end=field(hours,'Closing time','end',s.end,'time');
        const week=box('po-row');
        const days=['Mon','Tue','Wed','Thu','Fri','Sat','Sun'].map((label,i)=>toggle(week,label,s.days.includes(i+1)));
        form.append(times,hours,week);
        save(form,'Save routing rules',async ()=>{
            const data={version,enabled:enabled.checked,reassign:reassign.checked,fallback:Number(fallback.value),
                hours:limited.checked,start:start.value,end:end.value,days:days.flatMap((d,i)=>d.checked?[i+1]:[]),
                team:team.filter(m=>m.duty.value!=='out').map(m=>({id:m.id,available:m.duty.value==='on',
                    languages:m.languages.value,campaigns:m.campaigns.value}))};
            for (const key in timers) data[key]=Number(timers[key].value);
            await api('routing',data);
            await render('Routing rules saved');
        });
        panel.append(form);
    }
    let responseTimer;
    function monitorResponses(draw,params=()=>({})) {
        let serial=0;
        async function refresh() {
            const ticket=++serial;
            try {
                const result=await api('responses?'+new URLSearchParams(params()));
                if (ticket===serial) draw(result);
            } catch (error) { if (ticket===serial) draw(null,error.message); }
        }
        clearInterval(responseTimer);
        responseTimer=setInterval(()=>{if (!document.hidden) refresh();},60000);
        refresh();
        return refresh;
    }
    function alertSummary() {
        const area=box('po-card pr-summary');
        area.setAttribute('role','status');
        panel.append(area);
        monitorResponses((data,error)=>{
            if (!data) return area.replaceChildren(el('span',error,'po-error'));
            area.replaceChildren(link('Response queue ('+data.total+') →',section('responses')));
            for (const state of ['Escalated','Overdue','Reminder']) {
                const count=data.counts[state];
                if (count) area.append(el('strong',state+' · '+count,state==='Reminder'?'':'po-error'));
            }
        });
    }
    function responses() {
        const controls=box('po-row'),list=box('po-card');
        const search=field(controls,'Client or advisor','search','','search');
        const state=field(controls,'Response status','state','','select',[['','All pending'],...['New','Reminder','Overdue','Escalated'].map(v=>[v,v])]);
        let page=1,timer;
        const refresh=monitorResponses((data,error)=>{
            if (!data) {list.replaceChildren(el('p',error,'po-error'));return;}
            if (!data.rows.length && page>1) {page=1;refresh();return;}
            list.replaceChildren(el('small',data.total+' pending · Page '+page));
            if (!data.rows.length) list.append(el('p','No pending enquiries match.'));
            for (const row of data.rows) {
                const client=link(row.name+' · #'+row.enquiry,section('clients')+'&client='+row.client);
                const tag=el('strong',row.state,['Escalated','Overdue'].includes(row.state)?'po-error':'');
                const owner=box('',el('strong',row.owner),el('small',Number(row.moved)?'Reassigned':row.reason));
                list.append(box('po-line',client,owner,el('span','Due '+date(row.deadline)),tag));
            }
            if (page>1) list.append(button('Previous',()=>{page--;refresh();}));
            if (page*50<data.total) list.append(button('Next',()=>{page++;refresh();}));
        },()=>({q:search.value.trim(),state:state.value,page}));
        search.oninput=()=>{page=1;clearTimeout(timer);timer=setTimeout(refresh,230);};
        state.onchange=()=>{page=1;refresh();};
        controls.append(button('Refresh',refresh));
        list.append(el('p','Loading enquiries…'));
        panel.append(el('p','Open the client to log a call, sent email or sent WhatsApp. Marking an enquiry read leaves the timer running. Updates every minute.'),controls,list);
    }
    async function overview() {
        alertSummary();
        const [desk,holds] = await Promise.allSettled([api('clients'),api('reservations')]);
        const stats = box('po-grid'), agenda = box('po-card',el('h2','Next follow-ups'));
        function metric(title,count,page,icon) {
            const a = link('',section(page),'po-card po-stat');
            a.append(el('small',title),el('strong',count));
            const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
            const use=document.createElementNS(svg.namespaceURI,'use');
            use.setAttribute('href',cfg.icons+'#po-i-'+icon);
            svg.setAttribute('aria-hidden','true');svg.setAttribute('class','po-icon');
            svg.append(use);a.append(svg);
            stats.append(a);
        }
        if (desk.value) {
            const {reports,agenda:items} = desk.value;
            if (desk.value.overdue) agenda.append(link('Overdue tasks ('+desk.value.overdue+') →',section('schedule'),'po-line'));
            const unread=desk.value.inbox?.length || 0, review=desk.value.review?.length || 0;
            if (unread) agenda.append(link('Unread enquiries ('+unread+(unread===30?'+':'')+') →',section('clients'),'po-line'));
            if (review) agenda.append(link('Review possible duplicates ('+review+(review===20?'+':'')+') →',section('clients'),'po-line'));
            const count = fn=>reports.reduce((n,row)=>n+(fn(row.stage)?Number(row.total):0),0);
            metric('Open leads',count(s=>!['Lost','Sold','Dormant'].includes(s)),'clients','users');
            metric('Proposals',count(s=>s==='Proposal'),'reports','tapu');
            for (const item of items.slice(0,5)) {
                const row = link('',section('schedule'),'po-line');
                row.append(el('strong',item.name),el('span',item.kind),el('time',date(item.due_at),item.due_at*1000<Date.now()?'po-error':''));
                agenda.append(row);
            }
            if (!items.length) agenda.append(el('p','No follow-ups scheduled.'));
            agenda.append(link('Open schedule →',section('schedule')));
        } else agenda.append(el('p',desk.reason.message));
        if (holds.value) {
            const {active,manager} = holds.value;
            metric(manager?'Team holds':'My holds',active.filter(r=>r.event==='held'&&(manager||r.own)).length,'reservations','clock');
            metric(manager?'Approved':'My approvals',active.filter(r=>r.event==='approved'&&(manager||r.own)).length,'reservations','shield-check');
        } else stats.append(el('p',holds.reason.message));
        panel.append(stats,agenda,el('h2','Start a viewing'));
        buildings();
    }
    const selectableDevelopments = developments.filter(d=>inDevelopment(d.id).length);
    let project = selectableDevelopments.find(d=>Number(d.id)===Number(remembered().project))?.id ?? selectableDevelopments[0]?.id;
    let selected = preferredBuilding(project)?.id, query='', status='', serial=0;
    function chooseBuilding() {
        if (!selected) { buildings(); return; }
        const head = box('po-row');
        const projects = field(head,'Development','development',project,'select',selectableDevelopments.map(d=>[d.id,d.title]));
        const select = field(head,'Building','building',selected,'select',inDevelopment(project).map(b=>[b.id,b.title]));
        projects.onchange = ()=>{
            project=Number(projects.value);
            selected=preferredBuilding(project)?.id;
            remember(project,selected);
            render();
        };
        select.onchange = ()=>{selected=Number(select.value);remember(project,selected);render();};
        head.append(link(label('Open viewer →'),building(selected).url));
        panel.append(head);
        return head;
    }
    async function inventory() {
        const head = chooseBuilding();
        if (!head) return;
        const b = building(selected);
        const search = field(head,'Search units','search',query,'search');
        search.placeholder='Code, layout or view';
        const filter = field(head,'Availability','status',status,'select',[['','All units'],['available','Available'],['reserved','Reserved'],['sold','Sold']]);
        if (cfg.inventory) head.append(link('Import & manage units',cfg.inventory));
        const list = box('po-card');
        panel.append(list);
        let timer;
        async function load() {
            const ticket = ++serial;
            list.replaceChildren(el('p','Finding units…'));
            try {
                const {matches} = await api('unit-search?'+new URLSearchParams({building_id:b.id,q:query,statuses:status||'available,reserved,sold'}));
                if (ticket!==serial) return;
                list.replaceChildren(el('small',matches.length+' units'));
                for (const row of matches) {
                    const line = box('po-line',unitLink(b,row),el('span','Floor '+row.floor_number+' · '+row.unit_type),
                        el('span',price(row)),el('span',row.status,'po-tag'));
                    if (cfg.inventory && row.status!=='reserved') {
                        line.append(button('Edit',()=>edit('Unit '+row.unit_code,form=>{
                            field(form,'List price','price',row.price,'number').min='0.01';
                            field(form,'Currency','currency',row.currency,'select',['EUR','GBP','USD','TRY'].map(c=>[c,c]));
                            field(form,'Status','status',row.status,'select',[['available','Available'],['sold','Sold']]);
                        },'Save unit',data=>api('office/stock',{...data,id:row.id,previous:{price:row.price,status:row.status,currency:row.currency}}))));
                    }
                    list.append(line);
                }
            } catch (e) { if (ticket===serial) list.replaceChildren(el('p',e.message)); }
        }
        search.oninput = filter.onchange = ()=>{
            query=search.value; status=filter.value; serial++;
            clearTimeout(timer);
            timer=setTimeout(()=>{if (head.isConnected) load();},220);
        };
        await load();
    }
    async function plans(ticket) {
        if (!chooseBuilding()) return;
        const id = selected;
        const {rows,version} = await api('office/plans?building_id='+id);
        if (ticket!==serial) return;
        const form = el('form','','po-card');
        const rules = box('po-rules');
        function add(rule={label:'',discount_bp:0,deposit_bp:10000,months:0}) {
            const row = box('po-row');
            field(row,'Plan name','label',rule.label);
            field(row,'Discount %','discount',rule.discount_bp/100,'number').max='99.99';
            field(row,'Upfront %','deposit',rule.deposit_bp/100,'number').max='100';
            field(row,'Months','months',rule.months,'number').step='1';
            row.append(button('Remove',()=>row.remove()));
            rules.append(row);
        }
        rows.forEach(add);
        form.append(el('p','Use zero months for full upfront payment. Saving replaces the plans for this building.'),rules,button('Add plan',()=>add()));
        save(form,'Save plans',async ()=>{
            const next = [...rules.children].map(row=>Object.fromEntries([['active',1],...[...row.querySelectorAll('input')].map(i=>[i.name,i.value])]));
            if (!next.length && !confirm('Clear all plans for '+building(id).title+'?')) return;
            await api('office/plans',{building_id:id,rows:next,version});
            if (ticket===serial) await render('Plans saved');
        });
        panel.append(form);
    }
    async function reservations() {
        const {active,manager,hours} = await api('reservations');
        const card = box('po-card',el('small','New holds last '+hours+' hours'));
        function decide(row,op) {
            const label = {approve:'Approve',reject:'Reject',release:'Release'}[op];
            edit(label+' · '+row.unit_code,form=>{
                if (op==='approve') {
                    field(form,'Deposit ('+row.currency+', optional)','depositAmount','','number');
                    field(form,'Receipt reference','receipt_ref');
                } else field(form,'Reason','reason');
            },label,data=>api('reservations',{...data,deposit:data.depositAmount,operation:op,unit_id:row.unit_id,event_id:row.id}));
        }
        for (const row of active.filter(r=>manager||r.own)) {
            const held = row.event==='held', b = building(row.building_id);
            const line = box('po-line',b?unitLink(b,row):el('strong',row.unit_code),el('span',b?.title||''),
                el('span',row.advisor+' · '+row.client_ref),el('span',held?'Until '+date(row.expires):'Approved'));
            if (held && manager) line.append(button('Approve',()=>decide(row,'approve')),button('Reject',()=>decide(row,'reject')));
            if (manager || held) line.append(button('Release',()=>decide(row,'release')));
            card.append(line);
        }
        if (card.children.length===1) card.append(el('p','No active reservations.'));
        panel.append(card);
    }
    async function staff() {
        const {staff:users} = await api('office/staff');
        const roles = Object.entries(cfg.roles);
        const form = el('form','','po-card po-row');
        field(form,'Full name','name');
        field(form,'Email','email','','email');
        field(form,'Role','role',roles[0][0],'select',roles);
        save(form,'Create and email setup link',async data=>{
            await api('office/staff',{...data,action:'invite'});
            await render('Account created. Check the inbox for the WordPress setup link.');
        });
        const list = box('po-card',el('small','Dedicated Portal accounts'));
        for (const user of users) {
            const row = el('form','','po-line');
            row.append(el('strong',user.name),el('span',user.email));
            field(row,'Role','role',user.role,'select',roles);
            save(row,'Change role',async data=>{
                await api('office/staff',{...data,id:user.id,action:'change'});
                await render('Role updated');
            });
            list.append(row);
        }
        panel.append(form,list);
    }
    function identity(form,brand) {
        const fonts=[['montserrat','Montserrat'],['system','System sans'],['serif','Georgia']];
        const group=box('po-style-fields'),preview=box('po-sample',el('strong'),el('span','Open viewer →'));
        const name=field(group,'Sales office name','name',brand.name);
        field(group,'Logo URL (HTTPS, optional)','logo',brand.logo,'url');
        field(group,'Login image URL (HTTPS, optional)','cover',brand.cover||'','url').required=false;
        const colors={};
        const defaults=getComputedStyle(document.body);
        for (const [key,title] of [['accent','Primary colour'],['secondary','Secondary colour'],['highlight','Highlight colour'],['background','Page background']]) {
            colors[key]=field(group,title,key,brand[key]||defaults.getPropertyValue('--po-'+key).trim(),'color');
        }
        const bodyFont=field(group,'Body font','font',brand.font||'montserrat','select',fonts);
        const heading=field(group,'Heading font','heading',brand.heading||'montserrat','select',fonts);
        const shape=field(group,'Buttons','shape',brand.shape||'pill','select',[['pill','Pera pill'],['rounded','Rounded']]);
        field(group,'Default appearance','appearance',brand.appearance||'light','select',[['light','Light'],['dark','Dark'],['auto','System']]);
        const font=value=>({montserrat:'var(--pera-ui-default-font)',system:'system-ui,sans-serif',serif:'Georgia,serif'})[value];
        function paint() {
            const css=preview.style;
            preview.firstChild.textContent=name.value;
            for (const [key,input] of Object.entries(colors)) css.setProperty('--po-'+key,input.value);
            const rgb=colors.accent.value.slice(1).match(/../g).map(x=>parseInt(x,16)/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);
            const lum=rgb[0]*.2126+rgb[1]*.7152+rgb[2]*.0722;
            css.setProperty('--po-on',lum>.179?'var(--po-black)':'var(--po-paper)');
            css.setProperty('--po-strong',lum>.16?'color-mix(in srgb,var(--po-accent) 40%,var(--po-deep))':'var(--po-accent)');
            css.setProperty('--po-button-radius',shape.value==='pill'?'999px':'8px');
            css.setProperty('--po-font',font(bodyFont.value));
            css.setProperty('--po-heading',font(heading.value));
        }
        group.oninput=paint;paint();
        form.append(preview,group);
    }
    function settings() {
        const form=el('form','','po-card');
        identity(form,cfg.brand);
        save(form,'Save branding',async data=>{
            await api('office/settings',data);
            location.reload();
        });
        panel.append(form);
    }
    async function render(note='') {
        const ticket = ++serial;
        panel.replaceChildren();
        message.textContent='Loading…';
        try {
            if (window.PeraModule) {
                const endpoint='office/'+cfg.page;
                const load=(args={})=>api(endpoint+'?'+new URLSearchParams(args));
                const post=data=>api(endpoint,data);
                const client=id=>section('clients')+'&client='+Number(id);
                const run=async fn=>{
                    try {await fn();} catch(e) {message.textContent=e.message;message.scrollIntoView({block:'nearest'});}
                };
                await window.PeraModule({panel,cfg,message,el,box,field,button,edit,link,save,date,price,section,api,render,client,load,post,run,identity});
            } else await ({home:overview,buildings,inventory,plans,reservations,staff,settings,routing,responses})[cfg.page](ticket);
            if (ticket===serial || cfg.page==='inventory') message.textContent=note;
        } catch (e) {
            if (ticket===serial) message.replaceChildren(e.message,button('Retry',()=>render()));
        }
    }
    render();
})();
