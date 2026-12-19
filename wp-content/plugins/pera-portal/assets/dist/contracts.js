window.PeraModule=async ({panel,load,post,el,field,edit,link,client,section,box,button,date})=>{
    const page=Math.max(1,Number(new URL(location.href).searchParams.get('page'))||1);
    const {contracts,approved,more}=await load({page});
    const money=(c,v)=>c+' '+(Number(v)/100).toLocaleString([],{minimumFractionDigits:2});
    const holds=box('po-card',el('h2','Approved reservations'));
    for (const r of approved) {
        const convert=()=>edit('Sign · '+r.name,form=>{
            form.append(el('p',r.building+' · '+r.code+' · Deposit '+money(r.currency,r.deposit)));
            field(form,'Signed contract reference','reference');
            field(form,'Final price · '+r.currency,'total',r.list/100,'number').min=String(Math.max(.01,r.deposit/100));
            field(form,'Commission %','rate',0,'number').max='100';
            field(form,'Discount approval reason','reason').required=false;
            const count=field(form,'Instalments after deposit','months',1,'number');
            count.min=1;count.max=360;count.step=1;
            field(form,'First payment due','first','',null,'date');
        },'Approve price and mark sold',async data=>{
            if (!confirm('Confirm signed sale of '+r.code+' for '+r.currency+' '+data.total+'?')) throw Error('Sale not recorded.');
            await post({...data,action:'convert',event:r.event,unit:r.unit});
        });
        holds.append(box('po-line',el('strong',r.name),el('span',r.building+' · '+r.code),el('span',money(r.currency,r.list)),button('Convert to sale',convert)));
    }
    if (!approved.length) holds.append(el('p','Approve a client-linked reservation to start a sale.'));
    panel.append(holds,el('h2','Contract register'));
    for (const row of contracts) {
        const p=row.payload, cash=v=>money(p.currency,v),active=row.state==='Active';
        const card=box('po-card',link(p.buyer+' · '+p.ref,client(p.client)),el('p',[p.unit,row.state,p.contract_date,cash(p.total)].join(' · ')));
        const remaining=active?p.total-p.paid:p.paid;
        card.append(el('strong',(active?'Outstanding ':'Refundable ')+cash(remaining)),el('p','Net receipts '+cash(p.paid)+' · Commission '+cash(active?p.commission:0)+' · Discount '+cash(p.discount)+' '+p.reason));
        const detail=el('details');
        detail.append(el('summary','Schedule and ledger'));
        let credit=p.paid-p.deposit;
        if (active) for (const r of p.schedule) {
            const due=Math.max(0,r.amount-credit);
            detail.append(box('po-line',el('span',r.date),el('span',cash(r.amount)),el('strong',due?'Due '+cash(due):'Paid')));
            credit=Math.max(0,credit-r.amount);
        }
        for (const r of p.ledger) detail.append(box('po-line',el('span',r.reference),el('span',date(r.at)),el('strong',cash(r.amount))));
        if (p.cancellation) detail.append(el('p',p.cancellation.reason));
        card.append(detail);
        const record=action=>edit(p.ref+' · '+action,form=>{
            if (action==='cancel') field(form,'Cancellation reason','reason');
            else {
                field(form,'Receipt reference','reference');
                field(form,'Amount · '+p.currency,'amount',remaining/100,'number').max=remaining/100;
            }
        },action==='cancel'?'Cancel sale and release unit':'Record '+action,async data=>{
            if (!confirm('Record '+action+' on '+p.ref+'?')) throw Error('No changes made.');
            await post({...data,action,id:row.id,revision:row.revision,unit:row.subject});
        });
        if (remaining) card.append(button(active?'Record payment':'Record refund',()=>record(active?'payment':'refund')));
        if (active) card.append(button('Cancel contract',()=>record('cancel')));
        panel.append(card);
    }
    if (page>1) panel.append(link('Previous ',section('contracts')+'&page='+(page-1)));
    if (more) panel.append(link('Next →',section('contracts')+'&page='+(page+1)));
};
