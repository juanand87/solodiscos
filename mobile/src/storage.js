import { Preferences } from '@capacitor/preferences';
import { validSaved } from './domain';
export async function read(key,fallback){try{const {value}=await Preferences.get({key:'solodiscos:'+key});return value?JSON.parse(value):fallback;}catch{return fallback;}}
export async function write(key,value){try{await Preferences.set({key:'solodiscos:'+key,value:JSON.stringify(value)});}catch{/* Browsing remains available when storage is full. */}}
export async function clientToken(){
  const day=new Date().toISOString().slice(0,10),saved=await read('daily-client',{});
  if(saved.day===day&&typeof saved.id==='string')return saved.id;
  const id=crypto.randomUUID();await write('daily-client',{day,id});return id;
}
export async function savedLists(){return {favorites:validSaved(await read('favorites',[])),recent:validSaved(await read('recent',[]))};}
