import { Capacitor } from '@capacitor/core';
import { Browser } from '@capacitor/browser';
import { safeExternal } from './domain';
import { notify } from './state';
export async function openExternal(value){
  const url=safeExternal(value);if(!url){notify('Ese enlace no está disponible.');return;}
  try{if(Capacitor.isNativePlatform())await Browser.open({url,toolbarColor:'#193e2b'});else window.open(url,'_blank','noopener,noreferrer');}catch{notify('No se pudo abrir el enlace. Intenta otra vez.');}
}
export function imageFailed(event){event.target.style.display='none';}
