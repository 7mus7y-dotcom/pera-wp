window.PeraModule=async ({panel,load,post,el,box,link,section,client,save,field,render,date})=>{
    const id=Number(new URL(location.href).searchParams.get('client'));
    const data=await load({client:id});
    if (!id) {
        const list=box('po-card',el('h2','Recent conversations'));
        for (const r of data.rows) list.append(box('po-line',link(r.name,section('messages')+'&client='+r.id),el('span',r.kind),el('span',r.note),el('span',date(r.created_at))));
        if (!data.rows.length) list.append(el('p','Open a client record to start a conversation.'));
        panel.append(list);
        return;
    }
    panel.append(link(data.name+' · Client timeline',client(id)));
    for (const channel of ['Email','WhatsApp']) {
        const wa=channel==='WhatsApp';
        if (wa?(!data.wa || !data.templates.length):!data.email) continue;
        const form=el('form','','po-card');
        form.append(el('h2',channel));
        if (!wa) field(form,'Subject','subject');
        if (wa) field(form,'Approved template','message',data.templates[0],'select',data.templates.map(t=>[t,t]));
        else {
            const label=el('label','Message'),area=el('textarea');
            area.name='message';area.required=true;area.rows=6;label.append(area);form.append(label);
        }
        const request_id=crypto.randomUUID();
        save(form,'Send '+channel,async values=>{
            if (!confirm('Send this '+channel+' to '+data.name+' now?')) return;
            await post({...values,channel,request_id,client:id});await render('Accepted for sending');
        });
        panel.append(form);
    }
    const list=box('po-card',el('h2','Outgoing messages'));
    list.append(el('p','Sending needs a configured channel, contact details and recorded consent. See the client timeline for incoming enquiries.'));
    for (const r of data.deliveries) list.append(box('po-line',el('strong',r.payload.channel),el('span',r.payload.message),el('span',r.state),el('small',date(r.created))));
    panel.append(list);
};
