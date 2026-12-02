(() => {
    const panel=document.querySelector('[data-discogs-review]');if(!panel)return;
    const form=panel.querySelector('[data-discogs-search-form]'),message=panel.querySelector('[data-discogs-review-message]');
    const results=panel.querySelector('[data-discogs-review-results]'),saved=panel.querySelector('[data-discogs-saved-result]');
    const dialog=document.querySelector('[data-discogs-cover-dialog]'),largeImage=dialog.querySelector('[data-discogs-cover-image]');
    const csrf=form.querySelector('[name="_token"]').value;
    const enabled=panel.querySelector('[data-discogs-cover-enabled]'),minimum=panel.querySelector('[data-discogs-cover-min]'),number=panel.querySelector('[data-discogs-cover-number]'),output=panel.querySelector('[data-discogs-cover-value]'),discarded=panel.querySelector('[data-discogs-cover-discarded]');
    let busy=false,currentData=null,comparing=false,comparison={complete:false,results:[]};
    try{const value=localStorage.getItem('solodiscos:discogs-cover-min');if(value!==null&&Number.isFinite(Number(value)))minimum.value=number.value=String(Math.min(100,Math.max(0,Number(value))));}catch{}
    output.textContent=`${minimum.value}%`;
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
    function filter(){
        if(!currentData)return;
        let visible=0,below=0,unknown=0;
        const scores=new Map((comparison.results||[]).map(result=>[String(result.release_id),result]));
        for(const card of results.querySelectorAll('[data-discogs-candidate]')){
            const score=scores.get(card.dataset.discogsCandidate),badge=card.querySelector('[data-discogs-score]');
            const ready=score?.status==='ready'&&Number.isFinite(score.similarity);
            const rejected=enabled.checked&&ready&&score.similarity<Number(minimum.value);
            card.hidden=rejected&&!discarded.checked;card.classList.toggle('discogs-cover-rejected',rejected);
            if(rejected)below++;if(!card.hidden)visible++;if(!ready)unknown++;
            badge.textContent=ready?`Coincidencia visual: ${Number(score.similarity).toLocaleString('es-CL',{maximumFractionDigits:1})}%${rejected?' · Bajo el mínimo':''}`:!enabled.checked?'Comparación desactivada':comparison.complete?'Sin comparación disponible':'Comparando portada…';
        }
        message.textContent=`${currentData.total} resultados en ${currentData.format==='Vinyl'?'vinilo':'CD'}. ${currentData.candidates.length} candidatos recibidos · ${visible} visibles${enabled.checked?` · ${below} bajo el mínimo de ${minimum.value}%`:''}.`;
        if(enabled.checked&&!comparison.complete)message.textContent+=' Comparando portadas por etapas…';
        else if(enabled.checked&&unknown)message.textContent+=` ${unknown} sin comparación: se mantienen visibles para revisión manual.`;
        if(!currentData.candidates.length)message.textContent='No encontramos candidatos en el formato de la tienda. Revisa el artista, el título y el código de barras.';
    }
    async function compare(){
        if(comparing||busy||!currentData||!enabled.checked||comparison.complete||!currentData.candidates.length)return;
        comparing=true;setBusy(true);
        try{while(enabled.checked&&!comparison.complete){comparison=await post(panel.dataset.compareUrl,{review_token:currentData.review_token});filter();}}
        catch(error){comparison.complete=true;filter();message.textContent+=` ${error.message}`;}
        finally{comparing=false;setBusy(false);}
    }
    function changeMinimum(value){const parsed=Number(value);if(!Number.isFinite(parsed))return;minimum.value=number.value=String(Math.min(100,Math.max(0,Math.round(parsed))));output.textContent=`${minimum.value}%`;try{localStorage.setItem('solodiscos:discogs-cover-min',minimum.value);}catch{}filter();}
    minimum.addEventListener('input',()=>changeMinimum(minimum.value));number.addEventListener('input',()=>changeMinimum(number.value));
    discarded.addEventListener('change',filter);enabled.addEventListener('change',()=>{filter();if(enabled.checked)compare();});
    function render(data){
        currentData=data;comparison={complete:false,results:[]};
        results.replaceChildren();saved.hidden=true;
        document.querySelector('[data-discogs-previous-candidates]')?.setAttribute('hidden','');
        const format=({Vinyl:'vinilo',CD:'CD'})[data.format]||data.format;
        message.textContent=data.candidates.length?`${data.total} resultados en ${format}. Mostrando ${data.candidates.length}. Selecciona el que corresponde.`:'No encontramos candidatos en el formato de la tienda. Revisa el artista, el título y el código de barras.';
        const list=node('ul',null,'discogs-review-candidates');
        for(const candidate of data.candidates.slice(0,5)){
            const card=node('li'),image=imageUrl(candidate.image),thumbnail=imageUrl(candidate.thumbnail)||image;card.dataset.discogsCandidate=String(candidate.id);
            if(thumbnail){
                const preview=node('button',null,'discogs-cover-preview');preview.type='button';preview.setAttribute('aria-label',`Ampliar portada: ${candidate.title}`);
                const img=node('img');img.src=thumbnail;img.alt=candidate.title;img.loading='lazy';img.referrerPolicy='no-referrer';
                img.addEventListener('error',()=>{preview.replaceWith(node('span','Sin portada','discogs-no-cover'));});
                preview.append(img);preview.addEventListener('click',()=>{largeImage.src=image||thumbnail;largeImage.alt=candidate.title;largeImage.referrerPolicy='no-referrer';dialog.showModal();});card.append(preview);
            }else card.append(node('span','Sin portada','discogs-no-cover'));
            const body=node('div',null,'discogs-review-candidate-body');body.append(node('h3',candidate.title));
            const badge=node('p','Comparando portada…','tag');badge.dataset.discogsScore='';body.append(badge);
            body.append(node('p',`Formato: ${(candidate.format||[]).join(' · ')||'Sin información'}`));
            body.append(node('p',`Género: ${(candidate.genres||[]).join(', ')||'Sin información'}`));
            body.append(node('p',`Estilo: ${(candidate.styles||[]).join(', ')||'Sin información'}`));
            body.append(node('p',`Código de barras: ${(candidate.barcodes||[]).join(' · ')||'No informado'}`));
            if(candidate.year||candidate.country)body.append(node('p',[candidate.year,candidate.country].filter(Boolean).join(' · ')));
            const link=node('a','Ver en Discogs ↗');link.href=`https://www.discogs.com/release/${Number(candidate.id)}`;link.target='_blank';link.rel='noopener';body.append(link);
            const choose=node('button','Seleccionar este disco','button');choose.type='button';
            choose.addEventListener('click',async()=>{
                if(busy)return;setBusy(true);message.textContent='Consultando y guardando el disco seleccionado…';
                try{const result=await post(panel.dataset.confirmUrl,{review_token:data.review_token,release_id:String(candidate.id)});message.textContent=result.message;location.reload();}
                catch(error){message.textContent=error.message;setBusy(false);}
            });body.append(choose);card.append(body);list.append(card);
        }
        results.append(list);
        if(data.candidates.length)results.append(node('small','Data provided by Discogs. Las portadas son referencias para revisar la coincidencia; no reemplazan la imagen de la tienda.'));
        filter();
    }
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(busy)return;currentData=null;setBusy(true);message.textContent='Buscando candidatos en Discogs…';results.replaceChildren();saved.hidden=true;
        try{
            let data=await post(form.action,{search_step:'0'});
            for(let attempt=0;data.fallback&&attempt<3;attempt++){
                message.textContent='No hubo coincidencias. Probando otra variante del título con el mismo formato…';
                data=await post(form.action,{search_step:String(data.next_step)});
            }
            render(data);
        }
        catch(error){message.textContent=error.message;saved.hidden=false;}
        finally{setBusy(false);compare();}
    });
    dialog.querySelector('[data-discogs-cover-close]').addEventListener('click',()=>dialog.close());
    document.querySelector('[data-discogs-store-cover]')?.addEventListener('click',event=>{
        const button=event.currentTarget;largeImage.src=button.dataset.coverUrl;largeImage.alt=button.dataset.coverTitle;largeImage.referrerPolicy='no-referrer';dialog.showModal();
    });
    dialog.addEventListener('click',event=>{if(event.target===dialog)dialog.close();});
})();
