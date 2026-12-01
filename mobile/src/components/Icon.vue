<script setup>
import { Search,House,Heart,Store,Tag,ArrowLeft,ArrowRight,SlidersHorizontal,MessageCircle,ChevronRight,ExternalLink,RefreshCw,X,Send,Info,Disc3,Share2,Check,WifiOff } from 'lucide-vue-next';
defineProps({name:String,size:{type:Number,default:22}});
const icons={search:Search,home:House,heart:Heart,store:Store,tag:Tag,back:ArrowLeft,arrow:ArrowRight,filters:SlidersHorizontal,chat:MessageCircle,right:ChevronRight,external:ExternalLink,refresh:RefreshCw,close:X,send:Send,info:Info,disc:Disc3,share:Share2,check:Check,offline:WifiOff};
</script>
<template><component :is="icons[name]||Disc3" :size="size" :stroke-width="1.8" aria-hidden="true"/></template>
