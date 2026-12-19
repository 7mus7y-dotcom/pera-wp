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
        const n = el('button',text);
        n.type = 'button';
        n.onclick = action;
        return n;
    }
    function field(parent,label,name,value='',type='text',options=[]) {
        const wrap = el('label',label);
        const n = el(type==='select' ? 'select' : 'input');
        if (type==='select') {
            for (const [id,title] of options) n.add(new Option(title,id));
        } else n.type = type;
        n.name = name;
        n.value = value ?? '';
        n.required = !['search','logo','receipt_ref','depositAmount'].includes(name);
        if (type==='number') { n.min='0'; n.step='0.01'; }
        wrap.append(n);
        parent.append(wrap);
        return n;
    }
    const section = key => cfg.home+'?office='+key;
    const date = stamp => new Date(Number(stamp)*1000).toLocaleString([],{dateStyle:'medium',timeStyle:'short'});
    const price = row => row.price == null ? 'No price' : row.currency+' '+Number(row.price).toLocaleString();
    const building = id => cfg.buildings.find(b=>Number(b.id)===Number(id));
    const unitLink = (b,row) => link(row.unit_code,b.url+'?'+new URLSearchParams({floor_id:row.floor_id,unit:row.unit_code}));
    async function api(path,body) {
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
        const submit = el('button',title);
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
    function buildings() {
        const grid = box('po-grid');
        for (const b of cfg.buildings) {
            const card = link('',b.url,'po-card po-project');
            card.append(el('small','Development'),el('h2',b.title),el('span','Open viewer →'));
            grid.append(card);
        }
        panel.append(grid);
        if (!cfg.buildings.length) panel.append(el('p','No published buildings yet.'));
    }
    async function overview() {
        const [desk,holds] = await Promise.allSettled([api('clients'),api('reservations')]);
        const stats = box('po-grid'), agenda = box('po-card',el('h2','Next follow-ups'));
        function metric(title,count,page) {
            const a = link('',section(page),'po-card po-stat');
            a.append(el('small',title),el('strong',count));
            stats.append(a);
        }
        if (desk.value) {
            const {reports,agenda:items} = desk.value;
            const unread=desk.value.inbox?.length || 0, review=desk.value.review?.length || 0;
            if (unread) agenda.append(link('Unread enquiries ('+unread+(unread===30?'+':'')+') →',section('clients'),'po-line'));
            if (review) agenda.append(link('Review possible duplicates ('+review+(review===20?'+':'')+') →',section('clients'),'po-line'));
            const count = fn=>reports.reduce((n,row)=>n+(fn(row.stage)?Number(row.total):0),0);
            metric('Open leads',count(s=>!['Lost','Sold','Dormant'].includes(s)),'clients');
            metric('Proposals',count(s=>s==='Proposal'),'reports');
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
            metric(manager?'Team holds':'My holds',active.filter(r=>r.event==='held'&&(manager||r.own)).length,'reservations');
            metric(manager?'Approved':'My approvals',active.filter(r=>r.event==='approved'&&(manager||r.own)).length,'reservations');
        } else stats.append(el('p',holds.reason.message));
        panel.append(stats,agenda,el('h2','Start a viewing'));
        buildings();
    }
    let selected = cfg.buildings[0]?.id, query='', status='', serial=0;
    function chooseBuilding() {
        if (!selected) { buildings(); return; }
        const head = box('po-row');
        const select = field(head,'Building','building',selected,'select',cfg.buildings.map(b=>[b.id,b.title]));
        select.onchange = ()=>{selected=select.value;render();};
        head.append(link('Open viewer →',building(selected).url));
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
    function settings() {
        const form = el('form','','po-card');
        field(form,'Sales office name','name',cfg.brand.name);
        field(form,'Logo URL (HTTPS, optional)','logo',cfg.brand.logo,'url');
        field(form,'Accent colour','accent',cfg.brand.accent,'color');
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
            await ({home:overview,buildings,inventory,plans,reservations,staff,settings})[cfg.page](ticket);
            if (ticket===serial || cfg.page==='inventory') message.textContent=note;
        } catch (e) {
            if (ticket===serial) message.replaceChildren(e.message,button('Retry',()=>render()));
        }
    }
    render();
})();
