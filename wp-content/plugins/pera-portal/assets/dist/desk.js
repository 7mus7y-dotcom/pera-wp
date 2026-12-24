(() => {
    'use strict';
    const host = document.querySelector('[data-sales-desk]');
    const cfg = window.PeraDeskConfig;
    if (!host || !cfg) return;
    const node = (tag, value = '', cls = '') => {
        const el = document.createElement(tag);
        if (cls) el.className = cls;
        if (value !== '') el.textContent = value;
        return el;
    };
    const button = (label, action, cls = '') => {
        const b = node('button', cfg.labels?.[label]||label, cls);
        b.type = 'button';
        b.onclick = action;
        return b;
    };
    const group = (...items) => {
        const g = node('div', '', 'pd-row');
        g.append(...items);
        return g;
    };
    const date = stamp => new Date(Number(stamp) * 1000).toLocaleString([], {dateStyle:'medium',timeStyle:'short'});
    const dialog = node('dialog','','pd-dialog');
    dialog.setAttribute('aria-label','Sales desk');
    const main = node('div','','pd-main');
    const notice = node('div','','pd-notice');
    notice.setAttribute('role','status');
    const title = node('h2','Sales desk');
    const close = button('Close', () => dialog.close());
    const top = group(title,close);
    top.classList.add('pd-head');
    dialog.append(top,notice,main);
    const bar = group();
    host.append(bar,dialog);
    let current = null, serial = 0, timer, busy = false;
    let tab = 'Clients', page = 1, q = '', stage = '', advisor = '';
    const stages = cfg.stages;
    const handoffKey = 'pera-desk-launch:' + cfg.scope;
    const buildings = [...document.querySelectorAll('.pera-portal-building-list__item')].map(row =>
        [row.querySelector('a').href,row.querySelector('.pera-portal-building-list__title').textContent.trim()]);
    function field(parent, label, name, value, type = 'text', options = []) {
        const wrap = node('label', cfg.labels?.[label]||label);
        const el = node(type === 'select' || type === 'textarea' ? type : 'input');
        if (type === 'select') {
            for (const item of options) {
                const [k,v] = Array.isArray(item) ? item : [item,item];
                el.add(new Option(v,k));
            }
        } else if (type !== 'textarea') el.type = type;
        el.name = name;
        el.value = value ?? '';
        wrap.append(el);
        parent.append(wrap);
        if (type==='tel') window.PeraPortalPhone?.attach(el);
        return el;
    }
    async function api(params, write = false) {
        const url = new URL(cfg.url, location.href);
        const options = {credentials:'same-origin',cache:'no-store',headers:{'X-WP-Nonce':cfg.nonce}};
        if (write) {
            options.method = 'POST';
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(params);
        } else {
            for (const [key,val] of Object.entries(params)) if (val !== '') url.searchParams.set(key,val);
        }
        const res = await fetch(url,options);
        const data = await res.json();
        if (!res.ok) throw Error(data.message || 'Unable to open the sales desk.');
        return data;
    }
    function reset(label) {
        serial++;
        clearTimeout(timer);
        top.hidden = label === host.dataset.inline;
        title.textContent = label;
        notice.textContent = '';
        main.replaceChildren();
        dialog.scrollTop = 0;
    }
    function renderBar() {
        bar.replaceChildren(button('Sales desk',() => {dialog.showModal(); dashboard();},'pd-primary'));
        if (!current) return;
        bar.append(button(current.name + ' · #' + current.id,() => {dialog.showModal(); detail(current.id);}),
            button('Save shortlist',() => saveUnits(current)),
            button('End session',() => {
                if (!confirm('Clear the active client and viewer selections? The saved record will remain.')) return;
                current = null;
                host.viewer.select(null);
                renderBar();
            }));
    }
    async function write(payload, callback) {
        if (busy) return;
        busy = true;
        notice.textContent = 'Saving…';
        main.inert = true;
        const ticket = serial;
        try {
            const result = await api(payload,true);
            if (ticket === serial) await callback(result.id,result);
        } catch (error) {
            if (ticket === serial) notice.textContent = error.message;
        } finally {
            busy = false;
            main.inert = false;
        }
    }
    function saveUnits(client) {
        const units = host.viewer.units();
        if (!confirm('Replace the saved shortlist for ' + client.name + ' with ' + units.length + ' selected units?')) return;
        if (!dialog.open) { dialog.showModal(); reset('Save shortlist'); }
        write({operation:'shortlist',units,id:client.id,revision:client.revision}, async id => {
            await detail(id);
            if (String(current?.id) === String(id)) notice.textContent = 'Shortlist saved.';
        });
    }
    function submit(form, text, callback) {
        const save = node('button',cfg.labels?.[text]||text,'pd-primary');
        save.type = 'submit';
        form.append(save);
        form.onsubmit = e => {e.preventDefault();callback(Object.fromEntries(new FormData(form)));};
    }
    const profileGroups = [
        ['Customer',[
            ['nationality','Nationality'],['residence','Country of residence'],['language','Preferred language'],
            ['temperature','Lead temperature',['Hot','Warm','Cold']]
        ]],
        ['Apartment requirements',[
            ['layout','Apartment type'],['block','Preferred block'],['floor_min','Minimum floor'],['floor_max','Maximum floor'],
            ['net_min','Minimum net area (m²)'],['view','Preferred view'],['orientation','Orientation'],
            ['balcony','Balcony',['Yes','No']],['terrace','Terrace',['Yes','No']]
        ]],
        ['Purchase',[
            ['budget_min','Minimum budget'],['budget_max','Maximum budget'],['currency','Currency',['TRY','USD','EUR','GBP']],
            ['payment','Payment preference',['Cash','Instalments','Flexible']],['purpose','Purpose',['Investment','Own use','Both']],
            ['citizenship','Citizenship required',['Yes','No']],['purchase_timing','Purchase timeframe']
        ]],
        ['Attribution and consent',[
            ['medium','Marketing medium'],['ad','Advertisement'],['creative','Creative'],
            ['marketing_consent','Marketing consent',['Granted','Declined','Withdrawn']],['consent_reference','Consent date and evidence']
        ]]
    ];
    function profileForm(form,client) {
        for (const [heading,fields] of profileGroups) {
            const section=node('details','','pd-profile');
            section.append(node('summary',cfg.labels?.[heading]||heading));
            const body=node('div','','pd-form');
            for (const [key,label,choices] of fields) {
                const input=field(body,label,key,client.details?.[key]??'',choices?'select':'text',
                    choices?[['','Unspecified'],...choices]:[]);
                if (!choices) input.maxLength=180;
            }
            section.append(body);
            form.append(section);
        }
    }
    function profileText(details) {
        return profileGroups.flatMap(([,fields])=>fields.filter(([k])=>details?.[k])
            .map(([k,label])=>label+': '+details[k])).join(' · ');
    }
    function enquiryText(p) {
        return [[p.name,p.phone,p.email,p.source,p.campaign].filter(Boolean).join(' · '),profileText(p.details),p.message].filter(Boolean).join('\n');
    }
    function inbox(body,data) {
        for (const entry of data.review||[]) {
            const card=node('section','','pd-box');
            card.append(node('strong','Manager review · '+date(entry.received)),node('p',enquiryText(entry.payload)));
            for (const match of entry.matches) {
                const candidate=match.name+' #'+match.id+' · '+match.owner;
                card.append(node('p',[match.phone,match.email].filter(Boolean).join(' · ')),
                    group(button(candidate,()=>detail(match.id)),button('Link enquiry to #'+match.id,()=>{
                        if (confirm('Link this enquiry to '+candidate+' and keep the current owner?')) {
                            write({operation:'resolve',enquiry:entry.id,id:match.id},detail);
                        }
                    })));
            }
            if (!entry.matches.length) card.append(node('p','Contact details changed. Check the original records before linking.'));
            body.append(card);
        }
        if (!data.inbox?.length) return;
        const alerts=node('details','','pd-profile');
        alerts.append(node('summary','Unread enquiries · '+data.inbox.length+(data.inbox.length===30?'+':'')));
        for (const item of data.inbox) {
            alerts.append(group(button(item.name+' · '+date(item.received),()=>detail(item.client)),
                button('Mark read',()=>write({operation:'seen',id:item.client,enquiry:item.id},dashboard))));
        }
        body.append(alerts);
    }
    function watchContact(form,client) {
        const hint=node('div','','pd-match');
        hint.setAttribute('role','status');
        form.append(hint);
        let pending=0,wait;
        function changed() {
            clearTimeout(wait);
            const ticket=++pending;
            hint.replaceChildren();
            const phone=(window.PeraPortalPhone ? window.PeraPortalPhone.value(form.elements.phone) : form.elements.phone.value) || '', email=form.elements.email.value;
            if (!email.includes('@') && phone.replace(/\D/g,'').length<6) return;
            wait=setTimeout(async ()=>{
                try {
                    const check=await api({operation:'check',phone,email},true);
                    if (!hint.isConnected || ticket!==pending) return;
                    const matches=check.matches.filter(m=>Number(m.id)!==Number(client.id));
                    if (!matches.length) return;
                    hint.append(node('p',client.id?'Another client uses these details.':'Matching client found. Saving will record a new enquiry or send it for review.'));
                    for (const m of matches) hint.append(button('Open '+m.name+' #'+m.id,()=>detail(m.id)));
                } catch (_) {
                    if (ticket===pending) hint.textContent='Live check unavailable. Contacts will be checked on save.';
                }
            },350);
        }
        form.elements.phone.oninput=form.elements.email.oninput=changed;
    }
    function edit(client = {}) {
        reset(client.id ? 'Edit client' : 'New lead');
        main.append(button('Back',() => client.id ? detail(client.id) : dashboard()));
        const form = node('form','','pd-form');
        field(form,'Name','name',client.name).required = true;
        field(form,'Phone with country code','phone',client.phone,'tel');
        field(form,'Email','email',client.email,'email');
        field(form,'Stage','stage',client.stage || stages[0],'select',stages);
        field(form,'Lead source','source',client.source);
        field(form,'Campaign','campaign',client.campaign);
        if (cfg.advisors.length) {
            const advisors = cfg.advisors.slice();
            if (!client.id && cfg.autoRoute) advisors.unshift(['auto','Automatic routing']);
            if (client.id && !advisors.some(([id]) => String(id) === String(client.advisor))) advisors.push([client.advisor,client.owner]);
            field(form,'Advisor','advisor',client.advisor || (!client.id && cfg.autoRoute ? 'auto' : cfg.user),'select',advisors);
        }
        watchContact(form,client);
        if (!client.id) field(form,'Enquiry message','message','','textarea').maxLength=4000;
        profileForm(form,client);
        submit(form,client.id ? 'Save changes' : 'Create lead',values => write({
            ...values,operation:client.id ? 'edit' : 'create',id:client.id,revision:client.revision
        },async (id,result)=>{
            if (result.outcome==='review') {
                reset('Sent for manager review');
                main.append(node('p','The enquiry was saved for review. No client was reassigned.'),button('Back to clients',dashboard));
                return;
            }
            await detail(id);
            if (result.outcome==='repeat') notice.textContent='Repeat enquiry attached. Original profile retained.';
        }));
        main.append(form);
    }
    function taskActions(item, after) {
        const finish = op => write({operation:op,id:item.client,task:item.id},after);
        return group(button('Complete',() => finish('complete')),button('Cancel',() => {
            if (confirm('Cancel this scheduled item?')) finish('cancel');
        }));
    }
    function external(label,url) {
        const a = node('a',label);
        a.href = url;
        a.target = '_blank';
        a.rel = 'noopener noreferrer';
        return a;
    }
    function activityForm(client) {
        const form = node('form','','pd-form');
        const kinds = ['Note','Missed appointment','Call','Email sent','Email received','WhatsApp sent','WhatsApp received','Follow-up','Appointment','Payment discussion'];
        const kind = field(form,'Activity','kind','Note','select',kinds);
        const due = field(form,'Local date and time','when','','datetime-local');
        const note = field(form,'Description','note','','textarea');
        note.required = true;
        kind.onchange = () => {
            due.required = ['Follow-up','Appointment'].includes(kind.value);
            due.parentElement.hidden = !due.required;
        };
        kind.onchange();
        submit(form,'Save activity',v => write({operation:'activity',id:client.id,kind:v.kind,note:v.note,
            due:due.required ? Math.floor(new Date(v.when).getTime()/1000) : 0},detail));
        return form;
    }
    function matchPanel(c) {
        const panel=node('details','','pd-profile');
        const summary=node('summary','Matching apartments');
        const body=node('div');
        panel.append(summary,body);
        const d=c.details||{};
        const norm=x=>String(x||'').trim().toLowerCase();
        const choices=buildings.filter(([,name])=>!d.block || norm(name).includes(norm(d.block)));
        const filters={currency:d.currency,price_min:d.budget_min,price_max:d.budget_max,net_size_min:d.net_min,
            floor_number_min:d.floor_min,floor_number_max:d.floor_max,balcony:d.balcony?.toLowerCase(),terrace:d.terrace?.toLowerCase()};
        let ticket=0;
        async function refresh() {
            const stamp=++ticket;
            let count=0,failures=0;
            body.replaceChildren(node('small','Available units only. Confirm payment terms and citizenship eligibility separately.'));
            for (const [url,name] of choices) {
                if (stamp!==ticket || !panel.isConnected) return;
                try {
                    const endpoint=new URL('unit-search',cfg.url);
                    endpoint.searchParams.set('building_id',new URL(url).pathname.split('/').filter(Boolean).pop());
                    endpoint.searchParams.set('statuses','available');
                    for (const [k,v] of Object.entries(filters)) if (v) endpoint.searchParams.set(k,v);
                    const res=await fetch(endpoint,{cache:'no-store',headers:{'X-WP-Nonce':cfg.nonce}});
                    if (!res.ok) throw Error();
                    const data=await res.json();
                    if (stamp!==ticket) return;
                    for (const unit of data.matches) {
                        if (unit.status!=='available' || (d.layout && norm(d.layout)!==norm(unit.unit_type))) continue;
                        if (['view','orientation'].some(k=>d[k] && !String(unit[k]||'').split('|').map(norm).includes(norm(d[k])))) continue;
                        count++;
                        const target=new URL(url);
                        target.searchParams.set('floor_id',unit.floor_id);
                        target.searchParams.set('unit',unit.unit_code);
                        const open=button('View',()=>{
                            sessionStorage.setItem(handoffKey,JSON.stringify({id:c.id,at:Date.now(),path:target.pathname}));
                            location.assign(target.href);
                        });
                        const row=group(node('strong',name+' · '+unit.unit_code),node('span',unit.unit_type+' · '+(unit.price==null?'Unpriced':unit.currency+' '+Number(unit.price).toLocaleString())),open);
                        if (!c.shortlist.map(Number).includes(Number(unit.id))) row.append(button('Shortlist',()=>write({
                            operation:'shortlist',id:c.id,revision:c.revision,units:[...c.shortlist.map(Number),Number(unit.id)]
                        },detail)));
                        body.append(row);
                    }
                } catch (_) {failures++;}
            }
            summary.textContent='Matching apartments · '+count;
            if (failures) body.append(node('p',failures+' buildings could not be checked.'));
            body.append(button('Refresh matches',refresh));
        }
        if (d.layout || d.block || d.view || d.orientation || Object.values(filters).some(Boolean)) setTimeout(refresh,0);
        else panel.ontoggle=()=>{if (panel.open && !ticket) refresh();};
        return panel;
    }
    async function detail(id) {
        reset('Client record');
        main.append(button(host.dataset.inline ? 'Back to '+tab : 'All clients',() => {if (!host.dataset.inline) tab='Clients';dashboard();}));
        const ticket = serial;
        notice.textContent = 'Opening…';
        try {
            const c = await api({id});
            if (ticket !== serial) return;
            notice.textContent = '';
            if (current?.id === c.id) {
                current = c;
                host.viewer.reload(c);
                renderBar();
            }
            title.textContent = c.name + ' · #' + c.id;
            const controls = group(button('Edit client',() => edit(c)));
            if (host.dataset.inline) {const url=new URL(location.href);url.searchParams.set('office','messages');url.searchParams.set('client',c.id);controls.append(external('Communications',url.href));}
            if (host.viewer) {
                controls.append(button('Use in viewer',() => {
                    if (host.viewer.units().length && !confirm('Load the saved shortlist and replace the current viewer selections?')) return;
                    current = c;
                    host.viewer.select(c);
                    renderBar();
                    dialog.close();
                },'pd-primary'));
                if (!current || current.id===c.id) controls.append(button('Save viewer shortlist',() => saveUnits(c)));
            }
            if (!host.viewer && buildings.length) {
                const building = field(controls,'Building','destination',buildings[0][0],'select',buildings);
                controls.append(button('Start viewing', () => {
                    try {
                        sessionStorage.setItem(handoffKey,JSON.stringify({id:c.id,at:Date.now(),path:new URL(building.value).pathname}));
                        location.assign(building.value);
                    } catch (_) { notice.textContent = 'Open a building and choose this client in Sales desk.'; }
                },'pd-primary'));
            }
            if (c.phone) {
                controls.append(external('WhatsApp','https://wa.me/' + c.phone.replace(/\D/g,'')));
                controls.append(external('Call','tel:' + c.phone));
            }
            if (c.email) controls.append(external('Compose email','mailto:' + encodeURIComponent(c.email).replace('%40','@')));
            const info = node('section','','pd-box');
            info.append(node('strong',[c.stage,c.owner,c.source,c.campaign].filter(Boolean).join(' · ')),
                node('p',[c.phone,c.email].filter(Boolean).join(' · ')),controls);
            if (profileText(c.details)) info.append(node('p',profileText(c.details)));
            main.append(info);
            if (buildings.length) main.append(matchPanel(c));
            if (c.enquiries?.length) {
                const history=node('details','','pd-profile');
                history.append(node('summary','Enquiry history · '+c.enquiries.length));
                for (const e of c.enquiries) {
                    const card=node('article','','pd-box');
                    card.append(node('strong',date(e.received)),node('p',enquiryText(e.payload)));
                    if (!Number(e.seen)) card.append(button('Mark read',()=>write({operation:'seen',id:c.id,enquiry:e.id},detail)));
                    history.append(card);
                }
                main.append(history);
            }
            const columns = node('div','','pd-columns');
            const left = node('section'), right = node('section');
            left.append(node('h3','Notes and scheduling'),activityForm(c),
                node('small','Calls, emails and WhatsApp open in your own apps. Log the outcome here.'));
            left.append(node('h3','Recent activity'));
            for (const event of c.events) {
                const card = node('article','','pd-box');
                card.append(node('strong',event.kind + ' · ' + event.by),
                    node('small',date(event.created_at)),node('p',event.note));
                if (+event.due_at) {
                    card.append(node('p',date(event.due_at) + (+event.done_at ? ' · closed' : '')));
                    if (!+event.done_at) card.append(taskActions(event,detail));
                }
                left.append(card);
            }
            right.append(node('h3','Saved shortlist (' + c.shortlist.length + ')'));
            right.append(node('p',c.units.map(u => u.label).join(' · ') || 'No saved units'));
            if (c.viewer_url) right.append(external('Open comparison',c.viewer_url));
            right.append(node('h3','Quotes and payment plans'));
            for (const quote of c.quotes) {
                const card = node('article','','pd-box');
                card.append(external(quote.reference,quote.url),node('p',[quote.building,quote.unit,quote.status].join(' · ')),
                    node('strong',[quote.price,quote.currency,quote.plan].filter(Boolean).join(' ')));
                right.append(card);
            }
            if (!c.quotes.length) right.append(node('p','No linked quotes'));
            right.append(node('h3','Reservation history'));
            for (const row of c.reservations) {
                const card = node('article','','pd-box');
                card.append(node('strong',[row.building,row.unit_code,row.event_type].join(' · ')),node('small',date(row.created_at)));
                right.append(card);
            }
            if (!c.reservations.length) right.append(node('p','No linked reservations'));
            columns.append(left,right);
            main.append(columns);
        } catch (error) { if (ticket===serial) notice.textContent=error.message; }
    }
    function reports(container, data) {
        for (const groupBy of ['Advisor','Source and campaign']) {
            container.append(node('h3',groupBy));
            const groups = new Map();
            for (const row of data.reports) {
                const key = groupBy==='Advisor' ? row.advisor : JSON.stringify([row.source,row.campaign]);
                const label = groupBy==='Advisor' ? data.owners[key] : [row.source,row.campaign].filter(Boolean).join(' · ') || 'Unattributed';
                const bucket = groups.get(key) || {label,total:0};
                bucket.total += Number(row.total);
                bucket[row.stage] = (bucket[row.stage] || 0) + Number(row.total);
                groups.set(key,bucket);
            }
            const table = node('table');
            const head = node('tr');
            for (const name of [groupBy,'Clients','Proposal','Reserved','Sold','Lost','Sold %']) head.append(node('th',name));
            table.append(head);
            for (const row of groups.values()) {
                const tr = node('tr');
                for (const value of [row.label,row.total,row.Proposal||0,row.Reserved||0,row.Sold||0,row.Lost||0,
                    (100*(row.Sold||0)/row.total).toFixed(1)+'%']) tr.append(node('td',value));
                table.append(tr);
            }
            const wrap = node('div','','pd-scroll');
            wrap.append(table);
            container.append(wrap);
        }
        container.append(node('small','Current pipeline stages by assigned advisor. Sold % is sold clients divided by all clients in each group.'));
    }
    function dashboard() {
        reset(host.dataset.inline ? tab : 'Sales desk');
        const tabs = group();
        for (const label of (host.dataset.inline ? [] : ['Clients','Schedule','Reports'])) {
            tabs.append(button(label,() => {tab=label;dashboard();},tab===label?'pd-active':''));
        }
        tabs.append(button('New lead',() => edit(),'pd-primary'));
        const filters = group();
        const search = field(filters,'Find clients','q',q,'search');
        search.placeholder = 'Name, phone, email, ID or campaign';
        search.parentElement.hidden = tab!=='Clients';
        if (cfg.advisors.length) {
            const owner = field(filters,'Advisor','advisor',advisor,'select',[['','All advisors'],...cfg.advisors]);
            owner.onchange = () => {advisor=owner.value;page=1;load();};
        }
        const body = node('div');
        main.append(tabs,filters,body);
        search.oninput = () => {
            q=search.value; page=1; clearTimeout(timer); serial++;
            timer=setTimeout(load,230);
        };
        async function load() {
            const ticket=++serial;
            notice.textContent='Loading…';
            try {
                const data=await api({q,stage,advisor,page});
                if (ticket!==serial) return;
                notice.textContent='';
                body.replaceChildren();
                if (tab==='Reports') return reports(body,data);
                if (tab==='Schedule') {
                    body.append(node('h3','Next appointments and follow-ups'));
                    if (!data.agenda.length) body.append(node('p','No pending items.'));
                    for (const item of data.agenda) {
                        const row=group(button(item.name,() => detail(item.client)),node('strong',item.kind),
                            node('span',date(item.due_at),item.due_at*1000<Date.now()?'pd-late':''),node('span',item.note),
                            node('small',data.owners[item.advisor]),taskActions(item,load));
                        row.classList.add('pd-box');
                        body.append(row);
                    }
                    return;
                }
                if (!q && !stage) inbox(body,data);
                const pipeline=group();
                pipeline.classList.add('pd-stages');
                for (const name of ['',...stages]) {
                    const total=data.reports.reduce((n,r) => n+(!name||r.stage===name?Number(r.total):0),0);
                    pipeline.append(button((name||'All')+' '+total,() => {stage=name;page=1;load();},stage===name?'pd-active':''));
                }
                body.append(pipeline);
                if (!data.rows.length) body.append(node('p','No matching clients.'));
                for (const row of data.rows) {
                    const entry=button('',() => detail(row.id),'pd-client');
                    entry.append(node('strong',row.name+' · #'+row.id),node('span',row.stage),
                        node('small',[data.owners[row.advisor],row.source].filter(Boolean).join(' · ')),
                        node('small',row.due?date(row.due):row.phone||row.email,row.due && row.due*1000<Date.now()?'pd-late':''));
                    body.append(entry);
                }
                const nav=group();
                if (page>1) nav.append(button('Previous',()=>{page--;load();}));
                if (data.more) nav.append(button('Next',()=>{page++;load();}));
                body.append(nav);
            } catch (error) {
                if (ticket===serial) notice.replaceChildren(error.message,button('Retry',load));
            }
        }
        load();
    }
    host.recordPlan = async (id,note) => {
        if (!current || current.id !== id) throw Error('Choose the client again.');
        await api({id,operation:'activity',kind:'Payment discussion',note},true);
        const fresh = await api({id});
        if (current?.id === id) current = fresh;
    };
    if (["Clients","Schedule","Reports"].includes(host.dataset.inline)) {
        tab = host.dataset.inline;
        bar.hidden = close.hidden = true;
        dialog.show();
        const clientId=Number(new URL(location.href).searchParams.get('client'));
        if (tab==='Clients' && Number.isSafeInteger(clientId) && clientId>0) detail(clientId);
        else dashboard();
        return;
    }
    renderBar();
    async function resumeViewing() {
        if (!host.viewer || !cfg.scope) return;
        try {
            const pending = JSON.parse(sessionStorage.getItem(handoffKey) || 'null');
            if (!pending) return;
            sessionStorage.removeItem(handoffKey);
            if (pending.path !== location.pathname || Date.now() - pending.at > 60000) return;
            const c = await api({id:pending.id});
            if (current) return;
            current = c;
            host.viewer.select(c);
            renderBar();
        } catch (_) {
            bar.append(node('small','Choose a client in Sales desk to start a viewing.'));
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',resumeViewing,{once:true});
    else resumeViewing();
})();
