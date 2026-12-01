import { createApp } from 'vue';
import { Capacitor } from '@capacitor/core';
import { App as NativeApp } from '@capacitor/app';
import App from './App.vue';
import { router } from './router';
import { initialize } from './state';
import './style.css';
await initialize();createApp(App).use(router).mount('#app');
if(Capacitor.isNativePlatform()){
  NativeApp.addListener('backButton',({canGoBack})=>{const dialog=document.querySelector('dialog[open]');if(dialog){dialog.close();return;}if(canGoBack)router.back();else if(router.currentRoute.value.path!=='/')router.replace('/');else NativeApp.exitApp();});
  NativeApp.addListener('resume',()=>window.dispatchEvent(new Event('app-resume')));
}
