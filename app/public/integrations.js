(() => {
    document.querySelector('[data-discogs-select-all]')?.addEventListener('change',event=>document.querySelectorAll('input[name="ids[]"]:not(:disabled)').forEach(input=>input.checked=event.target.checked));
    const status=document.querySelector('[data-discogs-status-url]');
    if(!status)return;
    let busy=false;
    setInterval(async()=>{
        if(busy||document.hidden)return;busy=true;
        try{
            const response=await fetch(status.dataset.discogsStatusUrl,{headers:{Accept:'application/json'},cache:'no-store'});
            if(!response.ok)return;
            const data=await response.json();if(!data.run)return;
            const write=(selector,value)=>{const element=document.querySelector(selector);if(element)element.textContent=value;};
            write('[data-discogs-state]',({running:'En curso',paused:'Pausado',completed:'Completado',cancelled:'Finalizado'})[data.run.status]||data.run.status);write('[data-discogs-processed]',Number(data.run.processed).toLocaleString('es-CL'));write('[data-discogs-message]',data.run.message);
            write('[data-discogs-requests]',Number(data.requests).toLocaleString('es-CL'));
            if(data.run.heartbeat_at)write('[data-discogs-heartbeat]',new Date(data.run.heartbeat_at).toLocaleString('es-CL',{timeZone:'America/Santiago'}));
            const progress=document.querySelector('[data-discogs-progress]');if(progress){progress.max=Math.max(1,data.run.total);progress.value=data.run.processed;}
        }catch{}finally{busy=false;}
    },10000);
})();
