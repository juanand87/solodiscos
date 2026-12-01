<script setup>
import { ref,computed,watch } from 'vue';import { useRoute,useRouter,RouterLink } from 'vue-router';
import Icon from '../components/Icon.vue';import DiscCard from '../components/DiscCard.vue';import LoadState from '../components/LoadState.vue';
import { api } from '../api';import { state } from '../state';
const route=useRoute(),router=useRouter(),items=ref([]),loading=ref(false),moreLoading=ref(false),error=ref(''),offline=ref(false),hasMore=ref(false),page=ref(1),query=ref(''),filters=ref(null),draft=ref({});let sequence=0;
const discounted=computed(()=>route.name==='discounts'),title=computed(()=>discounted.value?'Discos que bajaron de precio':route.name==='store'?(route.query.name||'Catálogo de la tienda'):'Encuentra tu disco');
function save(key){state.catalogue.set(key,{items:items.value,page:page.value,hasMore:hasMore.value,offline:offline.value,at:Date.now()});if(state.catalogue.size>8)state.catalogue.delete(state.catalogue.keys().next().value);}
async function load(append=false,force=false){
  const key=route.fullPath,request=++sequence;query.value=route.query.q||'';
  const cached=state.catalogue.get(key);if(!append&&!force&&cached&&Date.now()-cached.at<60000){items.value=cached.items;page.value=cached.page;hasMore.value=cached.hasMore;offline.value=cached.offline;error.value='';loading.value=false;moreLoading.value=false;return;}
  if(append)moreLoading.value=true;else{loading.value=true;items.value=[];page.value=1;}error.value='';
  try{const data=await api(discounted.value?'/discounts':'/catalog',{...route.query,name:undefined,store_id:route.name==='store'?route.params.id:undefined,page:append?page.value+1:1});if(request!==sequence)return;
    items.value=append?[...items.value,...data.items]:data.items;page.value=data.page;hasMore.value=data.has_more;offline.value=data.offline;save(key);
  }catch(e){if(request===sequence)error.value=e.message;}finally{if(request===sequence){loading.value=false;moreLoading.value=false;}}
}
function search(){router.push({path:route.path,query:{...route.query,q:query.value.trim()||undefined}});}
function openFilters(){draft.value={format:route.query.format||'',condition:route.query.condition||'',sort:route.query.sort||'stores'};filters.value.showModal();}
function apply(){filters.value.close();router.push({path:route.path,query:{...route.query,...draft.value}});}
watch(()=>route.fullPath,()=>load(),{immediate:true});
</script>
<template><div class="screen"><div class="page-heading"><RouterLink v-if="route.name==='store'" to="/tiendas" class="back-link"><Icon name="back" :size="18"/> Tiendas</RouterLink><span class="eyebrow">{{ discounted?'DESCUENTOS REGISTRADOS':'DISTINTAS TIENDAS, UN CATÁLOGO' }}</span><h1>{{ title }}</h1><p v-if="discounted">Precios menores que el primer precio registrado.</p></div>
<form class="search-bar" role="search" @submit.prevent="search"><Icon name="search"/><label class="sr-only" for="catalogue-search">Buscar artista o álbum</label><input id="catalogue-search" v-model="query" maxlength="150" type="search" placeholder="Busca un artista o álbum"><button aria-label="Buscar"><Icon name="arrow"/></button></form>
<div class="filter-chips"><button :class="{chosen:!route.query.format}" @click="router.push({path:route.path,query:{...route.query,format:undefined}})">Todo</button><button :class="{chosen:route.query.format==='vinyl'}" @click="router.push({path:route.path,query:{...route.query,format:'vinyl'}})">Vinilos</button><button :class="{chosen:route.query.format==='cd'}" @click="router.push({path:route.path,query:{...route.query,format:'cd'}})">CDs</button><button class="filter-button" @click="openFilters"><Icon name="filters" :size="17"/> Filtros</button></div>
<p v-if="offline" class="offline-note"><Icon name="offline" :size="16"/> Información guardada. Los precios pueden haber cambiado.</p>
<LoadState :loading="loading" :error="error" :empty="!items.length" @retry="load(false,true)"/>
<div v-if="!loading" class="disc-grid"><DiscCard v-for="item in items" :key="item.key" :item="item"/></div>
<button v-if="hasMore&&!loading" class="load-more" :disabled="moreLoading" @click="load(true)">{{ moreLoading?'Cargando…':'Ver más discos' }}</button><button v-if="items.length" class="text-button refresh-link" @click="load(false,true)"><Icon name="refresh" :size="14"/> Actualizar resultados</button>
<dialog ref="filters" class="filter-dialog" aria-labelledby="filter-title"><div class="dialog-title"><h2 id="filter-title">A tu manera</h2><button class="icon-button" aria-label="Cerrar filtros" @click="filters.close()"><Icon name="close"/></button></div><form @submit.prevent="apply"><label>Formato<select v-model="draft.format"><option value="">CD y vinilo</option><option value="cd">CD</option><option value="vinyl">Vinilo</option></select></label><label>Condición<select v-model="draft.condition"><option value="">Todas</option><option value="new">Nuevo</option><option value="used">Usado</option><option value="unknown">Sin especificar</option></select></label><label v-if="!discounted">Ordenar por<select v-model="draft.sort"><option value="stores">Más tiendas para comparar</option><option value="price">Menor precio</option><option value="recent">Recién agregados</option><option value="artist">Artista A–Z</option></select></label><button class="primary wide">Aplicar filtros</button></form></dialog>
</div></template>
