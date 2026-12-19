window.PeraModule=async ({panel,el,box,button,field,save,date,load,post,render,run})=>{
    const {visits,advisors,today}=await load();
    const form=el('form','','po-card po-row');
    field(form,'Visitor','name');
    field(form,'Phone with country code','phone','','','tel');
    field(form,'Accompanying guests','guests').required=false;
    field(form,'Advisor for new visitors','advisor','','select',[['','Choose'],...advisors]);
    save(form,'Check in',async data=>{await post(data);await render('Visit registered');});
    panel.append(form);
    const headings=['Waiting','Meeting','Completed'];
    const grid=box('po-grid');
    for (const state of headings) {
        const rows=visits.filter(v=>v.state===state);
        const card=box('po-card',el('small',state),el('h2',rows.length));
        for (const v of rows) {
            const line=box('po-line',el('strong',v.payload.name),el('span',[v.advisor,v.payload.agency,v.payload.guests,date(v.created)].filter(Boolean).join(' · ')));
            if (state!=='Completed') line.append(button(state==='Waiting'?'Start meeting':'Finish',()=>run(async()=>{
                await post({action:'advance',id:v.id,revision:v.revision});await render('Visit updated');
            })));
            card.append(line);
        }
        grid.append(card);
    }
    const appointments=box('po-card',el('h2','Today’s appointments'));
    for (const item of today) appointments.append(box('po-line',el('strong',item.name),el('span',item.owner),el('span',date(item.due_at))));
    if (!today.length) appointments.append(el('p','No upcoming appointments today.'));
    panel.append(grid,appointments,button('Refresh',()=>render()));
};
