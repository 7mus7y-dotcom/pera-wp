window.PeraModule=async ({panel,el,box,button,link,field,date,client,load,post,run,message})=>{
    const head=box('po-row'),board=box('ps-board');
    const search=field(head,'Find leads','search','','search');
    head.append(button('Refresh',()=>run(refresh)));
    panel.append(head,board);
    let serial=0,timer,moving=false,drag=null;
    async function move(row,stage) {
        if (moving || stage===row.stage) return;
        if (['Sold','Reserved'].includes(stage) && !confirm('Change the CRM stage only? This does not update inventory or record a payment.')) return;
        moving=true;
        try {
            await post({id:row.id,revision:row.revision,stage});
            message.textContent=row.name+' → '+stage;
        } finally {moving=false;await refresh();}
    }
    async function refresh() {
        const ticket=++serial;
        const q=search.value;
        const {columns}=await load({q});
        if (ticket!==serial) return;
        board.replaceChildren();
        for (const column of columns) {
            const lane=box('ps-lane',el('h2',column.stage+' · '+column.count));
            lane.ondragover=e=>{if (drag) {e.preventDefault();lane.classList.add('ps-over');}};
            lane.ondragleave=()=>lane.classList.remove('ps-over');
            lane.ondrop=e=>{
                e.preventDefault();lane.classList.remove('ps-over');
                if (drag) run(()=>move(drag,column.stage));
            };
            let offset=0;
            function append(part) {
                for (const r of part.rows) {
                    const days=Math.max(0,Math.floor((Date.now()/1000-Number(r.changed||r.created_at))/86400));
                    const d=r.details;
                    const card=box('po-card',link(r.name,client(r.id)),el('small',r.owner+' · '+days+'d in stage'),
                        el('span',[d.nationality,d.layout,d.budget_max&&d.currency+' '+d.budget_max].filter(Boolean).join(' · ')),
                        el('p',r.contacted?'Last contact '+date(r.contacted):'No contact logged'));
                    if (d.temperature) {
                        const temp=el('span',d.temperature,'po-chip');
                        temp.dataset.tone=({Hot:'negative',Warm:'warn',Cold:'cold'})[d.temperature]||'cold';
                        card.children[1].after(temp,' ');
                    }
                    if (r.due) card.append(el('p','Next '+date(r.due),r.due*1000<Date.now()?'po-error':''));
                    const pick=field(card,'Move to','stage',r.stage,'select',columns.map(c=>[c.stage,c.stage]));
                    pick.onchange=()=>run(()=>move(r,pick.value));
                    card.draggable=true;
                    card.ondragstart=e=>{drag=r;e.dataTransfer.setData('text/plain',String(r.id));};
                    card.ondragend=()=>{drag=null;board.querySelectorAll('.ps-over').forEach(n=>n.classList.remove('ps-over'));};
                    lane.append(card);
                }
                offset+=part.rows.length;
                if (part.more) {
                    const more=button('Load more',()=>run(async()=>{
                        const result=await load({q,stage:column.stage,offset});
                        more.remove();append(result.columns[0]);
                    }));
                    lane.append(more);
                }
            }
            append(column);board.append(lane);
        }
    }
    search.oninput=()=>{serial++;clearTimeout(timer);timer=setTimeout(()=>run(refresh),220);};
    await refresh();
};
