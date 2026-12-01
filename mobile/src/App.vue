<script setup>
import { onMounted } from 'vue';
import { useRoute,RouterLink,RouterView } from 'vue-router';
import Icon from './components/Icon.vue';
import { api } from './api';
import { state } from './state';
const route=useRoute();
const tabs=[{to:'/',name:'home',label:'Inicio'},{to:'/buscar',name:'search',label:'Buscar'},{to:'/descuentos',name:'tag',label:'Ofertas'},{to:'/favoritos',name:'heart',label:'Favoritos'},{to:'/tiendas',name:'store',label:'Tiendas'}];
onMounted(async()=>{try{state.config=await api('/config');}catch{/* Search and saved lists remain reachable. */}});
</script>
<template><div class="app-shell"><header class="app-header"><RouterLink to="/" class="brand" aria-label="SoloDiscos, inicio"><span class="brand-disc"></span><span><b>solo</b>discos<span class="brand-dot">.</span></span></RouterLink><RouterLink to="/informacion" class="icon-button header-info" aria-label="Información de SoloDiscos"><Icon name="info"/></RouterLink></header>
<main id="contenido"><RouterView v-slot="{Component}"><Transition name="page" mode="out-in"><component :is="Component"/></Transition></RouterView></main>
<Transition name="toast"><div v-if="state.toast" class="toast-message" role="status">{{ state.toast }}</div></Transition>
<nav class="bottom-nav" aria-label="Navegación principal"><RouterLink v-for="tab in tabs" :key="tab.to" :to="tab.to" :class="{selected:tab.to==='/'?route.path==='/':route.path.startsWith(tab.to)}"><span><Icon :name="tab.name"/></span><small>{{ tab.label }}</small></RouterLink></nav></div></template>
