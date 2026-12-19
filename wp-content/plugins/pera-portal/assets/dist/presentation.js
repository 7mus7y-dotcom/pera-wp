(()=>{
    const renderer=new URL('showroom.js',document.currentScript.src).href;
    async function display(host,slide) {
        const stage=document.createElement('div'),label=document.createElement('strong');
        stage.className='ps-stage';label.textContent=slide.title+' · '+slide.mode;
        host.replaceChildren(stage,label);
        if (!slide.media) {stage.textContent='Select a configured view';return;}
        if (slide.mode.startsWith('3D')) {
            stage.textContent='Loading model…';
            try {await (await import(renderer)).present(stage,slide.media,slide.mode==='3D night');}
            catch (_) {stage.textContent='Model unavailable. Check the GLB, hosting permissions and WebGL.';}
        } else if (slide.mode==='Tour') {
            const a=document.createElement('a');a.textContent='Open virtual tour';a.href=slide.media;
            a.rel='noopener noreferrer';a.target='_blank';stage.append(a);
        } else {
            const img=document.createElement('img');img.alt=slide.title;img.src=slide.media;stage.append(img);
        }
    }
    const guest=document.querySelector('#ps-screen');
    if (guest) {
        const [owner,token]=location.hash.slice(1).split('.');
        let previous='';
        const poll=async()=>{
            try {
                const r=await fetch(guest.dataset.screen,{method:'POST',credentials:'omit',headers:{'Content-Type':'application/json'},body:JSON.stringify({owner,token})});
                if (!r.ok) {guest.textContent='This session has ended.';return;}
                const data=await r.json(),key=JSON.stringify(data);
                if (previous!==key) {previous=key;display(guest,data);}
            } catch (_) {previous='';guest.textContent='Reconnecting…';}
            setTimeout(poll,4000);
        };
        poll();return;
    }
    window.PeraModule=async ({panel,cfg,el,box,button,link,field,edit,api,load,post,run,message})=>{
        if (!cfg.buildings.length) {panel.textContent='Publish a building first.';return;}
        const toolbar=box('po-row'),modes=box('po-row'),host=box('ps-show'),share=box('po-row');
        const building=field(toolbar,'Building','building',cfg.buildings[0].id,'select',cfg.buildings.map(b=>[b.id,b.title]));
        const unit=field(toolbar,'Apartment','unit',0,'select',[[0,'Whole building']]);
        const state=()=>({building:building.value,unit:unit.value});
        let serial=0,slide,token='',sync=Promise.resolve();
        const session=el('input');
        session.readOnly=true;session.setAttribute('aria-label','Viewer link');
        session.onclick=()=>session.select();
        const start=button('Share for 30 minutes',()=>run(async()=>{
            const result=await post({...state(),mode:slide.mode,action:'start'});
            token=result.token;
            session.value=cfg.home+'?office=watch#'+result.owner+'.'+token;
            share.replaceChildren(session,button('End session',()=>run(async()=>{
                await post({action:'stop'});token='';share.replaceChildren(start);
            })));
            session.select();
        }));
        share.append(start);
        panel.append(toolbar,host,modes,share,el('small','Only the selected slide is shared. The link expires after 30 minutes. Tours open separately.'));
        function select(mode) {
            slide.mode=mode;
            slide.media=slide.assets[mode==='3D night'?'3D':mode]||'';
            display(host,slide);start.disabled=!slide.media;
            if (mode==='Masterplan' && !+unit.value) {
                const img=host.querySelector('img');
                const map=box('ps-map');
                img.replaceWith(map);map.append(img);
                for (const pin of Object.values(slide.pins||{})) {
                    const b=cfg.buildings.find(b=>+b.id===pin.target);
                    if (!b) continue;
                    const jump=button(b.title,()=>{building.value=b.id;run(()=>open(true));});
                    jump.style.left=pin.x+'%';jump.style.top=pin.y+'%';
                    map.append(jump);
                }
                if (slide.editable) {
                    img.title='Select a position to add or remove a building marker';
                    img.onclick=e=>{
                        const rect=img.getBoundingClientRect();
                        const x=100*(e.clientX-rect.left)/rect.width,y=100*(e.clientY-rect.top)/rect.height;
                        edit('Map marker',form=>{
                            field(form,'Destination','target',building.value,'select',cfg.buildings.map(b=>[b.id,b.title]));
                            field(form,'Change','change','set','select',[['set','Place marker here'],['clear','Remove marker']]);
                        },'Save',data=>post({...state(),action:'pin',target:data.target,x,y,remove:data.change==='clear'}));
                    };
                }
            }
            if (token && slide.media) {
                const action={...state(),mode,action:'sync',token};
                sync=sync.then(()=>post(action)).catch(e=>{message.textContent=e.message;});
            }
        }
        async function open(reload) {
            const ticket=++serial;
            start.disabled=true;modes.replaceChildren();host.textContent='Loading…';
            if (reload) {
                const data=await api('unit-search?building_id='+building.value);
                if (ticket!==serial) return;
                unit.replaceChildren(new Option('Whole building','0'));
                for (const r of data.matches) unit.add(new Option(r.unit_code+' · '+r.unit_type,r.id));
            }
            const data=await load(state());
            if (ticket!==serial) return;
            slide=data;
            const keys=Object.keys(slide.assets);
            if (slide.assets['3D']) keys.push('3D night');
            for (const key of keys) modes.append(button(key,()=>select(key)));
            modes.append(button('Full screen',()=>run(()=>host.requestFullscreen())));
            const target=new URL(cfg.buildings.find(b=>String(b.id)===building.value).url);
            if (+unit.value) {
                const r=(await api('unit-search?building_id='+building.value)).matches.find(r=>String(r.id)===unit.value);
                if (ticket!==serial) return;
                if (r) {target.searchParams.set('floor_id',r.floor_id);target.searchParams.set('unit',r.unit_code);}
            }
            modes.append(link('Interactive viewer →',target.href));
            if (slide.editable) modes.append(button('Configure media',()=>{
                const record=state();
                edit(slide.title,form=>{
                    form.append(el('p','Enter HTTPS links to images, a self-contained GLB or a virtual tour.'));
                    for (const name of ['Day','Night','3D','Furnished','Unfurnished','Tour','Masterplan']) field(form,name,name,slide.assets[name]||'','', 'url').required=false;
                },'Save media',async media=>{
                    if (token) await post({action:'stop'});
                    await post({...record,action:'media',media});
                });
            }));
            select(keys[0]||'');
        }
        building.onchange=()=>run(()=>open(true));unit.onchange=()=>run(()=>open(false));await open(true);
    };
})();
