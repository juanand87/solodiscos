import { createRouter,createWebHashHistory } from 'vue-router';
import Home from './views/Home.vue';
export const router=createRouter({history:createWebHashHistory(),routes:[
  {path:'/',component:Home,name:'home'},
  {path:'/buscar',component:()=>import('./views/Catalogue.vue'),name:'search'},
  {path:'/descuentos',component:()=>import('./views/Catalogue.vue'),name:'discounts'},
  {path:'/tienda/:id',component:()=>import('./views/Catalogue.vue'),name:'store'},
  {path:'/disco/:id/:format',component:()=>import('./views/Album.vue'),name:'album'},
  {path:'/favoritos',component:()=>import('./views/Saved.vue'),name:'favorites'},
  {path:'/tiendas',component:()=>import('./views/Stores.vue'),name:'stores'},
  {path:'/asistente',component:()=>import('./views/Assistant.vue'),name:'assistant'},
  {path:'/informacion',component:()=>import('./views/Information.vue'),name:'information'},
  {path:'/:pathMatch(.*)*',redirect:'/'}
],scrollBehavior(to,from,saved){return new Promise(resolve=>setTimeout(()=>resolve(saved||{top:0}),70));}});
