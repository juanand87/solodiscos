const {test}=require('node:test');
const assert=require('node:assert/strict');
const {readFileSync}=require('node:fs');
const vm=require('node:vm');
const script=readFileSync(require('node:path').join(__dirname,'../../public/feedback.js'),'utf8');

function visitor({remembered=false,eligible=true,mobile=false,saveOk=true,unavailable=false}={}){
    class Element {
        constructor(){this.events={};this.hidden=false;this.disabled=false;this.checked=false;this.dataset={};this.textContent='';}
        addEventListener(name,handler){this.events[name]=handler;}
        querySelector(selector){return elements[selector];}
        querySelectorAll(selector){return selector==='[data-feedback-dismiss]'?[close,decline]:selector==='input,textarea,button'?[textarea,submit]:[];}
        setAttribute(){} focus(){} select(){} reportValidity(){return true;} hasAttribute(){return false;}
    }
    const dialog=new Element(),form=new Element(),close=new Element(),decline=new Element(),textarea=new Element(),submit=new Element();
    dialog.dataset={invitation:'https://solodiscos.test/opiniones/invitacion',dismiss:'https://solodiscos.test/opiniones/no-gracias',visitPrefix:'https://solodiscos.test/ir/'};
    dialog.open=false;dialog.shows=0;dialog.showModal=()=>{dialog.open=true;dialog.shows++;};dialog.close=()=>{dialog.open=false;};
    form.action='https://solodiscos.test/opiniones';
    const elements={'form':form,'textarea':textarea,'[type="submit"]':submit,'.feedback-close':close};
    for(const selector of ['#feedback-message','#feedback-subscribe','#feedback-email','[data-feedback-share]','[data-share-status]','[data-share-copy]','[data-share-instagram]','[data-share-finish]','#feedback-email-field','[data-subscribe-only]','.eyebrow','#feedback-title','#feedback-title + p','[data-share-thanks]','a'])elements[selector]=new Element();
    elements['[data-feedback-share]'].hidden=true;
    const local=new Map(remembered?[['solodiscos.feedback.requested.v1','1']]:[]),session=new Map();
    const storage=map=>({getItem:key=>map.get(key)||null,setItem:(key,value)=>map.set(key,value),removeItem:key=>map.delete(key)});
    const events={},windowEvents={},requests=[],navigations=[];
    const document={querySelector:selector=>selector==='#feedback-dialog'?dialog:selector==='dialog[open]'&&dialog.open?dialog:null,addEventListener:(name,handler)=>{events[name]=handler;}};
    const window={location:{href:'https://solodiscos.test/album/disco/vinyl',assign:url=>navigations.push(url)},matchMedia:()=>({matches:mobile}),addEventListener:(name,handler)=>{windowEvents[name]=handler;},setTimeout,clearTimeout};
    const fetch=async(url,options)=>{
        requests.push({url,options});
        if(url===dialog.dataset.invitation){if(unavailable)throw Error('offline');return {ok:true,json:async()=>({eligible,csrf:'token'})};}
        return {ok:saveOk,status:saveOk?200:422,json:async()=>saveOk?{}:{errors:{comment:['Revisa tu comentario.']}}};
    };
    vm.runInNewContext(script,{document,window,localStorage:storage(local),sessionStorage:storage(session),fetch,URL,AbortController,navigator:{},FormData:class{set(){}},console});
    const click=async(path='/ir/23')=>{
        const link={href:'https://solodiscos.test'+path,hasAttribute:()=>false};
        const event={button:0,defaultPrevented:false,target:{closest:()=>link},preventDefault(){this.defaultPrevented=true;}};
        await events.click(event);return event;
    };
    const send=()=>form.events.submit({submitter:submit,preventDefault(){}});
    return {dialog,elements,local,session,navigations,requests,windowEvents,click,send,decline,close};
}
test('loading or clicking a disc never opens the invitation; a seller click does',async()=>{
    const v=visitor();assert.equal(v.dialog.shows,0);
    assert.equal((await v.click('/album/otro/vinyl')).defaultPrevented,false);assert.equal(v.dialog.shows,0);
    assert.equal((await v.click()).defaultPrevented,true);assert.equal(v.dialog.open,true);assert.equal(v.navigations.length,0);
});
test('declining continues to the requested product and does not ask again',async()=>{
    const v=visitor();await v.click();v.decline.events.click();assert.deepEqual(v.navigations,['https://solodiscos.test/ir/23']);assert.equal(v.dialog.open,false);
    assert.equal((await v.click('/ir/24')).defaultPrevented,false);assert.equal(v.dialog.shows,1);
    const returning=visitor({remembered:true});assert.equal((await returning.click()).defaultPrevented,false);assert.equal(returning.dialog.shows,0);
});
test('submitting continues only after a successful save, retaining tracked product URL',async()=>{
    const v=visitor();await v.click('/ir/41');await v.send();assert.deepEqual(v.navigations,['https://solodiscos.test/ir/41']);assert.equal(v.dialog.open,false);
    assert.ok(v.requests.some(request=>request.url==='https://solodiscos.test/opiniones'&&request.options.headers['X-CSRF-TOKEN']==='token'));
    const invalid=visitor({saveOk:false});await invalid.click();await invalid.send();assert.equal(invalid.navigations.length,0);assert.equal(invalid.dialog.open,true);
    invalid.decline.events.click();assert.equal(invalid.navigations.length,1);
});
test('finishing or rejecting feedback on a phone never schedules an automatic share dialog',async()=>{
    for(const submit of [true,false]){
        const v=visitor({mobile:true});await v.click();if(submit)await v.send();else v.decline.events.click();
        assert.equal(v.dialog.open,false);assert.equal(v.navigations.length,1);assert.equal(v.session.size,0);assert.equal(v.windowEvents.pageshow,undefined);
    }
});
test('staff and unavailable invitation service never block visiting the seller',async()=>{
    for(const options of [{eligible:false},{unavailable:true}]){const v=visitor(options);await v.click();assert.equal(v.dialog.shows,0);assert.equal(v.navigations.length,1);}
});
