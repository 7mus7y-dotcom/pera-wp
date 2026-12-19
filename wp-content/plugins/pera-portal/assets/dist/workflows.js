window.PeraModule=async ({panel,el,box,field,load,save,post,render})=>{
    const {hours}=await load();
    const form=el('form','','po-card');
    form.append(el('h2','Automatic follow-ups'),el('p','Choose elapsed hours after each event. Zero turns the rule off. Tasks appear in the assigned advisor’s schedule and calendar.'));
    for (const [name,value] of Object.entries(hours)) {
        const input=field(form,name,name,value,'number');
        input.max=720;input.step=1;
    }
    save(form,'Save rules',async data=>{await post(data);await render('Rules saved');});
    panel.append(form);
};
