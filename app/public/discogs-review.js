(() => {
    const panel=document.querySelector('[data-discogs-review]');if(!panel)return;
    const form=panel.querySelector('[data-discogs-search-form]'),message=panel.querySelector('[data-discogs-review-message]');
    const results=panel.querySelector('[data-discogs-review-results]'),saved=panel.querySelector('[data-discogs-saved-result]');
    const dialog=document.querySelector('[data-discogs-cover-dialog]'),largeImage=dialog.querySelector('[data-discogs-cover-image]');
    const csrf=form.querySelector('[name="_token"]').value;let busy=false;
    const node=(tag,text,className)=>{const element=document.createElement(tag);if(text)element.textContent=text;if(className)element.className=className;return element;};
    const setBusy=value=>{busy=value;panel.querySelectorAll('button').forEach(button=>button.disabled=value);};
    const imageUrl=value=>{try{const url=new URL(value);return url.protocol==='https:'&&url.hostname==='i.discogs.com'&&!url.username&&!url.password&&!url.port?url.href:null;}catch{return null;}};
    async function post(url,values){
        for(let attempt=0;attempt<10;attempt++){
            const response=await fetch(url,{method:'POST',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},body:new URLSearchParams({_token:csrf,...values})});
            const data=await response.json().catch(()=>({}));
            if(response.status===429){
                const seconds=Math.min(3600,Math.max(1,Number(data.retry_after||response.headers.get('Retry-After')||60)));
                message.textContent=`Esperando ${Math.ceil(seconds)} segundos para respetar el ritmo de Discogs…`;
                await new Promise(resolve=>setTimeout(resolve,seconds*1000));continue;
            }
            if(!response.ok)throw new Error(response.status===419?'La sesión venció. Recarga la página para continuar.':Object.values(data.errors||{}).flat()[0]||data.message||'No se pudo consultar Discogs. Intenta nuevamente.');
            return data;
        }
        throw new Error('Discogs sigue ocupado. Intenta más tarde; la publicación no se ha modificado.');
    }
    function openCover(url,title){largeImage.src=url;largeImage.alt=title;largeImage.referrerPolicy='no-referrer';dialog.showModal();}
    function render(data){
        results.replaceChildren();saved.hidden=true;document.querySelector('[data-discogs-previous-candidates]')?.setAttribute('hidden','');
        message.textContent=data.candidates.length?`${data.total} resultados en ${data.format==='Vinyl'?'vinilo':'CD'}. Mostrando ${data.candidates.length} referencias para identificar al artista, sin comparar portadas ni asignar una edición.`:'No encontramos candidatos en el formato de la tienda. Prueba otro título en «Buscar en Discogs».';
        const list=node('ul',null,'discogs-review-candidates');
        for(const candidate of data.candidates.slice(0,5)){
            const card=node('li'),image=imageUrl(candidate.image),thumbnail=imageUrl(candidate.thumbnail)||image;card.dataset.discogsCandidate=String(candidate.id);
            if(thumbnail){
                const preview=node('button',null,'discogs-cover-preview');preview.type='button';preview.setAttribute('aria-label',`Ampliar portada: ${candidate.title}`);
                const img=node('img');img.src=thumbnail;img.alt=candidate.title;img.loading='lazy';img.referrerPolicy='no-referrer';
                img.addEventListener('error',()=>preview.replaceWith(node('span','Sin portada','discogs-no-cover')));
                preview.append(img);preview.addEventListener('click',()=>openCover(image||thumbnail,candidate.title));card.append(preview);
            }else card.append(node('span','Sin portada','discogs-no-cover'));
            const body=node('div',null,'discogs-review-candidate-body');body.append(node('h3',candidate.title));
            body.append(node('p',`Formato: ${(candidate.format||[]).join(' · ')||'Sin información'}`));
            body.append(node('p',`Género: ${(candidate.genres||[]).join(', ')||'Sin información'}`));
            body.append(node('p',`Estilo: ${(candidate.styles||[]).join(', ')||'Sin información'}`));
            body.append(node('p',`Código de barras: ${(candidate.barcodes||[]).join(' · ')||'No informado'}`));
            const link=node('a','Ver referencia en Discogs ↗');link.href=`https://www.discogs.com/release/${Number(candidate.id)}`;link.target='_blank';link.rel='noopener';body.append(link);
            const choose=node('button','Usar el artista de esta referencia','button');choose.type='button';
            choose.addEventListener('click',async()=>{
                if(busy)return;setBusy(true);message.textContent='Consultando y guardando el artista seleccionado…';
                try{const result=await post(panel.dataset.confirmUrl,{review_token:data.review_token,release_id:String(candidate.id)});message.textContent=result.message;location.reload();}
                catch(error){message.textContent=error.message;setBusy(false);}
            });body.append(choose);card.append(body);list.append(card);
        }
        results.append(list);if(data.candidates.length)results.append(node('small','Data provided by Discogs. Las portadas se muestran solo como referencia visual y no intervienen en la clasificación.'));
    }
    async function search(searchForm,values){
        if(busy)return;setBusy(true);message.textContent='Buscando referencias en Discogs…';results.replaceChildren();saved.hidden=true;
        try{
            let data=await post(searchForm.action,values);
            for(let attempt=0;data.fallback&&attempt<5;attempt++){message.textContent='No hubo coincidencias. Probando otra variante con el mismo formato…';data=await post(searchForm.action,{...values,search_step:String(data.next_step)});}
            if(data.classified){location.reload();return;}
            if(data.automatic_id){
                message.textContent='Confirmando el disco por código de barras…';
                const result=await post(panel.dataset.confirmUrl,{review_token:data.review_token,release_id:String(data.automatic_id),automatic:'1'});
                if(!result.manual_required){location.reload();return;}
            }
            render(data);
        }catch(error){message.textContent=error.message;saved.hidden=false;}finally{setBusy(false);}
    }
    form.addEventListener('submit',event=>{
        event.preventDefault();
        return search(form,{search_step:'0'});
    });
    panel.querySelector('[data-discogs-manual-search]')?.addEventListener('submit',event=>{
        event.preventDefault();
        const manualForm=event.currentTarget;
        return search(manualForm,{query:new FormData(manualForm).get('query').trim()});
    });
    dialog.querySelector('[data-discogs-cover-close]').addEventListener('click',()=>dialog.close());
    document.querySelector('[data-discogs-store-cover]')?.addEventListener('click',event=>openCover(event.currentTarget.dataset.coverUrl,event.currentTarget.dataset.coverTitle));
    dialog.addEventListener('click',event=>{if(event.target===dialog)dialog.close();});
})();
