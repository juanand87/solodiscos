const {test}=require('node:test');
const assert=require('node:assert/strict');
const vm=require('node:vm');
const script=require('node:fs').readFileSync(require('node:path').join(__dirname,'../../public/mobile-share.js'),'utf8');
function screen({nativeShare=false}={}){
    const element=()=>({events:{},hidden:true,addEventListener(name,fn){this.events[name]=fn;},focus(){},select(){}});
    const button=element(),dialog=element(),status=element(),close=element(),copy=element(),instagram=element(),fallback=element(),input=element();
    const writes=[],shares=[],removed=[];dialog.dataset={shareUrl:'https://www.solodiscos.cl/'};dialog.open=false;dialog.shows=0;
    dialog.showModal=()=>{dialog.open=true;dialog.shows++;};dialog.close=()=>{dialog.open=false;};fallback.querySelector=()=>input;
    const children={'[data-share-status]':status,'[data-share-close]':close,'[data-share-copy]':copy,'[data-share-instagram]':instagram,'[data-share-fallback]':fallback};
    dialog.querySelector=selector=>children[selector];
    const document={querySelector:selector=>selector==='[data-mobile-share]'?button:selector==='#mobile-share-dialog'?dialog:dialog.open?dialog:null};
    const navigator={clipboard:{writeText:async value=>writes.push(value)}};
    if(nativeShare)navigator.share=async value=>shares.push(value);
    vm.runInNewContext(script,{document,navigator,sessionStorage:{removeItem:key=>removed.push(key)},window:{matchMedia:()=>({addEventListener(){}})}});
    return {button,dialog,close,copy,instagram,writes,shares,removed};
}
test('sharing opens only when the floating button is pressed and can be closed',()=>{
    const v=screen();assert.equal(v.dialog.shows,0);assert.equal(v.removed.length,1);
    v.button.events.click();assert.equal(v.dialog.shows,1);assert.equal(v.dialog.open,true);
    v.close.events.click();assert.equal(v.dialog.open,false);
});
test('copy and Instagram share only the public SoloDiscos link',async()=>{
    const v=screen({nativeShare:true});await v.copy.events.click();assert.deepEqual(v.writes,['https://www.solodiscos.cl/']);
    await v.instagram.events.click();assert.equal(v.shares.length,1);assert.equal(v.shares[0].url,'https://www.solodiscos.cl/');
    const fallback=screen();await fallback.instagram.events.click();assert.deepEqual(fallback.writes,['https://www.solodiscos.cl/']);
});
