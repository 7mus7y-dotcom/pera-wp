window.PeraModule=async ({panel,cfg,el,box,button,load,save,post,field,render})=>{
    const {columns}=await load();
    const form=el('form','','po-card'),preview=box('po-card');
    const download=button('CSV template',()=>{
        const a=el('a');
        a.href='data:text/csv;charset=utf-8,'+encodeURIComponent(columns.join(',')+'\r\n');
        a.download='lead-template.csv';a.click();
    });
    form.append(el('h2','Existing leads'),el('p','Supply up to 100 rows. Each needs a unique external_id, a name and a phone number or email. Reuse the same IDs for retries from this account. Existing contacts retain their advisor.'),download);
    field(form,'CSV or XLSX','sheet','','file').accept='.csv,.xlsx';
    save(form,'Preview enquiries',async ()=>{
        preview.replaceChildren();
        const response=await fetch(cfg.rest+'office/imports',{method:'POST',credentials:'same-origin',headers:{'X-WP-Nonce':cfg.nonce},body:new FormData(form)});
        const result=await response.json();
        if (!response.ok) throw Error(result.message);
        const confirmForm=el('form');
        preview.append(confirmForm);
        for (const r of result.rows) confirmForm.append(box('po-line',el('strong',r.name),el('span',r.phone||r.email),el('span',r.source||'')));
        save(confirmForm,'Submit '+result.rows.length+' enquiries',async ()=>{
            const saved=await post({rows:result.rows});
            await render(saved.accepted+' submissions accepted, including any retries');
        });
    });
    panel.append(form,preview);
};
