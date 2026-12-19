window.PeraModule=async ({panel,el,box,button,field,edit,save,date,load,post,render,run})=>{
    const {manager,agents,advisors,agreements,referrals}=await load();
    const form=el('form','','po-card po-row');
    if (manager) {
        field(form,'Agency','agency');
        field(form,'Agent account','agent','','select',[['','Choose agent'],...agents]);
        field(form,'Agreement ends','end','','','date');
        field(form,'Protection days','days',60,'','number').step=1;
        field(form,'Commission %','commission',0,'','number');
    } else {
        field(form,'Customer name','name');
        field(form,'Phone with country code','phone','','','tel');
    }
    save(form,manager?'Save agreement':'Register customer',async data=>{
        if (manager) data.end=Math.floor(new Date(data.end+'T23:59:59').getTime()/1000);
        await post({...data,action:manager?'agreement':'register'});await render('Saved');
    });
    const list=box('po-card',el('h2','Registrations'));
    for (const ref of referrals) {
        const p=ref.payload;
        const row=box('po-line',el('strong',p.name),el('span',p.agency+' · '+p.agent),el('span',p.phone),
            el('span',ref.state+(p.expires?' · '+date(p.expires):'')));
        if (manager && ref.state==='Review') {
            if (p.existing) row.append(el('strong','Existing CRM contact','po-error'));
            const decide=(action,data={})=>post({id:ref.id,revision:ref.revision,action,...data});
            row.append(button('Review',()=>edit(p.name,body=>{
                body.append(el('p','Existing owners are retained. Approval grants protection for up to '+p.days+' days.'));
                field(body,'Advisor for new leads','advisor','','select',[['','Choose'],...advisors]);
            },'Approve protection',data=>decide('approve',data))),button('Reject',()=>run(async()=>{
                if (confirm('Reject this registration?')) {await decide('reject');await render('Rejected');}
            })));
        }
        list.append(row);
    }
    const terms=box('po-card',el('h2','Agreement history'));
    for (const a of agreements) {
        const p=a.payload;
        terms.append(box('po-line',el('strong',p.agency),el('span',p.agent),el('span',p.days+' days · '+p.commission/100+'%'),el('span','Until '+date(p.end))));
    }
    panel.append(form,list,terms);
};
