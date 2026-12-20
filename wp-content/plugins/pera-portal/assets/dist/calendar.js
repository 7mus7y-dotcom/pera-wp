window.PeraModule=async ({panel,el,box,button,link,field,date,client,load,api,run})=>{
    const head=box('po-row'),title=el('h2'),grid=box('ps-calendar'),agenda=box('po-card');
    let anchor=new Date(),serial=0,rows=[];
    const dayKey=d=>[d.getFullYear(),d.getMonth(),d.getDate()].join('-');
    const change=amount=>{if(mode.value==='month') anchor=new Date(anchor.getFullYear(),anchor.getMonth()+amount,1);
        else anchor.setDate(anchor.getDate()+amount*(mode.value==='week'?7:1));run(refresh);};
    head.append(button('Previous',()=>change(-1)),button('Today',()=>{anchor=new Date();run(refresh);}),button('Next',()=>change(1)));
    const mode=field(head,'View','view','month','select',[['month','Month'],['week','Week'],['day','Day']]);
    const query=field(head,'Client or advisor','search','','search');
    panel.append(head,title,grid,agenda);
    function paint() {
        const q=query.value.toLowerCase();
        const active=rows.filter(r=>[r.name,r.note,r.owner].join(' ').toLowerCase().includes(q));
        const byDay=new Map();
        agenda.replaceChildren(el('h2','Appointments and follow-ups'));
        for (const r of active) {
            const key=dayKey(new Date(r.due_at*1000));
            byDay.set(key,(byDay.get(key)||0)+1);
            const line=box('po-line',link(r.name,client(r.client)),el('span',r.owner+' · '+r.kind),el('span',date(r.due_at),!Number(r.done_at)&&r.due_at*1000<Date.now()?'po-error':''),el('span',r.note));
            if (+r.done_at) line.append(el('small','Closed'));
            else for (const op of ['complete','cancel']) line.append(button(op==='complete'?'Complete':'Cancel',()=>run(async()=>{
                if (op==='cancel' && !confirm('Cancel this item?')) return;
                await api('clients',{operation:op,id:r.client,task:r.id});await refresh();
            })));
            agenda.append(line);
        }
        if (!active.length) agenda.append(el('p','No items for this period.'));
        for (const b of grid.children) {
            const total=byDay.get(b.dataset.day)||0;
            b.dataset.today=String(b.dataset.day===dayKey(new Date()));
            b.dataset.active=String(total>0);
            b.replaceChildren(el('small',b.dataset.label),el('span',total||'–'));
            b.setAttribute('aria-label',b.dataset.label+' · '+total+' items');
        }
    }
    async function refresh() {
        const ticket=++serial;
        const begin=new Date(anchor.getFullYear(),anchor.getMonth(),mode.value==='month'?1:anchor.getDate());
        if (mode.value==='week') begin.setDate(begin.getDate()-(begin.getDay()+6)%7);
        const end=new Date(begin);
        if (mode.value==='month') end.setMonth(end.getMonth()+1);
        else end.setDate(end.getDate()+(mode.value==='week'?7:1));
        const result=await load({start:begin.getTime()/1000,end:end.getTime()/1000});
        if (ticket!==serial) return;
        rows=result.items;
        title.textContent=begin.toLocaleDateString([],mode.value==='month'?{month:'long',year:'numeric'}:{dateStyle:'medium'})+(result.limited?' · First 2,000 items':'');
        grid.replaceChildren();
        if (mode.value!=='day') for (let d=new Date(begin);d<end;d.setDate(d.getDate()+1)) {
            const current=new Date(d),b=button('',()=>{anchor=current;mode.value='day';run(refresh);});
            b.dataset.day=dayKey(current);
            b.dataset.label=d.toLocaleDateString([],{weekday:'short',day:'numeric'});
            if (d.getTime()===begin.getTime()) b.style.gridColumnStart=(d.getDay()+6)%7+1;
            grid.append(b);
        }
        paint();
    }
    mode.onchange=()=>run(refresh);
    query.oninput=paint;
    await refresh();
};
