import { reactive } from 'vue';
import { savedLists,write } from './storage';
export const state=reactive({favorites:[],recent:[],config:null,catalogue:new Map(),toast:''});let timer;
export function notify(text){state.toast=text;clearTimeout(timer);timer=setTimeout(()=>state.toast='',3200);}
export async function initialize(){Object.assign(state,await savedLists());}
export function isFavorite(item){return state.favorites.some(i=>i.id===item.id&&i.format===item.format);}
export function toggleFavorite(item){
  if(isFavorite(item)){state.favorites=state.favorites.filter(i=>i.id!==item.id||i.format!==item.format);notify('Disco quitado de favoritos');}
  else{if(state.favorites.length>=150){notify('Puedes guardar hasta 150 discos.');return;}state.favorites.unshift(snapshot(item));notify('Disco guardado en favoritos');}
  write('favorites',state.favorites);
}
function snapshot(item){return {id:item.id,key:`${item.id}:${item.format}`,artist:item.artist,title:item.title,format:item.format,image:item.image||null,price:item.price||0,stores:item.stores||0,saved_at:Date.now()};}
export function remember(item){state.recent=[snapshot(item),...state.recent.filter(i=>i.id!==item.id||i.format!==item.format)].slice(0,30);write('recent',state.recent);}
