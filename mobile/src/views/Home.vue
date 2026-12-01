<script setup>
import { ref,onMounted } from 'vue';
import { useRouter,RouterLink } from 'vue-router';
import Icon from '../components/Icon.vue';import DiscCard from '../components/DiscCard.vue';import LoadState from '../components/LoadState.vue';
import { api } from '../api';import { state } from '../state';
const router=useRouter(),query=ref(''),items=ref([]),loading=ref(true),error=ref(''),offline=ref(false);
function search(){router.push({path:'/buscar',query:query.value.trim()?{q:query.value.trim()}:{}});}
async function load(){loading.value=true;error.value='';try{const data=await api('/catalog');items.value=data.items;offline.value=data.offline;}catch(e){error.value=e.message;}finally{loading.value=false;}}
onMounted(load);
</script>
<template><div class="screen home-screen"><section class="hero"><span class="eyebrow">COMPARA · ENCUENTRA · AHORRA</span><h1>Tu próximo disco.<br><em>Tu mejor elección.</em></h1><p>Vinilos y CDs, distintas tiendas.<br>Encuentra el precio que va contigo.</p><span class="hero-record" aria-hidden="true"></span></section>
<form class="search-bar" role="search" @submit.prevent="search"><Icon name="search"/><label class="sr-only" for="home-search">Buscar artista o álbum</label><input id="home-search" v-model="query" maxlength="150" type="search" placeholder="Artista, álbum…"><button aria-label="Buscar discos"><Icon name="arrow"/></button></form>
<div class="quick-links"><RouterLink to="/buscar?format=vinyl"><span class="mini-vinyl"></span>Vinilos</RouterLink><RouterLink to="/buscar?format=cd"><span class="mini-cd"></span>CDs</RouterLink><RouterLink to="/descuentos"><Icon name="tag"/>Ofertas</RouterLink><RouterLink to="/asistente"><Icon name="chat"/>Asistente</RouterLink></div>
<RouterLink to="/asistente" class="assistant-banner"><span><Icon name="chat"/></span><div><strong>¿Qué disco tienes en mente?</strong><small>Conversemos. Te ayudo a encontrarlo.</small></div><Icon name="right"/></RouterLink>
<div v-if="state.recent.length" class="section-title"><h2>Vuelve a tus discos</h2><RouterLink to="/favoritos?tab=recent">Ver historial <Icon name="arrow" :size="16"/></RouterLink></div><div v-if="state.recent.length" class="horizontal-discs"><DiscCard v-for="item in state.recent.slice(0,6)" :key="item.key" :item="item" saved/></div>
<div class="section-title"><h2>Más opciones para comparar</h2><RouterLink to="/buscar">Ver todos <Icon name="arrow" :size="16"/></RouterLink></div><p v-if="offline" class="offline-note"><Icon name="offline" :size="16"/> Catálogo guardado. Actualiza los precios al recuperar conexión.</p>
<LoadState :loading="loading" :error="error" :empty="!items.length" @retry="load"/><div v-if="!loading&&!error" class="disc-grid"><DiscCard v-for="item in items.slice(0,10)" :key="item.key" :item="item"/></div>
<p class="buy-note">Comparas aquí. Compras y pagas en cada tienda.</p></div></template>
