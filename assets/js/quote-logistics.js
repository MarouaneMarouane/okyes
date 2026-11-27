(function(root,factory){if(typeof module==='object'&&module.exports)module.exports=factory();else root.OkYesLogistics=factory();}(typeof window!=='undefined'?window:this,function(){
    'use strict';
    function normalize(text){return String(text||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/[^a-z0-9]+/g,' ').trim();}
    function calculate(input,days,config){
        if(!['gammes-v3','gammes-v4'].includes(input.quote_version))return null;
        var location=normalize(input.location),matches=(config.cities||[]).filter(function(city){return [city.city].concat(city.aliases).some(function(name){return (' '+location+' ').includes(' '+normalize(name)+' ');});});
        var city=matches.length===1?matches[0]:null,nights=city&&city.city==='Casablanca'?0:days===null?null:Math.max(0,days-1),lodging=nights===null?null:nights*config.lodgingPerNight;
        return {city:city?city.city:null,distanceKm:city?city.distanceKm:null,transportHT:city?city.transportHT:null,nights:nights,lodgingHT:lodging,totalHT:city&&lodging!==null?city.transportHT+lodging:null};
    }
    return {calculate:calculate};
}));
