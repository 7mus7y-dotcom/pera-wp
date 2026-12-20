(()=>{
    'use strict';
    const root=document.documentElement;
    const media=matchMedia('(prefers-color-scheme: dark)');
    const get=key=>{try{return localStorage.getItem('po:'+key);}catch(_){return null;}};
    const set=(key,value)=>{try{localStorage.setItem('po:'+key,value);}catch(_){}};
    const theme=()=>{
        const mode=get('mode')||root.dataset.poDefault;
        root.dataset.poMode=mode==='dark'||(mode==='auto'&&media.matches)?'dark':'light';
        root.dataset.poCompact=get('compact')==='yes'?'yes':'no';
        document.querySelector('.po-collapse')?.setAttribute('aria-pressed',String(root.dataset.poCompact==='yes'));
        document.querySelector('.po-mode')?.setAttribute('aria-pressed',String(root.dataset.poMode==='dark'));
    };
    theme();
    media.addEventListener?.('change',theme);
    function attach(){
        theme();
        document.querySelector('.po-collapse')?.addEventListener('click',()=>{
            const on=root.dataset.poCompact!=='yes';
            set('compact',on?'yes':'no');root.dataset.poCompact=on?'yes':'no';
            document.querySelector('.po-collapse').setAttribute('aria-pressed',String(on));
        });
        document.querySelector('.po-mode')?.addEventListener('click',()=>{
            const on=root.dataset.poMode!=='dark';
            set('mode',on?'dark':'light');root.dataset.poMode=on?'dark':'light';
            document.querySelector('.po-mode').setAttribute('aria-pressed',String(on));
        });
        document.querySelector('.po-print')?.addEventListener('click',()=>window.print());
        const nav=document.querySelector('.po-rail>nav'),active=nav?.querySelector('[aria-current]');
        if(active && active.offsetTop+active.offsetHeight>nav.clientHeight) nav.scrollTop=active.offsetTop-nav.clientHeight/2;
        const menu=document.querySelector('.po-menu');
        menu?.addEventListener('keydown',e=>{if(e.key==='Escape'){menu.open=false;menu.querySelector('summary').focus();}});
    }
    if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',attach,{once:true});else attach();
})();
