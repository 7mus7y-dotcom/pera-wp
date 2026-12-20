window.PeraModule=async ({panel,el,box,button,link,section,field,load,post,save,identity})=>{
    const data=await load(),form=el('form','','po-card');
    form.append(el('h2','1 · Office identity'));
    identity(form,data.brand);
    field(form,'Office navigation and controls','language',data.language,'select',[['en','English'],['tr','Türkçe']]);
    save(form,'Save and check installation',async values=>{await post(values);try{localStorage.removeItem('po:mode');}catch(_){}location.reload();});
    const health=box('po-card',el('h2','2 · Installation checks'),el('p','Site time zone · '+data.timezone));
    for (const [name,ok] of Object.entries(data.checks)) health.append(box('po-line',el('strong',name),el('span',ok?'Ready':'Check configuration',ok?'':'po-error')));
    const steps=box('po-card',el('h2','3 · Configure your sales office'));
    for (const [key,text] of [['staff','Create staff accounts'],['manage','Load buildings and units'],['plans','Set payment plans'],['routing','Configure lead distribution'],['presentation','Add presentation media']]) {
        steps.append(link(text+' →',section(key),'po-line'));
    }
    panel.append(form,health,steps);
};
