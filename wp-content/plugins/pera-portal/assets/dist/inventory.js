(() => {
    'use strict';
    const cfg = window.PeraOffice, panel = document.querySelector('#po-panel'), note = document.querySelector('#po-message');
    if (!panel || cfg?.page !== 'manage') return;
    const endpoint = cfg.rest+'office/inventory';
    const statuses = ['available','reserved','sold'];
    const labels = {unit_code:'Apartment code',unit_type:'Layout',price:'List price',net_size:'Net m²',gross_size:'Gross m²'};
    const tr = text => cfg.labels?.[text] || text;
    const label = key => labels[key] || key.replaceAll('_',' ').replace(/^./,c=>c.toUpperCase());
    const el = (tag,text='',cls='') => {
        const node = document.createElement(tag);
        node.className = cls;
        for (const role of ['card','row','grid','stat']) {
            if (node.classList.contains('po-'+role)) node.classList.add('pera-'+role);
        }
        if (tag==='button') node.classList.add('pera-btn','pera-btn--primary');
        if (tag==='select' || tag==='textarea') node.classList.add('pera-input');
        node.textContent = text;
        return node;
    };
    const box = (cls,...items) => {
        const n = el('div','',cls);
        n.append(...items);
        return n;
    };
    const button = (text,fn) => {
        const b = el('button',cfg.labels?.[text]||text);
        b.type='button';
        b.onclick=fn;
        return b;
    };
    function field(parent,name,title,value='',options=null,type='text') {
        const wrap = el('label',cfg.labels?.[title]||title);
        const input = el(options?'select':'input');
        if (options) for (const item of options) {
            input.add(typeof item==='string'?new Option(item,item):new Option(item.name,item.id));
        } else input.type=type;
        if (type!=='checkbox') input.classList.add('pera-input');
        input.name=name;
        input.value=value;
        wrap.append(input);
        parent.append(wrap);
        return input;
    }
    async function api(params={},body=null) {
        const url = new URL(endpoint);
        for (const [k,v] of Object.entries(params)) url.searchParams.set(k,v);
        const headers = {'X-WP-Nonce':cfg.nonce};
        if (body && !(body instanceof FormData)) {
            headers['Content-Type']='application/json';
            body=JSON.stringify(body);
        }
        const res = await fetch(url,{method:body?'POST':'GET',headers,body,cache:'no-store',credentials:'same-origin'});
        const data = await res.json();
        if (!res.ok) throw Error(data.message || 'Inventory request failed.');
        return data;
    }
    let tree, project, building, floor, stock, serial=0;
    const current = (rows,id)=>rows.find(r=>r.id===id)?.id ?? rows[0]?.id ?? 0;
    function modal(title,submit,callback,danger=false) {
        const dialog = el('dialog','','po-editor pi-modal');
        const form = el('form','','po-card');
        const body = box('pi-body');
        const error = el('p','','po-error');
        error.setAttribute('role','alert');
        const cancel = button('Close',()=>dialog.close());
        form.append(el('h2',title),body,error,cancel);
        if (submit) {
            const save = el('button',submit);
            save.type='submit';
            if (danger) {
                save.classList.remove('pera-btn--primary');
                save.classList.add('pera-btn--danger');
                dialog.classList.add('pi-danger-dialog');
            }
            form.append(save);
            form.onsubmit=async event=>{
                event.preventDefault();
                if (save.disabled) return;
                save.disabled=cancel.disabled=true;
                dialog.oncancel=e=>e.preventDefault();
                error.textContent='';
                try {
                    await callback(new FormData(form));
                    dialog.close();
                    dialog.remove();
                } catch (e) { error.textContent=e.message; }
                finally {save.disabled=cancel.disabled=false;dialog.oncancel=null;}
            };
        }
        dialog.append(form);
        panel.append(dialog);
        dialog.onclose=()=>dialog.remove();
        dialog.showModal();
        return body;
    }
    function structure(kind,parent=0) {
        const assign = kind==='assign';
        const form = modal(assign?'Assign building':'New '+kind,assign?'Assign':'Create',async data=>{
            const result = await api({}, {op:'structure',kind,parent,...Object.fromEntries(data)});
            if (kind==='development') project=result.id;
            else if (kind==='floor') floor=result.id;
            else {
                building=result.id;
                project=Number(data.get('parent') || parent);
            }
            await load('Saved');
        });
        if (assign) {
            field(form,'id','Building',building,tree.pera_building);
            field(form,'parent','Development',tree.pera_development[0].id,tree.pera_development);
        } else {
            field(form,'name','Name').required=true;
            if (kind==='floor') field(form,'number','Floor number','',null,'number').required=true;
        }
    }
    function rename(kind,id) {
        const record = tree['pera_'+kind].find(row=>row.id===id);
        if (!record) return;
        const form = modal('Rename '+kind,'Save name',async data=>{
            await api({}, {op:'structure',kind:'rename',record_type:kind,id,name:data.get('name')});
            await load('Name updated');
        });
        const name = field(form,'name','Name',record.name);
        name.required=true;
        name.maxLength=160;
    }
    function deleteFloor(record) {
        const body = modal('Delete floor','Move to Trash',async ()=>{
            await api({}, {op:'structure',kind:'delete_floor',id:record.id,parent:record.parent});
            floor=0;
            await load('Floor moved to Trash');
        });
        body.append(el('p','Move “'+record.name+'” to WordPress Trash? Only empty floors can be deleted. Existing apartments, drawings and other floors will not be deleted.'));
    }
    function deleteDevelopment(record) {
        const body = modal(tr('Delete development'),tr('Move to Trash'),async data=>{
            const confirm_name = data.get('confirm_name');
            if (confirm_name!==record.name) throw Error(tr('Enter the current development name exactly to confirm.'));
            await api({}, {op:'structure',kind:'delete_development',id:record.id,confirm_name});
            project=null;
            building=floor=0;
            await load(tr('Development moved to Trash'));
        },true);
        body.append(el('p',tr('Move “{name}” to WordPress Trash?').replace('{name}',record.name)));
        body.append(el('p',tr('No buildings, apartments, media, quotes or reservations will be deleted. Only an empty development can be removed.')));
        const confirmation=field(body,'confirm_name','Type the development name to confirm');
        confirmation.required=true;
        confirmation.autocomplete='off';
    }
    function developmentDanger(record) {
        if (!record?.can_delete) return;
        const count = record.linked_buildings;
        const blocked = count!==0 || record.trash_available!==true;
        const remove = button('Delete development',()=>deleteDevelopment(record));
        remove.classList.remove('pera-btn--primary');
        remove.classList.add('pera-btn--danger');
        remove.disabled=blocked;
        const description = record.trash_available!==true
            ? tr('WordPress Trash must be enabled before deleting a development.')
            : count!==0
                ? tr('Linked buildings: {count}. All buildings, including drafts and trashed buildings, must be reassigned or resolved first.').replace('{count}',String(count))
                : tr('This development is empty. Deletion moves it to WordPress Trash and leaves all other records untouched.');
        const card = el('section','','po-card pi-danger');
        card.setAttribute('aria-labelledby','pi-danger-title');
        const heading = el('h2',tr('Danger zone'));
        heading.id='pi-danger-title';
        card.append(heading,el('p',record.name,'pi-danger-name'),el('p',description),remove);
        panel.append(card);
    }
    async function load(message='') {
        const ticket = ++serial;
        note.textContent='Loading inventory…';
        panel.replaceChildren();
        try {
            const data = await api();
            if (ticket!==serial) return;
            tree = data;
            const projects = [...tree.pera_development];
            if (tree.pera_building.some(r=>!r.parent)) projects.push({id:0,name:'Unassigned buildings'});
            if (project===null) projects.unshift({id:'',name:tr('Select a development')});
            else project=current(projects,project);
            const buildings=project===null?[]:tree.pera_building.filter(r=>r.parent===project);
            building=current(buildings,building);
            const floors=tree.pera_floor.filter(r=>r.parent===building);
            floor=current(floors,floor);
            const select = box('po-row');
            function picker(name,value,rows,change) {
                if (!rows.length) return;
                const input = field(select,name,name,value,rows);
                input.onchange=()=>{change(input.value===''?null:Number(input.value));load();};
            }
            picker('Development',project??'',projects,v=>project=v);
            picker('Building',building,buildings,v=>building=v);
            picker('Floor',floor,floors,v=>floor=v);
            const actions = box('po-row',button('New development',()=>structure('development')));
            if (project) actions.append(button('New building',()=>structure('building',project)),button('Rename development',()=>rename('development',project)));
            if (tree.pera_development.length && tree.pera_building.length) actions.append(button('Assign building',()=>structure('assign')));
            if (building) actions.append(button('New floor',()=>structure('floor',building)),button('Rename building',()=>rename('building',building)));
            if (building && floor) actions.append(button('3D geometry',geometry),button('Generate 3D model from floor plans',generateGeometry),button('Project history',()=>history()));
            panel.append(box('po-card pi-context',select,actions));
            if (floor) {
                const result = await api({floor_id:floor});
                if (ticket!==serial) return;
                stock=result;
                const selected = floors.find(row=>row.id===floor);
                if (selected?.can_delete) {
                    const remove = button('Delete floor',()=>deleteFloor(selected));
                    remove.classList.remove('pera-btn--primary');
                    remove.classList.add('pera-btn--outline');
                    remove.disabled=stock.units.length>0;
                    if (remove.disabled) remove.title='Remove all apartment records before deleting a floor.';
                    actions.append(remove);
                }
                renderFloor();
            } else panel.append(el('p',project===null?tr('Select a development to manage stock.'):'Create or select a floor to manage apartments.'));
            developmentDanger(tree.pera_development.find(row=>row.id===project));
            note.textContent=message;
        } catch(e) {
            if (ticket===serial) note.replaceChildren(message+' '+e.message,button('Retry',()=>load()));
        }
    }
    function geometry() {
        const body=modal('Building geometry','Save geometry',async form=>{
            form.set('op','geometry');
            form.set('building_id',building);
            await api({},form);
            await load('Building geometry saved');
        });
        body.append(el('p','This replaces the building’s saved 3D geometry. Use Portal JSON with the floor and apartment IDs in the CSV export.'));
        const file=field(body,'model','Geometry file','',null,'file');
        file.required=true;
        file.accept='.json';
    }
    function geometryPreviewDiagram(container,model,selected=0) {
        container.replaceChildren();
        const levels=selected?model.floors.filter(f=>f.id===selected):model.floors;
        if (!levels.length) return;
        const ns='http://www.w3.org/2000/svg', svg=document.createElementNS(ns,'svg');
        svg.setAttribute('role','img');
        svg.setAttribute('aria-label','Exploded axonometric preview of the plan-derived model');
        let left=Infinity,top=Infinity,right=-Infinity,bottomEdge=-Infinity;
        const view=(point,y)=>[point[0]-point[1]*.68,(point[0]+point[1]*.68)*.42-y];
        const draw=(points,cls)=>{
            const polygon=document.createElementNS(ns,'polygon');
            polygon.setAttribute('points',points.map(p=>p.join(',')).join(' '));
            polygon.setAttribute('class',cls);
            svg.append(polygon);
            for (const [px,py] of points) {left=Math.min(left,px);right=Math.max(right,px);top=Math.min(top,py);bottomEdge=Math.max(bottomEdge,py);}
        };
        const x=levels.flatMap(f=>f.outline.map(p=>p[0]));
        const z=levels.flatMap(f=>f.outline.map(p=>p[1]));
        const gap=(Math.max(...x)-Math.min(...x)+(Math.max(...z)-Math.min(...z))*.68)*.42+1;
        // Explode vertically so the unit selection shapes on every storey remain visible.
        // Actual base and height are retained in the saved model, not this visual spacing.
        levels.forEach((f,index)=>{
            const base=f.base+(selected?0:index*gap);
            const top=base+f.height;
            const slabTop=f.outline.map(p=>view(p,base+.12));
            const bottom=f.outline.map(p=>view(p,base));
            for (let i=0;i<bottom.length;i++) {
                const j=(i+1)%bottom.length;
                draw([bottom[i],bottom[j],slabTop[j],slabTop[i]],'pi-geo-slab-side');
            }
            draw(slabTop,'pi-geo-slab');
            for (const unit of f.units) {
                const lower=unit.outline.map(p=>view(p,base+.16));
                const upper=unit.outline.map(p=>view(p,top));
                for (let i=0;i<lower.length;i++) {
                    const j=(i+1)%lower.length;
                    draw([lower[i],lower[j],upper[j],upper[i]],'pi-geo-unit-side');
                }
                draw(upper,'pi-geo-unit-top');
            }
        });
        const w=right-left,h=bottomEdge-top;
        const margin=Math.max(w,h)*.04+1;
        svg.setAttribute('viewBox',[left-margin,top-margin,w+margin*2,h+margin*2].join(' '));
        container.append(svg);
    }
    function generateGeometry() {
        const buildingId=building;
        const buildingName=tree.pera_building.find(row=>row.id===buildingId)?.name||'Building';
        const floors=tree.pera_floor.filter(row=>row.parent===buildingId);
        const body=modal('Generate 3D model from floor plans',null);
        const dialog=body.closest('dialog'),form=body.closest('form');
        const close=form.querySelector('button[type=button]');
        const feedback=el('p','','po-error');
        feedback.setAttribute('role','alert');
        body.append(el('p',buildingName+' · Uses the existing uploaded SVG apartment outlines. The floor envelope, width, height and alignment are approximate, not architectural measurements. Generate again after updating plans or inventory; the saved model changes only when you save.'));
        const dimensions=box('pi-fields');
        body.append(dimensions);
        function numeric(parent,name,title,value,min,max,optional=false) {
            const input=field(parent,name,title,value,null,'number');
            input.min=String(min);input.max=String(max);input.step='any';input.required=!optional;
            return input;
        }
        const width=numeric(dimensions,'model_width','Default floor width (m)',20,1,300);
        const height=numeric(dimensions,'model_height','Storey height (m)',3.2,1,20);
        const adjustments=el('details','','pi-geo-adjustments');
        adjustments.append(el('summary','Adjust individual floor width and alignment'));
        body.append(adjustments);
        const fields=floors.map(row=>{
            const card=box('pi-fields');
            const heading=el('strong',row.name);
            adjustments.append(box('pi-geo-floor',heading,card));
            return {id:row.id,width:numeric(card,'width_'+row.id,'Width (m), optional','',1,300,true),
                x:numeric(card,'x_'+row.id,'X offset (m)',0,-500,500),
                z:numeric(card,'z_'+row.id,'Depth offset (m)',0,-500,500)};
        });
        const controls=box('po-row');
        const result=box('pi-geo-result');
        const reviewLabel=el('label','','pi-geo-review');
        const reviewed=el('input');reviewed.type='checkbox';
        reviewLabel.append(reviewed,document.createTextNode(' I reviewed the coverage and approximate geometry. Replace the active model when saved.'));
        reviewLabel.hidden=true;
        let preview=null,settings=null,busy=false;
        function invalidate() {
            preview=null;settings=null;reviewed.checked=false;reviewLabel.hidden=true;
            download.disabled=save.disabled=true;result.replaceChildren();feedback.textContent='';
        }
        function setBusy(value) {
            busy=value;previewButton.disabled=value;
            close.disabled=value;
            dialog.oncancel=value?e=>e.preventDefault():null;
            for (const input of form.querySelectorAll('input')) input.disabled=value;
            download.disabled=value||!preview?.model;
            save.disabled=value||!preview?.model||!reviewed.checked;
        }
        function showPreview(data) {
            const model=data.model;
            const mapped=data.coverage.filter(row=>row.mapped);
            const skipped=data.coverage.filter(row=>!row.mapped);
            const unitCount=mapped.reduce((n,row)=>n+row.count,0);
            result.replaceChildren(el('strong',mapped.length+' of '+data.coverage.length+' floors mapped · '+unitCount+' apartment'+(unitCount===1?'':'s')));
            if (data.existing_model) {
                result.append(el('p','An existing model is saved. Saving this preview replaces it, including its optional media, facade and surroundings data. Download the current JSON first if you want to retain it.','pi-geo-warning'));
                const backup=button('Download current JSON',async ()=>{
                    if (busy) return;
                    backup.disabled=true;
                    try {
                        const current=await api({}, {op:'geometry_existing',building_id:buildingId});
                        downloadGeometryFile(current.json,'building-'+buildingId+'-existing.json');
                    } catch(e) {feedback.textContent=e.message;}
                    finally {backup.disabled=false;}
                });
                result.append(backup);
            }
            if (skipped.length) result.append(el('p','Skipped floors are not invented or included. Check the list before saving.','pi-geo-warning'));
            const list=box('pi-geo-coverage');
            for (const row of data.coverage) {
                list.append(box('pi-geo-floor',el('strong',row.name+' (level '+(row.number||'—')+')'),
                    el('span',row.mapped?row.count+' apartment'+(row.count===1?'':'s')+' mapped':row.reason,row.mapped?'':'pi-geo-warning')));
                if (row.mapped) list.lastChild.append(el('small',row.units.map(u=>u.code).join(', ')));
            }
            result.append(list);
            if (!model) {
                result.append(el('p','No eligible floor drawings. Correct the missing or unsupported outlines and generate again.','po-error'));
                return;
            }
            const diagram=box('pi-geo-diagram');
            const options=model.floors.map(f=>({id:f.id,name:data.coverage.find(row=>row.id===f.id)?.name||String(f.id)}));
            const vertices=model.floors.reduce((n,f)=>n+f.outline.length+f.units.reduce((m,u)=>m+u.outline.length,0),0);
            if (options.length<=12 && vertices<=4000) options.unshift({id:0,name:'All mapped floors'});
            const choose=field(result,'preview_floor','Preview floor',options[0].id,options);
            choose.onchange=()=>geometryPreviewDiagram(diagram,model,Number(choose.value));
            result.append(diagram,el('small','Exploded 3D preview: vertical spacing is exaggerated. Floor envelopes are convex outlines of selectable apartments. No measured perimeter, scale or orientation is inferred.'));
            geometryPreviewDiagram(diagram,model,Number(choose.value));
            reviewLabel.hidden=false;
        }
        const previewButton=button('Generate preview',async ()=>{
            if (busy||!form.reportValidity()) return;
            invalidate();
            settings={width:Number(width.value),height:Number(height.value),floors:Object.fromEntries(fields.map(row=>[row.id,{
                ...(row.width.value!==''?{width:Number(row.width.value)}:{}),x:Number(row.x.value),z:Number(row.z.value)}]))};
            setBusy(true);
            try {
                preview=await api({}, {op:'geometry_preview',building_id:buildingId,settings});
                showPreview(preview);
            } catch(e) {invalidate();feedback.textContent=e.message;}
            finally {setBusy(false);}
        });
        function downloadGeometryFile(json,name) {
            if (typeof json!=='string'||!json) throw Error('No saved geometry found.');
            const url=URL.createObjectURL(new Blob([json],{type:'application/json'}));
            const link=el('a');link.download=name;link.href=url;
            link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
        }
        const download=button('Download JSON',()=>{
            if (preview?.model) downloadGeometryFile(JSON.stringify(preview.model,null,2),'building-'+buildingId+'-schematic.json');
        });
        const save=button('Save 3D model',async ()=>{
            if (busy||!preview?.model||!reviewed.checked) return;
            setBusy(true);feedback.textContent='';
            try {
                await api({}, {op:'geometry_save',building_id:buildingId,settings,version:preview.version,confirmed:true});
                dialog.close();
                await load('Schematic 3D model saved');
            } catch(e) {feedback.textContent=e.message;preview=null;reviewed.checked=false;reviewLabel.hidden=true;}
            finally {setBusy(false);}
        });
        controls.append(previewButton,download,save);
        body.append(controls,feedback,result,reviewLabel);
        download.disabled=save.disabled=true;
        form.onsubmit=e=>{e.preventDefault();};
        for (const input of [width,height,...fields.flatMap(row=>[row.width,row.x,row.z])]) input.oninput=invalidate;
        reviewed.onchange=()=>{save.disabled=busy||!preview?.model||!reviewed.checked;};
        // Keep Save adjacent to the confirmation, not before the preview.
        reviewLabel.after(save);
    }
    function upload(kind,row) {
        const sheet = kind==='sheet';
        const title = sheet?'Import apartments':row?'Plan for '+row.unit_code:'Floor drawing';
        const body=modal(title,sheet?'Preview changes':'Save plan',async form=>{
            form.set('op',sheet?'preview':'plan');
            form.set('floor_id',floor);
            if (row) form.set('unit_id',row.unit_id);
            const data=await api({},form);
            if (sheet) review(data.changes);
            else await load('Plan saved');
        });
        body.append(el('p',sheet?'Use the exported headers. The first sheet accepts up to 500 rows. Codes match existing apartments on this floor. Omitted columns retain their values. Blank cells clear optional fields.':
            row?'Choose JPG, PNG or PDF. This replaces the current apartment plan.':'Use an SVG with a viewBox and element IDs matching every unit code. Only simple shapes, labels and direct colours are retained. This replaces the active drawing.'));
        const file = field(body,kind,'File','',null,'file');
        file.accept=sheet?'.xlsx,.csv':row?'.pdf,.jpg,.jpeg,.png':'.svg';
        file.required=true;
    }
    function download() {
        const csv = value=>{
            const text=String(value??'').replace(/^[=+@-]/,c=>"'"+c);
            return '"'+text.replaceAll('"','""')+'"';
        };
        const rows=[stock.columns,...stock.units.map(unit=>stock.columns.map(key=>unit[key]))];
        const blob=new Blob(['\uFEFF'+rows.map(row=>row.map(csv).join(',')).join('\r\n')],{type:'text/csv;charset=utf-8'});
        const a=el('a');
        a.download='floor-'+floor+'.csv';
        a.href=URL.createObjectURL(blob);
        a.click();
        setTimeout(()=>URL.revokeObjectURL(a.href),10000);
    }
    function changes(before,after) {
        return Object.entries(after).filter(([key,value])=>!['unit_id','floor_id','version'].includes(key) &&
            String(before[key]??'')!==String(value)).map(([key,value])=>
            label(key)+': '+(before[key]||'—')+' → '+(value||'—')).join(' · ');
    }
    function review(rows) {
        if (!rows.length) {modal('No changes').append(el('p','The submitted values already match this floor.'));return;}
        const body=modal('Review '+rows.length+' changes','Apply changes',async ()=>{
            const result=await api({}, {op:'commit',floor_id:floor,rows:rows.map(r=>r.after)});
            await load(result.saved===1?'1 apartment saved':result.saved+' apartments saved');
        });
        body.append(el('small',tree.pera_building.find(b=>b.id===building).name+' / '+tree.pera_floor.find(f=>f.id===floor).name));
        for (const {before,after} of rows) {
            body.append(box('po-line',el('strong',(after.unit_id?'Update ':'Create ')+after.unit_code),el('span',changes(before,after))));
        }
    }
    async function preview(rows) {
        const result=await api({}, {op:'preview',floor_id:floor,rows});
        review(result.changes);
    }
    function edit(unit) {
        const body=modal(unit?'Edit '+unit.unit_code:'New apartment','Preview changes',async data=>{
            await preview([{unit_id:unit?.unit_id||0,version:unit?.version||'',...Object.fromEntries(data)}]);
        });
        body.classList.add('pi-fields');
        const options={status:statuses,currency:['USD','TRY','EUR','GBP'],balcony:['','yes','no'],terrace:['','yes','no']};
        for (const key of stock.columns.slice(3)) {
            const input=field(body,key,label(key),unit?.[key]??options[key]?.[0]??'',options[key]);
            if (key==='unit_code') { input.required=true;input.readOnly=!!unit; }
        }
    }
    function batch(units) {
        const body=modal('Update '+units.length+' apartments','Preview changes',async data=>{
            const percent=data.get('percent').trim().replace(',','.');
            const status=data.get('status');
            if (!percent && !status) throw Error('Enter a percentage or choose a status.');
            if (percent && (!/^-?\d{1,3}(\.\d{1,2})?$/.test(percent) || Number(percent)<=-100)) throw Error('Use a percentage above −100 with up to two decimals.');
            const factor=BigInt(10000+Math.round(Number(percent)*100));
            await preview(units.map(({unit_id,version,unit_code,price})=>{
                const row={unit_id,version,unit_code};
                if (status) row.status=status;
                if (percent) {
                    if (!/^\d{1,12}(\.\d{1,2})?$/.test(price)) throw Error('Check the price of '+unit_code+'.');
                    const cents=BigInt(Math.round(Number(price)*100));
                    row.price=(Number((cents*factor+5000n)/10000n)/100).toFixed(2);
                }
                return row;
            }));
        });
        body.append(el('p','Use 5 for a 5% increase or -5 for a 5% discount. Each currency stays unchanged. Manual reservations have no expiry.'));
        field(body,'percent','Price change (%)');
        field(body,'status','Availability','',[{id:'',name:'Keep current status'},...statuses]);
    }
    async function history(unit) {
        const body=modal(unit?'History · '+unit.unit_code:'Development, building and floor history');
        try {
            const {events}=await api(unit?{floor_id:floor,unit_id:unit.unit_id}:{floor_id:floor,activity:1});
            if (!events.length) body.append(el('p','No workspace changes recorded.'));
            for (const event of events) {
                body.append(box('po-line',el('strong',event.action+' · '+event.name),el('span',new Date(event.time*1000).toLocaleString()),
                    el('span',changes(event.before,event.after))));
            }
        } catch(e) {body.textContent=e.message;}
    }
    function renderFloor() {
        const tools=box('po-row',button('New apartment',()=>edit()),button('Import Excel / CSV',()=>upload('sheet')),
            button(stock.units.length?'Export CSV':'CSV template',download),button(stock.drawing?'Replace drawing':'Upload drawing',()=>upload('plan')));
        if (stock.drawing) {
            const a=el('a','View drawing');
            a.href=stock.drawing;a.target='_blank';a.rel='noopener';
            tools.append(a);
        }
        const filters=box('po-row'), list=box('pi-list');
        const search=field(filters,'search','Search apartments','',null,'search');
        const status=field(filters,'status','Status','',[{id:'',name:'All units'},...statuses,'held']);
        const selected=new Set();
        const apply=button('',()=>batch([...selected]));
        function count() {
            apply.textContent='Update selected ('+selected.size+')';
            apply.disabled=!selected.size;
        }
        const select=button('Select visible',()=>{for (const c of list.querySelectorAll('input:enabled')) if (!c.checked) c.click();});
        filters.append(select,apply);
        function paint() {
            selected.clear();count();list.replaceChildren();
            const matches=stock.units.filter(u=>(!status.value || (u.held?'held':u.status)===status.value) &&
                [u.unit_code,u.unit_type,u.view,u.orientation].join(' ').toLowerCase().includes(search.value.trim().toLowerCase()));
            list.append(el('small',matches.length+' of '+stock.units.length+' apartments'));
            for (const unit of matches) {
                const pick=el('input');
                pick.type='checkbox';pick.disabled=unit.held;
                pick.setAttribute('aria-label','Select '+unit.unit_code);
                pick.onchange=()=>{if (pick.checked) selected.add(unit);else selected.delete(unit);count();};
                const line=box('po-line',pick,el('strong',unit.unit_code),el('span',unit.unit_type),
                    el('span',unit.price?unit.currency+' '+Number(unit.price).toLocaleString():'Unpriced'),
                    el('span',unit.held?'On hold / approved':unit.status,'po-tag'));
                line.querySelector('.po-tag').dataset.tone=unit.held?'reserved':unit.status;
                if (!unit.held) line.append(button('Edit',()=>edit(unit)));
                line.append(button(unit.plan?'Replace plan':'Add plan',()=>upload('plan',unit)),button('History',()=>history(unit)));
                list.append(line);
            }
        }
        search.oninput=status.onchange=paint;
        panel.append(box('po-card',tools,filters,list));
        paint();
    }
    load();
})();

