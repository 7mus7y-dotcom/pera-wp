window.PeraModule=async ({panel,load,post,el,box,button,field,edit,run})=>{
    const head=box('po-row'),body=box(''),data=await load();
    const from=field(head,'From','from',data.report.from,'date');
    const to=field(head,'Through','to',data.report.to,'date');
    const archive=field(head,'Weekly reports','archive','','select',[['','Live report'],...data.archive]);
    const fmt=v=>v==null?'—':Number(v).toLocaleString([],{maximumFractionDigits:2});
    const money=v=>fmt(v/100);
    let serial=0;
    async function refresh() {
        const ticket=++serial;
        const result=await load(archive.value?{snapshot:archive.value}:{from:from.value,to:to.value});
        if (ticket===serial) show(result.report);
    }
    for (const input of [from,to,archive]) input.onchange=()=>{if (input!==archive) archive.value='';run(refresh);};
    if (data.manager) head.append(button('Record campaign spend',()=>edit('Campaign spend',form=>{
        field(form,'Campaign as entered in CRM','campaign');
        field(form,'Unique invoice reference','reference');
        field(form,'Date','date',to.value,'date');
        field(form,'Amount','amount','','number');
        field(form,'Currency','currency','USD','select',['USD','TRY','EUR','GBP'].map(c=>[c,c]));
    },'Record expense',post)));
    panel.append(head,body);
    function table(title,headers,rows) {
        const wrap=box('po-card ps-table',el('h2',title)),t=el('table');
        for (const [i,row] of [headers,...rows].entries()) {
            const tr=el('tr');
            row.forEach(value=>tr.append(el(i?'td':'th',value)));
            t.append(tr);
        }
        wrap.append(t);body.append(wrap);
    }
    function show(r) {
        body.replaceChildren(el('h2',r.from+' – '+r.to));
        const grid=box('po-grid');
        for (const [k,v] of Object.entries(r.summary)) grid.append(box('po-card po-stat',el('small',k.replaceAll('_',' ')),el('strong',fmt(v))));
        body.append(grid,el('p','Stock and outstanding balances are current at report generation. Conversion counts new clients with an active signed contract in the period. Receipts are net of recorded refunds.'));
        table('Sales and inventory',['Currency','Signed','Net receipts','Outstanding','Available value','Per gross m²','Commission','Advertising'],
            Object.entries(r.money).map(([c,v])=>[c,money(v.signed),money(v.receipts),money(v.balance),money(v.remaining),v.area?money(v.area_value/v.area):'—',v.commission==null?'—':money(v.commission),money(v.spend)]));
        const chart=box('ps-chart po-card',el('h2','Availability by building'));
        for (const b of Object.values(r.stock)) {
            const total=b.available+b.reserved+b.sold;
            if (!total) continue;
            const bar=box('ps-bar');
            bar.setAttribute('aria-hidden','true');
            for (const value of [b.available,b.reserved,b.sold]) {
                const segment=el('span');segment.style.width=100*value/total+'%';bar.append(segment);
            }
            chart.append(box('',el('strong',b.name),bar,el('span',b.available+' available · '+b.reserved+' reserved · '+b.sold+' sold')));
        }
        if(chart.children.length>1) body.append(chart);
        table('Buildings',['Building','Available','Reserved','Sold'],Object.values(r.stock).map(v=>[v.name,v.available,v.reserved,v.sold]));
        if (!r.agents) return;
        table('Team',['Advisor','Leads','Appointments','Meetings','Contracts'],Object.values(r.agents).map(v=>[v.name,v.leads,v.appointments,v.visits,v.contracts]));
        const rows=[];
        for (const [name,v] of Object.entries(r.campaigns)) {
            if (!Object.keys(v.currencies).length) rows.push([name,v.leads,v.buyers,'—',0,0,0,'—','—','—']);
            for (const [c,m] of Object.entries(v.currencies)) rows.push([name,v.leads,v.buyers,c,m.contracts,money(m.signed),money(m.spend),
                v.leads?money(m.spend/v.leads):'—',m.contracts?money(m.spend/m.contracts):'—',m.spend?fmt(m.signed/m.spend)+'×':'—']);
        }
        table('Campaigns',['Campaign','Leads','New buyers','Currency','Contracts','Signed','Spend','Cost / lead','Cost / sale','ROAS'],rows);
        body.append(el('p','Lead counts repeat across currencies. ROAS uses signed contract value divided by spend in that currency. No exchange rate or profit margin is assumed.'));
    }
    show(data.report);
};
