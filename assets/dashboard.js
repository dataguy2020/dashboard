const $=s=>document.querySelector(s), $$=s=>[...document.querySelectorAll(s)];
const fmt=n=>Number(n||0).toLocaleString(), money=n=>n==null?'—':'$'+Number(n).toFixed(3);
const easternDate=v=>{if(!v)return null; if(/(?:Z|[+-]\d{2}:?\d{2})$/.test(v))return new Date(v); return new Date(v.replace(' ','T')+'-04:00')};
const time=v=>{const d=easternDate(v);return d?new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',month:'numeric',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit',second:'2-digit',timeZoneName:'short'}).format(d):'—'};
const utcDate=v=>{if(!v)return null;if(/(?:Z|[+-]\d{2}:?\d{2})$/.test(String(v)))return new Date(v);return new Date(String(v).replace(' ','T')+'Z')};
const zuluTime=v=>{const d=utcDate(v);if(!d||Number.isNaN(d.getTime()))return '—';const p=new Intl.DateTimeFormat('en-US',{timeZone:'UTC',day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit',hour12:false}).formatToParts(d).reduce((a,x)=>(a[x.type]=x.value,a),{});return `${p.day} ${p.month} ${p.year} ${p.hour}${p.minute}Z`};
const easternAviationTime=v=>{const d=utcDate(v);return d&&!Number.isNaN(d.getTime())?new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit',timeZoneName:'short'}).format(d):'—'};
const aviationDualTime=v=>{const z=zuluTime(v);return z==='—'?'—':`${z}<small class=\"aviation-local-time\">${esc(easternAviationTime(v))}</small>`};
const dateOnly=v=>{if(!v)return 'Date not provided';const m=String(v).match(/^(\d{4})-(\d{2})-(\d{2})/);if(m)return new Intl.DateTimeFormat('en-US',{month:'long',day:'numeric',year:'numeric'}).format(new Date(Number(m[1]),Number(m[2])-1,Number(m[3])));return String(v)};
const esc=v=>String(v??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
const airportNames={
  KBWI:'Baltimore/Washington International Thurgood Marshall Airport',
  KDCA:'Ronald Reagan Washington National Airport',
  KIAD:'Washington Dulles International Airport',
  KMTN:'Martin State Airport',
  KFDK:'Frederick Municipal Airport',
  KESN:'Easton/Newnam Field Airport',
  KSBY:'Salisbury–Ocean City–Wicomico Regional Airport',
  KHGR:'Hagerstown Regional Airport–Richard A. Henson Field',
  KOXB:'Ocean City Municipal Airport',
  KW29:'Bay Bridge Airport',
  KADW:'Joint Base Andrews',
  KDMW:'Carroll County Regional Airport–Jack B. Poage Field',
  KGAI:'Montgomery County Airpark',
  KHEF:'Manassas Regional Airport–Harry P. Davis Field',
  KMRB:'Eastern West Virginia Regional Airport–Shepherd Field',
  KNAK:'Lee Airport',
  KCGS:'College Park Airport',
  KAPG:'Phillips Army Airfield',
  KNHK:'Naval Air Station Patuxent River',
  KJYO:'Leesburg Executive Airport'
};
const airportCoords={KBWI:[39.1754,-76.6684],KDCA:[38.8512,-77.0402],KIAD:[38.9531,-77.4565],KMTN:[39.3257,-76.4138],KFDK:[39.417,-77.3743],KESN:[38.8042,-76.069],KSBY:[38.3405,-75.5103],KHGR:[39.7079,-77.7295],KOXB:[38.3104,-75.1239],KW29:[38.9765,-76.3296],KADW:[38.8108,-76.867],KDMW:[39.6083,-77.0077],KGAI:[39.1683,-77.166],KNAK:[38.9429,-76.5684],KCGS:[38.9806,-76.9223],KAPG:[39.4662,-76.1688],KNHK:[38.2859,-76.4118],KJYO:[39.078,-77.5575]};
const airportRow=station=>metarData.find(x=>String(x.station_id||'').toUpperCase()===String(station||'').toUpperCase());
const airportName=(station,row=null)=>{const code=String(station||'').toUpperCase();return String(airportNames[code]||row?.airport_name||airportRow(station)?.airport_name||'Airport name unavailable')};
const airportDisplayCode=station=>String(station||'').toUpperCase().replace(/^K(?=[A-Z]{3}$)/,'');
const fahrenheit=c=>c==null?'—':`${Math.round(Number(c)*9/5+32)}°F`;
const relativeHumidity=(t,d)=>{if(t==null||d==null)return null;const a=17.625,b=243.04,r=100*Math.exp((a*Number(d))/(b+Number(d))-(a*Number(t))/(b+Number(t)));return Math.max(0,Math.min(100,Math.round(r)))};
const observationAge=v=>{const d=easternDate(v);if(!d)return 'Age unavailable';const mins=Math.max(0,Math.floor((Date.now()-d.getTime())/60000));if(mins<60)return `${mins} min old`;const h=Math.floor(mins/60),m=mins%60;return `${h}h${m?` ${m}m`:''} old`};
const windText=x=>{const speed=x.wind_speed_kt??'—',gust=x.wind_gust_kt!=null?` gusting ${x.wind_gust_kt} kt`:'';if(x.wind_dir_degrees==null)return `${speed} kt${gust}`;return `${Math.round(Number(x.wind_dir_degrees))}° at ${speed} kt${gust}`};
const airportCoordinates=(station,row=null)=>{
  const source=row||airportRow(station)||{};
  const lat=Number(source.latitude),lon=Number(source.longitude);
  if(Number.isFinite(lat)&&Number.isFinite(lon)&&lat>=-90&&lat<=90&&lon>=-180&&lon<=180)return [lat,lon];
  return airportCoords[String(station||'').toUpperCase()]||null;
};
let gasChart, gasHistoryChart, outageHistoryChart, statewideOutageChart, zipHistoryChart, countyLayer, zipOutageLayer, refreshTimer, snapshotTimer, outageData=[], previousOutageCounts=null, countyChanges={}, metarData=[], alertData=[], newsData=[], faaData=[], faaCurrentData=[], faaHistoryData=[], faaArea='current', airData=[], riverData=[], riverSummary=null, roadData=[], roadSummary=null, zipOutageData=null, selectedZip=null, zipLayerOpacity=.58, gasData=null, selectedCounty=null, sortKey='outages', sortDir=-1, snapshotEpoch=null, snapshotCompact=false;
const marylandStateViewport=L.latLngBounds([37.82,-79.70],[39.90,-74.82]);
const midAtlanticPanBounds=L.latLngBounds([36.20,-82.50],[41.80,-72.50]);
const map=L.map('map',{
  zoomControl:false,
  center:[39.0458,-76.6413],
  zoom:8,
  minZoom:6,
  maxZoom:19,
  maxBounds:midAtlanticPanBounds,
  maxBoundsViscosity:1.0,
  worldCopyJump:false
});
map.createPane('basemapPane');
map.getPane('basemapPane').style.zIndex=200;
map.createPane('boundaryPane');
map.getPane('boundaryPane').style.zIndex=350;
map.createPane('operationalPane');
map.getPane('operationalPane').style.zIndex=550;
map.createPane('roadClosurePane');
map.getPane('roadClosurePane').style.zIndex=650;
const baseMaps={
  streets:L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{pane:'basemapPane',attribution:'&copy; OpenStreetMap contributors',noWrap:true,minZoom:6,maxZoom:19}),
  satellite:L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',{pane:'basemapPane',attribution:'Tiles &copy; Esri and imagery providers',noWrap:true,minZoom:6,maxZoom:19}),
  topo:L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',{pane:'basemapPane',attribution:'Map data &copy; OpenStreetMap contributors, SRTM | Map style &copy; OpenTopoMap',noWrap:true,minZoom:6,maxZoom:17})
};
let activeBasemap='streets';
baseMaps.streets.addTo(map);
L.control.zoom({position:'topright'}).addTo(map);
L.control.scale({position:'bottomleft',imperial:true,metric:true,maxWidth:160}).addTo(map);
let marylandStateBounds=null;
const airportMapLayer=L.layerGroup().addTo(map),faaMapLayer=L.layerGroup().addTo(map),aqiMapLayer=L.layerGroup(),riverMapLayer=L.layerGroup().addTo(map),roadMapLayer=L.layerGroup().addTo(map);
const mapLegend=L.control({position:'bottomright'});
mapLegend.onAdd=function(){
 const div=L.DomUtil.create('div','operational-map-legend');
 div.id='operationalMapLegend';
 L.DomEvent.disableClickPropagation(div);
 L.DomEvent.disableScrollPropagation(div);
 return div;
};
mapLegend.addTo(map);
function updateMapLegend(){
 const el=$('#operationalMapLegend');
 if(!el)return;
 const metric=$('#outageMetric')?.value||'outages';
 const outageItems=metric==='percent_out'
  ?[['#2f6f4e','0%'],['#d6c943','> 0–1%'],['#f59e0b','> 1–2%'],['#f97316','> 2–5%'],['#dc2626','> 5–10%'],['#991b1b','> 10%']]
  :[['#2f6f4e','0'],['#65a95b','1–500'],['#d6c943','501–2,500'],['#f59e0b','2,501–5,000'],['#ea580c','5,001–10,000'],['#b91c1c','> 10,000']];
 const outageSection=$('#layerOutages')?.checked?`<div class="legend-section"><strong>${metric==='percent_out'?'County percent out':'Customers without power'}</strong>${outageItems.map(([c,l])=>`<span><i class="legend-swatch" style="background:${c}"></i>${l}</span>`).join('')}</div>`:'';
 const airportSection=$('#layerAirports')?.checked?`<div class="legend-section"><strong>Airport flight category</strong><span><i class="legend-dot vfr"></i>VFR</span><span><i class="legend-dot mvfr"></i>MVFR</span><span><i class="legend-dot ifr"></i>IFR</span><span><i class="legend-dot lifr"></i>LIFR</span><span><i class="legend-dot unk"></i>Unknown</span></div>`:'';
 const faaSection=$('#layerFaa')?.checked?`<div class="legend-section legend-inline"><span><i class="legend-faa">FAA</i>Current/upcoming advisory</span></div>`:'';
 const aqiSection=$('#layerAqi')?.checked?`<div class="legend-section legend-inline"><span><i class="legend-aqi"></i>Air-quality sensor</span></div>`:'';
 const riverSection=$('#layerRivers')?.checked?`<div class="legend-section"><strong>River gauge status</strong><span><i class="legend-river major"></i>Major / moderate</span><span><i class="legend-river minor"></i>Minor / action</span><span><i class="legend-river normal"></i>No flooding</span><span><i class="legend-river unknown"></i>Unavailable</span></div>`:'';
 const roadSection=$('#layerRoads')?.checked?`<div class="legend-section"><strong>Road closures</strong><span><i class="legend-road incident"></i>Incident</span><span><i class="legend-road weather"></i>Weather</span><span><i class="legend-road construction"></i>Construction</span><span><i class="legend-road event"></i>Event / other</span></div>`:'';
 el.innerHTML=`<div class="legend-title">Map legend</div>${outageSection}${airportSection}${faaSection}${aqiSection}${riverSection}${roadSection}`;
 el.style.display=(outageSection||airportSection||faaSection||aqiSection||riverSection||roadSection)?'block':'none';
}
function showMaryland(){
  if(marylandStateBounds){
    map.fitBounds(marylandStateBounds,{padding:[14,14],animate:true});
    map.setMinZoom(6);
    map.setMaxBounds(midAtlanticPanBounds);
  }else map.setView([39.0458,-76.6413],8);
}

function setBasemap(name){
 Object.values(baseMaps).forEach(layer=>{if(map.hasLayer(layer))map.removeLayer(layer)});
 activeBasemap=name;
 if(baseMaps[name])baseMaps[name].addTo(map);
 const label={streets:'OpenStreetMap Streets',satellite:'Esri Satellite',topo:'OpenTopoMap',none:'No basemap'}[name]||'Basemap';
 $('#mapBasemapStatus').textContent=label;
 savePreferences();
}
function updateCoordinateReadout(e){const el=$('#mapCoordinates');if(el)el.textContent=`${e.latlng.lat.toFixed(5)}, ${e.latlng.lng.toFixed(5)} · Zoom ${map.getZoom()}`}
map.on('mousemove',updateCoordinateReadout);
map.on('zoomend',()=>{const el=$('#mapCoordinates');if(el&&!el.textContent.includes('Zoom'))el.textContent=`Zoom ${map.getZoom()}`;else if(el)el.textContent=el.textContent.replace(/Zoom \d+/,`Zoom ${map.getZoom()}`)});

const airMap=L.map('airMap').setView([39,-76.7],7); L.tileLayer('https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png',{attribution:'© OpenStreetMap © CARTO'}).addTo(airMap); let airLayer=L.layerGroup().addTo(airMap);
const api=async p=>{const r=await fetch('api/'+p+(p.includes('?')?'&':'?')+'t='+Date.now(),{cache:'no-store'}); const j=await r.json(); if(!r.ok||!j.ok)throw new Error(j.detail||j.error||r.statusText); return j.data};
const outageColor=(n,metric)=>metric==='percent_out'?(n>10?'#991b1b':n>5?'#dc2626':n>2?'#f97316':n>1?'#f59e0b':n>0?'#d6c943':'#2f6f4e'):(n>10000?'#b91c1c':n>5000?'#ea580c':n>2500?'#f59e0b':n>500?'#d6c943':n>0?'#65a95b':'#2f6f4e');

function renderOperationalOverlays(){
 updateMapLegend();
 airportMapLayer.clearLayers();faaMapLayer.clearLayers();aqiMapLayer.clearLayers();riverMapLayer.clearLayers();roadMapLayer.clearLayers();
 if($('#layerAirports')?.checked){metarData.forEach(x=>{
  const code=String(x.station_id||'').toUpperCase(),c=airportCoordinates(code,x);
  if(!c)return;
  const category=String(x.flight_category||'UNK').toUpperCase();
  const cat=category.toLowerCase();
  const icon=L.divIcon({className:'airport-map-icon',html:`<span class="airport-pin ${cat}"><span class="airport-pin-label">${esc(code.replace(/^K/,''))}</span></span>`,iconSize:[28,28],iconAnchor:[14,14]});
  const temp=x.temp_c==null?'—':Math.round(Number(x.temp_c)*9/5+32)+'°F';
  const location=[x.airport_city,x.airport_state].filter(Boolean).join(', ');
  const popup=`<b>${esc(code)} — ${esc(airportName(code,x))}</b>`+
    (location?`<br>${esc(location)}`:'')+
    `<br><b>${esc(category)}</b> · ${esc(temp)}`+
    `<br>Wind ${x.wind_speed_kt==null?'—':fmt(x.wind_speed_kt)} kt · Vis ${esc(x.visibility_statute_mi||'—')} mi`+
    `<br>Observed ${esc(time(x.obs_time))}`;
  L.marker(c,{icon,title:`${code} ${airportName(code,x)} ${category}`}).bindPopup(popup).addTo(airportMapLayer);
 })}
 if($('#layerFaa')?.checked){const grouped={};faaCurrentData.forEach((x,index)=>{let code=String(x.airport_code||'').toUpperCase();if(code.length===3)code='K'+code;(grouped[code]??=[]).push({...x,__index:index})});Object.entries(grouped).forEach(([code,items])=>{const row=airportRow(code),c=airportCoordinates(code,row);if(!c)return;const icon=L.divIcon({className:'faa-map-icon',html:`<span class="faa-pin">FAA ${items.length}</span>`,iconSize:[48,26],iconAnchor:[24,-6]});const preview=items.slice(0,4).map(x=>`<button class="faa-popup-row" type="button" onclick="openFaaCurrentAdvisory(${x.__index})"><b>${esc(x.event_type||'Advisory')}</b><span>${esc(x.reason||'No reason supplied')}</span></button>`).join('');const more=items.length>4?`<small>+${items.length-4} additional ${items.length-4===1?'advisory':'advisories'}</small>`:'';L.marker(c,{icon,zIndexOffset:1000,title:`${items.length} FAA advisories for ${code}`}).bindPopup(`<div class="rich-popup faa-popup"><h3>${esc(code)} — ${esc(airportName(code,row))}</h3><p>${items.length} current/upcoming FAA ${items.length===1?'advisory':'advisories'}</p>${preview}${more}</div>`).addTo(faaMapLayer)})}
 if($('#layerAqi')?.checked){aqiMapLayer.addTo(map);airData.forEach(x=>{if(!x.latitude||!x.longitude)return;const [label,c]=aqi(x.pm25_atm);L.circleMarker([x.latitude,x.longitude],{radius:6,color:c,fillColor:c,fillOpacity:.8,weight:1}).bindPopup(`<b>${esc(x.sensor_name||x.sensor_index)}</b><br>PM2.5 ${esc(x.pm25_atm)} · ${label}`).addTo(aqiMapLayer)})}else if(map.hasLayer(aqiMapLayer))map.removeLayer(aqiMapLayer);
 if($('#layerRivers')?.checked){riverData.forEach(x=>{
  const lat=Number(x.latitude),lon=Number(x.longitude);if(!Number.isFinite(lat)||!Number.isFinite(lon))return;
  const category=riverCategoryName(x.flood_category),cls=riverCategoryClass(category);
  const icon=L.divIcon({className:'river-map-icon',html:`<span class="river-pin ${cls}">≈</span>`,iconSize:[26,26],iconAnchor:[13,13]});
  const popup=`<div class="rich-popup river-popup"><h3>${esc(x.station_name||x.gauge_name||x.gauge_id)}</h3><p>${esc(x.waterbody_name||x.county_name||'Maryland NWPS gauge')}</p><div class="river-status ${cls}">${esc(category)}</div><div class="rich-popup-grid"><span><b>${riverValue(x.observed_stage,'ft')}</b><br>observed stage</span><span><b>${riverValue(x.forecast_stage,'ft')}</b><br>forecast stage</span></div><small>Observed ${riverTime(x.observed_time)}<br>Polled ${riverTime(x.source_polled_at||x.last_seen_at)}</small></div>`;
  L.marker([lat,lon],{icon,title:`${x.gauge_id} ${category}`}).bindPopup(popup).addTo(riverMapLayer);
 })}
 if($('#layerRoads')?.checked){roadData.forEach(x=>{
  const lat=Number(x.latitude),lon=Number(x.longitude);if(!Number.isFinite(lat)||!Number.isFinite(lon))return;
  const category=roadCategoryName(x.dashboard_category),cls=roadCategoryClass(category);
  const icon=L.divIcon({className:'road-map-icon',html:`<span class="road-pin ${cls}">×</span>`,iconSize:[28,28],iconAnchor:[14,14]});
  const location=roadLocation(x),period=roadPeriod(x);
  const popup=`<div class="rich-popup road-popup"><h3>${esc(x.road_name||'Unnamed road')}</h3><p>${esc(location)}</p><div class="road-status ${cls}">${esc(category)}</div><p>${esc(x.closure_summary||x.type_summary||x.closure_type||'Active road closure')}</p><div class="rich-popup-grid"><span><b>${esc(x.direction||'—')}</b><br>direction</span><span><b>${esc(x.lanes||'—')}</b><br>lanes</span></div><small>${esc(period)}<br>Polled ${roadTime(x.source_polled_at||x.last_seen_at)}</small></div>`;
  L.marker([lat,lon],{icon,pane:'roadClosurePane',zIndexOffset:900,title:`${x.road_name||'Road closure'} — ${category}`}).bindPopup(popup).addTo(roadMapLayer);
 })}
 if($('#layerOutages')&&!$('#layerOutages').checked&&countyLayer&&map.hasLayer(countyLayer))map.removeLayer(countyLayer);else if(countyLayer&&!map.hasLayer(countyLayer))countyLayer.addTo(map);renderZipOutages()
}
function applyLayoutMode(mode){const visible={operations:['outagesPanel','outageHistoryPanel','alertsPanel','faaPanel','metarPanel','airPanel','gasPanel','newsPanel'],aviation:['metarPanel','faaPanel','outagesPanel','outageHistoryPanel'],weather:['alertsPanel','outagesPanel','outageHistoryPanel','airPanel','metarPanel'],executive:['outagesPanel','outageHistoryPanel','gasPanel','alertsPanel','newsPanel']}[mode]||[];$$('#dashboardGrid>.panel').forEach(p=>p.classList.toggle('layout-hidden',!visible.includes(p.id)));localStorage.setItem('eocLayoutMode',mode);setTimeout(()=>{map.invalidateSize();airMap.invalidateSize();if(!selectedCounty)showMaryland()},150)}
function playAlertTone(){if(!$('#soundAlerts')?.checked)return;try{const ctx=new (window.AudioContext||window.webkitAudioContext)(),o=ctx.createOscillator(),g=ctx.createGain();o.frequency.value=740;g.gain.setValueAtTime(.05,ctx.currentTime);g.gain.exponentialRampToValueAtTime(.001,ctx.currentTime+.3);o.connect(g).connect(ctx.destination);o.start();o.stop(ctx.currentTime+.3)}catch(e){}}

async function zipOutages(){
 const payload=await api('outages_zip.php');zipOutageData=payload;renderZipOutages();renderZipAnalytics();renderZipIntelligence();
 const summary=payload?.summary||{};$('#kpiZipAffected').textContent=fmt(summary.affected_zip_count||0);$('#kpiZipDetail').textContent=`${fmt(summary.total_outages||0)} customers out`;
 try{const stats=await api('zip_statistics.php');if(stats){$('#kpiZipAffected').textContent=fmt(stats.affected_zips||summary.affected_zip_count||0);$('#kpiZipDetail').textContent=`${fmt(stats.customers_out||summary.total_outages||0)} customers out`;}}catch(e){console.warn('ZIP statistics unavailable',e)}
}
function zipColor(p){const metric=$('#outageMetric')?.value||'outages';const n=Number(p?.[metric]||0);if(metric==='percent_out'){if(n>=25)return'#6f1010';if(n>=10)return'#b42318';if(n>=5)return'#e87519';if(n>=1)return'#d4a017';if(n>0)return'#7a9b35';return'#36546b'}return outageColor(n,'outages')}
function renderZipOutages(){
 if(zipOutageLayer){map.removeLayer(zipOutageLayer);zipOutageLayer=null}
 if(!$('#layerZipOutages')?.checked||!zipOutageData?.features?.length)return;
 zipOutageLayer=L.geoJSON(zipOutageData,{pane:'overlayPane',style:f=>({color:selectedZip&&f.properties?.zip_code===selectedZip?'#fff':'#d9f5ff',weight:selectedZip&&f.properties?.zip_code===selectedZip?2.5:.7,fillColor:zipColor(f.properties),fillOpacity:selectedZip&&f.properties?.zip_code!==selectedZip?Math.max(.12,zipLayerOpacity*.28):zipLayerOpacity}),onEachFeature:(f,l)=>{const p=f.properties||{};l.on('click',()=>selectZip(p.zip_code,l));l.bindPopup(`<div class="rich-popup"><h3>ZIP ${esc(p.zip_code||'—')}</h3><p>${esc(p.zip_name||'Maryland')}</p><div class="rich-popup-grid"><span><b>${fmt(p.outages)}</b><br>customers out</span><span><b>${Number(p.percent_out||0).toFixed(3)}%</b><br>outage rate</span><span><b>${fmt(p.customers)}</b><br>customers served</span><span><b>${fmt(p.population)}</b><br>population</span><span><b>${fmt(p.housing_units)}</b><br>housing units</span><span><b>${fmt(p.estimated_population_affected)}</b><br>estimated people affected</span></div><small>Observed ${easternAviationTime(p.observed_at||p.last_seen_at||p.ingest_time)}</small></div>`)}}).addTo(map);
}
function selectZip(zip,layer=null){selectedZip=zip;renderZipOutages();const target=layer||(()=>{let x=null;zipOutageLayer?.eachLayer(l=>{if(l.feature?.properties?.zip_code===zip)x=l});return x})();if(target){map.fitBounds(target.getBounds(),{maxZoom:12,padding:[28,28]});target.openPopup()}renderZipIntelligence();}
function renderZipAnalytics(){const s=zipOutageData?.summary||{};$('#zipAffectedCount').textContent=fmt(s.affected_zip_count||0);$('#zipTopOutages').textContent=s.top_outages?.zip_code?`${s.top_outages.zip_code} · ${fmt(s.top_outages.outages)}`:'—';$('#zipTopPercent').textContent=s.top_percent?.zip_code?`${s.top_percent.zip_code} · ${Number(s.top_percent.percent_out||0).toFixed(3)}%`:'—';$('#zipEstimatedPopulation').textContent=fmt(s.estimated_population_affected||0)}
function zipFeatureRows(){return (zipOutageData?.features||[]).map(f=>f.properties||{})}
async function searchZipAndSelect(query){const q=String(query||'').trim();if(!q)return;try{const d=await api(`search_zip.php?q=${encodeURIComponent(q)}&limit=10`),rows=d.results||d.zips||[];if(rows.length){const exact=rows.find(x=>String(x.zip_code)===q)||rows[0];if(exact?.zip_code){selectZip(String(exact.zip_code));return}}}catch(e){console.warn('ZIP search API unavailable',e)}const local=zipFeatureRows().find(x=>String(x.zip_code).includes(q));if(local?.zip_code)selectZip(String(local.zip_code));}
function renderZipIntelligence(){const q=($('#zipIntelligenceFilter')?.value||$('#zipFilter')?.value||'').trim().toLowerCase(),sort=$('#zipSort')?.value||'outages';let rows=zipFeatureRows().filter(p=>!q||String(p.zip_code||'').includes(q)||String(p.zip_name||'').toLowerCase().includes(q));rows.sort((a,b)=>Number(b[sort]||0)-Number(a[sort]||0));$('#zipIntelligenceCount').textContent=`${fmt(rows.length)} Maryland ZIP areas · ${fmt(rows.filter(x=>Number(x.outages)>0).length)} affected`;$('#zipIntelligenceList').innerHTML=rows.length?rows.slice(0,150).map(p=>`<article class="intelligence-card ${selectedZip===p.zip_code?'selected':''}"><div class="card-title"><strong>ZIP ${esc(p.zip_code)}</strong><span>${fmt(p.outages)} out</span></div><p>${Number(p.percent_out||0).toFixed(3)}% · ${fmt(p.customers)} customers served</p><small>Population ${fmt(p.population)} · Housing ${fmt(p.housing_units)}</small><div class="card-actions"><button type="button" data-zip-map="${esc(p.zip_code)}">Show on map</button><button type="button" data-zip-history="${esc(p.zip_code)}">History</button></div></article>`).join(''):'<div class="empty-state">No ZIP areas match the current search.</div>';$$('[data-zip-map]').forEach(b=>b.onclick=()=>selectZip(b.dataset.zipMap));$$('[data-zip-history]').forEach(b=>b.onclick=()=>loadZipHistory(b.dataset.zipHistory));}
async function loadZipHistory(zip){const range=$('#zipHistoryRange')?.value||'7d',d=await api(`outages_zip_history.php?zip=${encodeURIComponent(zip)}&range=${encodeURIComponent(range)}`),rows=d.points||[];$('#zipHistoryPanel').hidden=false;$('#zipHistoryTitle').textContent=`ZIP ${zip} outage history`;if(zipHistoryChart)zipHistoryChart.destroy();zipHistoryChart=new Chart($('#zipHistoryChart'),{type:'line',data:{labels:rows.map(x=>outageHistoryLabel(x.timestamp_iso||x.timestamp,range)),datasets:[{label:'Customers out',data:rows.map(x=>Number(x.outages||0)),borderWidth:2,tension:.18,fill:true,pointRadius:rows.length>180?0:2},{label:'Percent out',data:rows.map(x=>Number(x.percent_out||0)),borderWidth:2,tension:.18,yAxisID:'y1',pointRadius:0}]},options:{responsive:true,maintainAspectRatio:false,interaction:{intersect:false,mode:'index'},scales:{y:{beginAtZero:true},y1:{beginAtZero:true,position:'right',grid:{drawOnChartArea:false},ticks:{callback:v=>Number(v).toFixed(2)+'%'}}}}})}
async function overview(){const d=await api('overview.php'); $('#kpiOut').textContent=fmt(d.outage.outages); $('#kpiPct').textContent=Number(d.outage.percent||0).toFixed(3)+'%'; $('#kpiGas').textContent=d.gas?money(d.gas.regular):'—'; $('#kpiAlerts').textContent=fmt(d.activeAlerts); const detail=$('#kpiAlertsDetail'); if(detail)detail.textContent=`${fmt(d.activeAlertRecords||0)} active record${Number(d.activeAlertRecords||0)===1?'':'s'} · ${fmt(d.activeAlertEventTypes||0)} event type${Number(d.activeAlertEventTypes||0)===1?'':'s'}`; $('#kpiAirports').textContent=fmt(d.metarCount);if($('#kpiRivers')&&d.rivers){$('#kpiRivers').textContent=fmt(d.rivers.total);$('#kpiRiversDetail').textContent=`${fmt(d.rivers.elevated||0)} elevated · latest ${riverTime(d.rivers.latest_poll)}`}if($('#kpiRoads')&&d.roads){$('#kpiRoads').textContent=fmt(d.roads.total);$('#kpiRoadsDetail').textContent=`${fmt(d.roads.incident||0)} incident · latest ${roadTime(d.roads.latest_poll)}`}}

function normalizeCounty(s){return String(s||'').replace(' County','').trim()}

function setOutageView(view){const zip=view==='zip';const table=$('#outageRows')?.closest('.table-wrap');if(table)table.hidden=zip;$('#outagePanelTitle').textContent=zip?'ZIP Outage Status':'County Status';$('#countyFilter').hidden=zip;$('#zipFilter').hidden=!zip;$('#zipAnalytics').hidden=!zip;$('#layerOutages').checked=!zip;$('#layerZipOutages').checked=zip;if(zip){$('#countyDetail').innerHTML='<strong>ZIP outage intelligence</strong><span>Select a ZIP polygon or use the ZIP Outages tab.</span>';renderZipAnalytics();renderZipIntelligence()}else{$('#countyDetail').textContent='Select a county on the map or table.'}renderOperationalOverlays();renderZipOutages();updateMapLegend()}
function selectCounty(name){selectedCounty=name; const x=outageData.find(r=>normalizeCounty(r.area)===name); $('#countyDetail').innerHTML=x?`<div class="county-detail-heading"><strong>${esc(x.area)}</strong><span>County</span></div><div class="county-detail-grid"><span><b>${fmt(x.outages)}</b><small>Customers out</small></span><span><b>${Number(x.percent_out||0).toFixed(3)}%</b><small>Outage rate</small></span><span class="county-detail-served"><b>${fmt(x.customers)}</b><small>Customers served</small></span></div>`:'Select a county on the map or table.'; renderOutageTable(); if(countyLayer)countyLayer.eachLayer(l=>{if(normalizeCounty(l.feature.properties.NAME)===name){l.openPopup(); map.fitBounds(l.getBounds(),{maxZoom:9})}})}
function changeBadge(name){const c=countyChanges[name];if(!c)return '';const sign=c.delta>0?'+':'';const cls=c.current===0?'restored':c.delta>0?'increase':'decrease';return `<span class="outage-change ${cls}" title="Previous: ${fmt(c.previous)} customers out">${sign}${fmt(c.delta)}</span>`}
function renderOutageTable(){const q=$('#countyFilter').value.toLowerCase(); let rows=outageData.filter(x=>x.area.toLowerCase().includes(q)); rows.sort((a,b)=>{const av=a[sortKey],bv=b[sortKey]; return (typeof av==='string'?av.localeCompare(bv):Number(av||0)-Number(bv||0))*sortDir}); $('#outageRows').innerHTML=rows.map(x=>{const name=normalizeCounty(x.area);return `<tr data-county="${esc(name)}" class="${selectedCounty===name?'selected':''}"><td>${esc(x.area)}</td><td>${fmt(x.outages)} ${changeBadge(name)}</td><td>${fmt(x.customers)}</td><td>${Number(x.percent_out||0).toFixed(3)}%</td></tr>`}).join(''); $$('#outageRows tr').forEach(tr=>tr.onclick=()=>selectCounty(tr.dataset.county))}
function countyPulseClass(change){if(!change)return '';if(change.current===0)return 'county-pulse-restored';if(change.previous===0&&change.current>0)return 'county-pulse-new';return change.delta>0?'county-pulse-increase':'county-pulse-decrease'}
function pulseDelay(name){let hash=0;for(const ch of name)hash=(hash*31+ch.charCodeAt(0))>>>0;return ((hash%9)*0.11).toFixed(2)+'s'}
async function renderCountyMap(latest){
 const metric=$('#outageMetric').value,by={}; outageData.forEach(x=>by[normalizeCounty(x.area)]=x);
 const geo=await fetch('https://raw.githubusercontent.com/plotly/datasets/master/geojson-counties-fips.json').then(r=>r.json());
 const md={...geo,features:geo.features.filter(f=>String(f.id).startsWith('24'))};
 if(countyLayer)countyLayer.remove();
 countyLayer=L.geoJSON(md,{
  pane:'boundaryPane',
  style:f=>{const name=normalizeCounty(f.properties.NAME),x=by[name],n=Number(x?.[metric]||0),change=countyChanges[name];return{color:change?(change.current===0?'#39d27d':change.delta>0?'#ff5a64':'#4dd6ff'):(selectedCounty===name?'#fff':'#41546a'),weight:change?4:(selectedCounty===name?3:1),fillColor:outageColor(n,metric),fillOpacity:.82}},
  onEachFeature:(f,l)=>{
   const name=normalizeCounty(f.properties.NAME),x=by[name],change=countyChanges[name];
   l.on({
    click:()=>selectCounty(name),
    dblclick:e=>{L.DomEvent.stopPropagation(e);selectedCounty=name;selectCounty(name);map.fitBounds(l.getBounds(),{padding:[24,24],maxZoom:10,animate:true})},
    mouseover:e=>e.target.setStyle({weight:4,color:'#fff'}),
    mouseout:e=>{if(name!==selectedCounty&&!countyChanges[name])countyLayer.resetStyle(e.target)}
   });
   const delta=change?`<br><b>Change:</b> ${change.delta>0?'+':''}${fmt(change.delta)} since last update`:'<br>No change since last update';
   l.bindPopup(`<b>${esc(f.properties.NAME)}</b><br>Out: ${fmt(x?.outages)}<br>Customers: ${fmt(x?.customers)}<br>% Out: ${Number(x?.percent_out||0).toFixed(3)}%${delta}<br><small>Double-click to zoom to this county.</small>`)
  }
 }).addTo(map);
 marylandStateBounds=countyLayer.getBounds();
 countyLayer.eachLayer(l=>{const name=normalizeCounty(l.feature.properties.NAME),cls=countyPulseClass(countyChanges[name]),el=l.getElement();if(cls&&el){el.classList.add(cls);el.style.animationDelay=pulseDelay(name);setTimeout(()=>{el.classList.remove(cls);el.style.animationDelay=''},9000)}});
 if(!selectedCounty)showMaryland();
 renderOperationalOverlays();
}

function formatAge(seconds){seconds=Math.max(0,Math.floor(seconds));if(seconds<60)return `${seconds} second${seconds===1?'':'s'}`;const m=Math.floor(seconds/60);if(m<60)return `${m} minute${m===1?'':'s'}`;const h=Math.floor(m/60),rm=m%60;if(h<24)return `${h}h ${rm}m`;const days=Math.floor(h/24);return `${days} day${days===1?'':'s'} ${h%24}h`}
function updateSnapshotDisplay(){if(!snapshotEpoch){$('#snapshotClock').textContent='No data';$('#snapshotDate').textContent='';$('#snapshotAge').textContent='Age: —';return}const d=new Date(snapshotEpoch*1000);const clock=new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',hour:'numeric',minute:'2-digit',second:'2-digit',timeZoneName:'short'}).format(d);const date=new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',weekday:'long',month:'long',day:'numeric',year:'numeric'}).format(d);const age=formatAge(Date.now()/1000-snapshotEpoch);$('#snapshotClock').textContent=clock;$('#snapshotDate').textContent=snapshotCompact?date.split(',')[0]:date;$('#snapshotAge').textContent=`Age: ${age}`;$('#outageTime').classList.toggle('compact',snapshotCompact)}
function startSnapshotClock(){clearInterval(snapshotTimer);updateSnapshotDisplay();snapshotTimer=setInterval(()=>{updateSnapshotDisplay();updateFaaCountdowns()},1000)}
async function outages(){const d=await api('outages.php');const next=d.counties||[],nextCounts={};next.forEach(x=>nextCounts[normalizeCounty(x.area)]=Number(x.outages||0));countyChanges={};if(previousOutageCounts){Object.entries(nextCounts).forEach(([name,current])=>{const previous=Number(previousOutageCounts[name]??0);if(current!==previous)countyChanges[name]={previous,current,delta:current-previous}})}previousOutageCounts=nextCounts;outageData=next;populateOutageHistoryCounties();snapshotEpoch=d.latest_epoch??(d.latest_iso?Math.floor(new Date(d.latest_iso).getTime()/1000):null);startSnapshotClock();renderOutageTable();await renderCountyMap(d.latest);const changed=Object.keys(countyChanges);if(changed.length)toast(`${changed.length} ${changed.length===1?'county has':'counties have'} a changed outage count since the previous refresh.`,'warning')}

function populateOutageHistoryCounties(){
 const select=$('#outageHistoryScope');if(!select)return;
 const current=select.value;
 const counties=[...new Set(outageData.map(x=>x.area).filter(Boolean))].sort((a,b)=>a.localeCompare(b));
 select.innerHTML='<option value="STATE">Statewide</option>'+counties.map(x=>`<option value="${esc(x)}">${esc(x)}</option>`).join('');
 if(current==='STATE'||counties.includes(current))select.value=current;
}
function outageHistoryLabel(iso,range){const d=easternDate(iso);if(!d)return '—';const options=range==='24h'?{hour:'numeric',minute:'2-digit'}:range==='7d'?{weekday:'short',hour:'numeric'}:{month:'short',day:'numeric'};return new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',...options}).format(d)}
async function loadOutageHistory(){
 populateOutageHistoryCounties();
 const area=$('#outageHistoryScope')?.value||'STATE',range=$('#outageHistoryRange')?.value||'7d';
 const query=area==='STATE'?`outage_history.php?scope=state&range=${encodeURIComponent(range)}`:`outage_history.php?scope=county&county=${encodeURIComponent(area)}&range=${encodeURIComponent(range)}`;
 const d=await api(query),rows=d.points||[],label=area==='STATE'?'Maryland statewide':area;
 $('#outageHistorySummary').textContent=`${label} · ${rows.length.toLocaleString()} historical points`;
 if(outageHistoryChart)outageHistoryChart.destroy();
 outageHistoryChart=new Chart($('#outageHistoryChart'),{type:'line',data:{labels:rows.map(x=>outageHistoryLabel(x.timestamp_iso||x.timestamp,range)),datasets:[{label:'Customers without power',data:rows.map(x=>Number(x.outages||0)),borderWidth:2,tension:.18,fill:true,pointRadius:rows.length>180?0:2,pointHoverRadius:5}]},options:{responsive:true,maintainAspectRatio:false,interaction:{intersect:false,mode:'index'},plugins:{legend:{labels:{color:getComputedStyle(document.body).getPropertyValue('--text').trim()||'#edf4fb'}},tooltip:{callbacks:{title:items=>{const row=rows[items[0]?.dataIndex];return row?time(row.timestamp_iso||row.timestamp):''},label:c=>`${fmt(c.parsed.y)} customers without power`}}},scales:{x:{ticks:{color:getComputedStyle(document.body).getPropertyValue('--muted').trim()||'#9fb0c3',maxTicksLimit:10,maxRotation:0},grid:{display:false}},y:{beginAtZero:true,ticks:{color:getComputedStyle(document.body).getPropertyValue('--muted').trim()||'#9fb0c3',callback:v=>fmt(v)}}}}});
 const values=rows.map(x=>Number(x.outages||0)),latest=values.at(-1)??0,peak=values.length?Math.max(...values):0,peakIndex=values.indexOf(peak),peakTime=peakIndex>=0?time(rows[peakIndex].timestamp_iso||rows[peakIndex].timestamp):'—';
 $('#outageHistoryStats').innerHTML=`<span>Latest: <b>${fmt(latest)}</b></span><span>Peak: <b>${fmt(peak)}</b></span><span>Peak time: <b>${esc(peakTime)}</b></span><span>Range: <b>${esc($('#outageHistoryRange').selectedOptions[0]?.textContent||range)}</b></span>`;
}

function renderGasChart(){if(!gasData)return; const metric=$('#gasMetric').value,label={regular:'Regular',mid_grade:'Mid-grade',premium:'Premium',diesel:'Diesel'}[metric]; const rows=(gasData.history||[]).filter(x=>x[metric]!==null&&x[metric]!==undefined&&x[metric]!==''); if(gasChart)gasChart.destroy(); gasChart=new Chart($('#gasChart'),{type:'line',data:{labels:rows.map(x=>x.price_date),datasets:[{label,data:rows.map(x=>Number(x[metric])),borderWidth:2,tension:.25,fill:true,pointRadius:3}]},options:{interaction:{intersect:false,mode:'index'},plugins:{legend:{labels:{color:'#dce8f4'}},tooltip:{callbacks:{label:c=>label+': '+money(c.parsed.y)}}},scales:{x:{ticks:{color:'#9fb0c3'}},y:{ticks:{color:'#9fb0c3',callback:v=>'$'+Number(v).toFixed(2)}}}}})}
async function gas(){gasData=await api('gas.php?range=90d'); const c=gasData.current; $('#gasCards').innerHTML=c?['regular','mid_grade','premium','diesel'].map(k=>`<button class="gas-card ${$('#gasMetric').value===k?'active':''}" data-metric="${k}"><span>${k.replace('_',' ')}</span><b>${money(c[k])}</b></button>`).join(''):'<div class="empty">No Maryland gas data.</div>'; $$('.gas-card').forEach(b=>b.onclick=()=>{$('#gasMetric').value=b.dataset.metric; renderGasCardsAndChart()}); renderGasChart()}
function renderGasCardsAndChart(){if(!gasData)return; const c=gasData.current; $$('.gas-card').forEach(b=>b.classList.toggle('active',b.dataset.metric===$('#gasMetric').value)); renderGasChart()}
function gasDateLabel(value){const d=new Date(String(value)+'T12:00:00');return Number.isNaN(d.getTime())?String(value):new Intl.DateTimeFormat('en-US',{month:'short',day:'numeric',year:'2-digit'}).format(d)}
function renderGasHistoryModal(){const rows=gasData?.history||[],current=gasData?.current,labels={regular:'Regular',mid_grade:'Mid-grade',premium:'Premium',diesel:'Diesel'},keys=Object.keys(labels),text=getComputedStyle(document.body).getPropertyValue('--text').trim()||'#edf4fb',muted=getComputedStyle(document.body).getPropertyValue('--muted').trim()||'#9fb0c3';$('#gasCurrentCards').innerHTML=current?keys.map(k=>`<article><span>${labels[k]}</span><strong>${money(current[k])}</strong></article>`).join(''):'<div class="empty">No current Maryland gas prices.</div>';$('#gasHistorySummary').textContent=`${fmt(rows.length)} daily price records${rows.length?` · ${gasDateLabel(rows[0].price_date)} to ${gasDateLabel(rows.at(-1).price_date)}`:''}`;if(gasHistoryChart)gasHistoryChart.destroy();gasHistoryChart=new Chart($('#gasHistoryChart'),{type:'line',data:{labels:rows.map(x=>gasDateLabel(x.price_date)),datasets:keys.map(k=>({label:labels[k],data:rows.map(x=>x[k]===null||x[k]===''?null:Number(x[k])),borderWidth:2,tension:.2,fill:false,pointRadius:rows.length>120?0:2,pointHoverRadius:5,spanGaps:true}))},options:{responsive:true,maintainAspectRatio:false,interaction:{intersect:false,mode:'index'},plugins:{legend:{position:'top',labels:{color:text,usePointStyle:true}},tooltip:{callbacks:{label:c=>`${c.dataset.label}: ${money(c.parsed.y)}`}}},scales:{x:{ticks:{color:muted,maxTicksLimit:10,maxRotation:0},grid:{display:false}},y:{ticks:{color:muted,callback:v=>'$'+Number(v).toFixed(2)},title:{display:true,text:'Price per gallon',color:muted}}}}})}
async function loadGasHistory(){const range=$('#gasHistoryRange')?.value||'90d';$('#gasHistorySummary').textContent='Loading history…';gasData=await api(`gas.php?range=${encodeURIComponent(range)}`);renderGasHistoryModal()}
function openGasModal(){const modal=$('#gasModal');modal.hidden=false;modal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');loadGasHistory().catch(e=>{toast('Gas price history could not be loaded.','warning');console.error(e)})}
function closeGasModal(){const modal=$('#gasModal');modal.hidden=true;modal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');if(gasHistoryChart){gasHistoryChart.destroy();gasHistoryChart=null}}

function outageModalDateLabel(value,range){const d=easternDate(value);if(!d)return '—';const opts=range==='24h'?{hour:'numeric',minute:'2-digit'}:range==='7d'?{weekday:'short',hour:'numeric'}:range==='30d'||range==='90d'?{month:'short',day:'numeric'}:{month:'short',year:'2-digit'};return new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',...opts}).format(d)}
function renderStatewideOutageModal(d){const rows=d?.points||[],range=$('#statewideOutageRange')?.value||'90d',text=getComputedStyle(document.body).getPropertyValue('--text').trim()||'#edf4fb',muted=getComputedStyle(document.body).getPropertyValue('--muted').trim()||'#9fb0c3',outages=rows.map(x=>Number(x.outages||0)),percents=rows.map(x=>Number(x.percent_out||0)),latest=rows.at(-1),peak=outages.length?Math.max(...outages):0,peakIndex=outages.indexOf(peak),avg=outages.length?Math.round(outages.reduce((a,b)=>a+b,0)/outages.length):0,maxPct=percents.length?Math.max(...percents):0;$('#statewideOutageSummary').textContent=`${fmt(rows.length)} historical points${rows.length?` · ${time(rows[0].timestamp_iso||rows[0].timestamp)} to ${time(rows.at(-1).timestamp_iso||rows.at(-1).timestamp)}`:''}`;$('#statewideOutageCards').innerHTML=`<article><span>Current customers out</span><strong>${fmt(latest?.outages||0)}</strong></article><article><span>Current outage rate</span><strong>${Number(latest?.percent_out||0).toFixed(3)}%</strong></article><article><span>Peak customers out</span><strong>${fmt(peak)}</strong><small>${peakIndex>=0?time(rows[peakIndex].timestamp_iso||rows[peakIndex].timestamp):'—'}</small></article><article><span>Average customers out</span><strong>${fmt(avg)}</strong></article><article><span>Maximum outage rate</span><strong>${maxPct.toFixed(3)}%</strong></article><article><span>Customers served</span><strong>${fmt(latest?.customers||0)}</strong></article>`;if(statewideOutageChart)statewideOutageChart.destroy();statewideOutageChart=new Chart($('#statewideOutageChart'),{type:'line',data:{labels:rows.map(x=>outageModalDateLabel(x.timestamp_iso||x.timestamp,range)),datasets:[{label:'Customers without power',data:outages,yAxisID:'y',borderWidth:2,tension:.18,fill:true,pointRadius:rows.length>180?0:2,pointHoverRadius:5},{label:'Percent out',data:percents,yAxisID:'y1',borderWidth:2,tension:.18,fill:false,pointRadius:rows.length>180?0:2,pointHoverRadius:5}]},options:{responsive:true,maintainAspectRatio:false,interaction:{intersect:false,mode:'index'},plugins:{legend:{position:'top',labels:{color:text,usePointStyle:true}},tooltip:{callbacks:{title:items=>{const row=rows[items[0]?.dataIndex];return row?time(row.timestamp_iso||row.timestamp):''},label:c=>c.dataset.yAxisID==='y1'?`${c.dataset.label}: ${Number(c.parsed.y).toFixed(3)}%`:`${c.dataset.label}: ${fmt(c.parsed.y)}`}}},scales:{x:{ticks:{color:muted,maxTicksLimit:10,maxRotation:0},grid:{display:false}},y:{beginAtZero:true,position:'left',ticks:{color:muted,callback:v=>fmt(v)},title:{display:true,text:'Customers out',color:muted}},y1:{beginAtZero:true,position:'right',grid:{drawOnChartArea:false},ticks:{color:muted,callback:v=>Number(v).toFixed(2)+'%'},title:{display:true,text:'Percent out',color:muted}}}}})}
async function loadStatewideOutageHistory(){const range=$('#statewideOutageRange')?.value||'90d';$('#statewideOutageSummary').textContent='Loading history…';const d=await api(`outage_history.php?scope=state&range=${encodeURIComponent(range)}`);renderStatewideOutageModal(d)}
function openOutageModal(){const modal=$('#outageModal');modal.hidden=false;modal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');loadStatewideOutageHistory().catch(e=>{toast('Statewide outage history could not be loaded.','warning');console.error(e)})}
function closeOutageModal(){const modal=$('#outageModal');modal.hidden=true;modal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');if(statewideOutageChart){statewideOutageChart.destroy();statewideOutageChart=null}}

function faaAirportCode(station){return String(station||'').toUpperCase().replace(/^K(?=[A-Z]{3}$)/,'')}
function advisoryCounts(){const counts={};faaCurrentData.forEach(x=>{const code=String(x.airport_code||'').toUpperCase();counts[code]=(counts[code]||0)+1});return counts}
function renderMetar(){const q=$('#airportFilter').value.toLowerCase(),cat=$('#flightFilter').value,counts=advisoryCounts();const rows=metarData.filter(x=>(x.station_id+' '+airportName(x.station_id,x)+' '+(x.airport_city||'')+' '+(x.airport_state||'')+' '+(x.raw_observation||'')).toLowerCase().includes(q)&&(cat==='ALL'||x.flight_category===cat));$('#metarList').innerHTML=rows.map(x=>{const f=x.flight_category||'UNK',cls=f==='VFR'?'':f==='MVFR'?'warn':'danger',name=airportName(x.station_id,x),displayCode=airportDisplayCode(x.station_id),advisories=counts[faaAirportCode(x.station_id)]||0,rh=relativeHumidity(x.temp_c,x.dewpoint_c),advisoryBadge=advisories?`<span class="airport-advisory-badge" title="${advisories} active FAA ${advisories===1?'advisory':'advisories'}">FAA ${advisories}</span>`:'<span class="airport-advisory-badge none">No FAA advisory</span>',taf=x.raw_taf?`<details class="aviation-raw"><summary>Raw TAF</summary><pre>${esc(x.raw_taf)}</pre></details>`:'';return `<details class="item metar-item aviation-card"><summary><div class="aviation-card-top"><div class="aviation-status-row"><span class="badge ${cls}">${esc(f)}</span>${advisoryBadge}</div><span class="observation-age">${esc(observationAge(x.obs_time))}</span></div><span class="airport-heading"><span class="airport-icon" aria-hidden="true">✈</span><span><strong class="station-code">${esc(displayCode)}</strong><span class="airport-name">${esc(name)}</span></span></span><small class="aviation-time-stack"><span>${zuluTime(x.obs_time)}</span><span>${esc(easternAviationTime(x.obs_time))}</span></small></summary><div class="aviation-detail"><div class="aviation-metrics"><span><b>Temperature</b>${fahrenheit(x.temp_c)}</span><span><b>Dew point</b>${fahrenheit(x.dewpoint_c)}</span><span><b>Humidity</b>${rh==null?'—':rh+'%'}</span><span><b>Wind</b>${esc(windText(x))}</span><span><b>Visibility</b>${esc(x.visibility_statute_mi??'—')} mi</span><span><b>Altimeter</b>${x.altim_in_hg==null?'—':Number(x.altim_in_hg).toFixed(2)+' inHg'}</span><span><b>Elevation</b>${x.elevation_ft==null?'—':fmt(Math.round(Number(x.elevation_ft)))+' ft'}</span><span><b>Airport</b>${esc(x.airport_city||'—')}${x.airport_state?`, ${esc(x.airport_state)}`:''}</span></div><details class="aviation-raw"><summary>Raw METAR</summary><pre>${esc(x.raw_observation||'Not available')}</pre></details>${taf}</div></details>`}).join('')||'<div class="empty">No METAR observations match the filter.</div>'}
async function metar(){
 const payload=await api('metar.php');
 // Support both the normal endpoint shape (array) and the earlier nested
 // {data:[...],meta:{...}} shape so cached or partially deployed files do
 // not prevent airport rendering.
 metarData=Array.isArray(payload)?payload:(Array.isArray(payload?.data)?payload.data:[]);
 renderMetar();
 renderOperationalOverlays();
}
function alertTimeRange(x){const start=x.effective||x.sent,end=x.display_expires||x.ends||x.expires; if(start&&end)return `${time(start)} – ${time(end)}`; if(start)return `Effective ${time(start)}`; if(end)return `Expires ${time(end)}`; return 'Time not provided'}
function renderAlerts(){
 const q=$('#alertFilter').value.toLowerCase(),sev=$('#severityFilter').value;
 const rows=alertData.filter(x=>((x.event||'')+' '+(x.headline||'')+' '+(x.area||'')+' '+(x.regions||[]).join(' ')+' '+(x.description||'')+' '+(x.instruction||'')).toLowerCase().includes(q)&&(sev==='ALL'||String(x.severity||'').toLowerCase()===sev.toLowerCase()));
 $('#alertList').innerHTML=rows.map(x=>{
  const regions=Array.isArray(x.regions)?x.regions:((x.area||'').split(';').map(v=>v.trim()).filter(Boolean));
  const regionCount=Number(x.region_count||regions.length||0);
  const regionBadge=regionCount>1?`<span class="alert-region-count">${regionCount} affected regions</span>`:'';
  const regionList=regions.length?`<section class="alert-section"><h4>Affected ${regionCount===1?'area':'regions'}</h4><ul class="alert-region-list">${regions.map(r=>`<li>${esc(r)}</li>`).join('')}</ul></section>`:'';
  const body=x.description?`<section class="alert-section"><h4>Details</h4><p class="alert-text">${esc(x.description)}</p></section>`:'';
  const instruction=x.instruction?`<section class="alert-section instruction"><h4>Safety instructions</h4><p class="alert-text">${esc(x.instruction)}</p></section>`:'';
  const urls=Array.isArray(x.source_urls)?x.source_urls.filter(Boolean):(x.source_url?[x.source_url]:[]);
  const sources=urls.length?`<div class="alert-sources">${urls.map((u,i)=>`<a class="alert-source" href="${esc(u)}" target="_blank" rel="noopener noreferrer">View official NWS alert${urls.length>1?' '+(i+1):''} ↗</a>`).join('')}</div>`:'';
  const meta=[x.urgency&&`Urgency: ${esc(x.urgency)}`,x.certainty&&`Certainty: ${esc(x.certainty)}`,x.status&&`Status: ${esc(x.status)}`,x.record_count>1&&`Database segments: ${fmt(x.record_count)}`].filter(Boolean).map(v=>`<span>${v}</span>`).join('');
  const content=regionList||body||instruction||sources?`${regionList}${body}${instruction}<div class="alert-meta">${meta}</div>${sources}`:'<p class="empty-inline">No additional alert text was stored in the database.</p>';
  const severity=x.severity&&String(x.severity).toLowerCase()!=='unknown'?x.severity:'Alert';
  return `<details class="item alert-item"><summary><span class="badge ${/extreme|severe/i.test(severity)?'danger':'warn'}">${esc(severity)}</span><strong>${esc(x.event||x.headline||'Weather Alert')} ${regionBadge}</strong><small>${esc(x.headline||x.area||'')}<br>${alertTimeRange(x)}</small></summary><div class="alert-detail">${content}</div></details>`
 }).join('')||'<div class="empty">No current or future alerts match the filter.</div>'
}
async function alerts(){const payload=await api('alerts.php');alertData=Array.isArray(payload)?payload:(payload.groups||[]);renderAlerts()}
function faaUtcDate(v){return utcDate(v)}
function faaZuluTime(v){return zuluTime(v)}
function faaLocalTime(v){return easternAviationTime(v)}
function faaDualTime(v){const z=faaZuluTime(v);return z==='—'?'—':`${z} (${faaLocalTime(v)})`}
function faaTiming(x){const now=Date.now(),start=faaUtcDate(x.ground_stop_start_utc||x.faa_start_time),end=faaUtcDate(x.ground_stop_end_utc||x.faa_end_time),upcoming=start&&start.getTime()>now;return{start,end,upcoming}}
function durationText(ms){if(!Number.isFinite(ms))return 'Current in latest FAA feed';if(ms<=0)return 'Ending now';const mins=Math.ceil(ms/60000);if(mins<60)return `${mins} min remaining`;const hours=Math.floor(mins/60),rem=mins%60;if(hours<24)return `${hours}h${rem?` ${rem}m`:''} remaining`;const days=Math.floor(hours/24),rh=hours%24;return `${days}d${rh?` ${rh}h`:''} remaining`}
function updateFaaCountdowns(){const now=Date.now();$$('[data-faa-countdown]').forEach(el=>{const start=faaUtcDate(el.dataset.start),end=faaUtcDate(el.dataset.end);if(start&&start.getTime()>now){const ms=start.getTime()-now,mins=Math.ceil(ms/60000),hours=Math.floor(mins/60),rem=mins%60;el.textContent=`Starts in ${hours?hours+'h ':''}${rem}m`;return}el.textContent=end?durationText(end.getTime()-now):'Current in latest FAA feed'})}
function faaSeverity(x){const text=`${x.event_type||''} ${x.reason||''} ${x.impacting_condition||''}`.toLowerCase();if(/ground stop|closure|closed|tfr|emergency/.test(text))return{label:'High',className:'high'};if(/ground delay|delay program|thunder|snow|ice|wind|weather/.test(text))return{label:'Moderate',className:'moderate'};return{label:'Information',className:'info'}}
function faaStationCode(code){code=String(code||'').toUpperCase();return code.length===3?'K'+code:code}
function faaDelayValue(value){return String(value??'').trim()}
function faaHasLegacyDelay(x){return Boolean(faaDelayValue(x.avg_delay)||faaDelayValue(x.max_delay))}
function faaHasDetailedDelay(x){return ['previous_total_delay','previous_max_delay','previous_avg_delay','new_total_delay','new_max_delay','new_avg_delay'].some(k=>x[k]!==null&&x[k]!==undefined&&x[k]!=='')}
function faaDelayCardHtml(x){if(faaHasDetailedDelay(x)){return `<div class="faa-delay-comparison"><div><b>Previous delays</b><span>Total ${esc(x.previous_total_delay??'—')}</span><span>Max ${esc(x.previous_max_delay??'—')}</span><span>Avg ${esc(x.previous_avg_delay??'—')}</span></div><div class="current"><b>New delays</b><span>Total ${esc(x.new_total_delay??'—')}</span><span>Max ${esc(x.new_max_delay??'—')}</span><span>Avg ${esc(x.new_avg_delay??'—')}</span></div></div>`}if(!faaHasLegacyDelay(x))return '';return `<div class="faa-delay-grid"><span><b>Average delay</b>${esc(faaDelayValue(x.avg_delay)||'Not reported')}</span><span><b>Maximum delay</b>${esc(faaDelayValue(x.max_delay)||'Not reported')}</span></div>`}
function faaDelayModalHtml(x){if(faaHasDetailedDelay(x))return `<section class="faa-modal-section"><h4>Delay statistics</h4><div class="faa-delay-table"><div><b>Period</b><b>Total</b><b>Maximum</b><b>Average</b></div><div><span>Previous</span><span>${esc(x.previous_total_delay??'—')}</span><span>${esc(x.previous_max_delay??'—')}</span><span>${esc(x.previous_avg_delay??'—')}</span></div><div class="current"><span>New</span><span>${esc(x.new_total_delay??'—')}</span><span>${esc(x.new_max_delay??'—')}</span><span>${esc(x.new_avg_delay??'—')}</span></div></div></section>`;if(!faaHasLegacyDelay(x))return '';return `<div><dt>Delay information</dt><dd>Average: ${esc(faaDelayValue(x.avg_delay)||'Not reported')} · Maximum: ${esc(faaDelayValue(x.max_delay)||'Not reported')}</dd></div>`}
function faaFacilities(x){return String(x.dep_facilities_included||'').replace(/^\([^)]*\)\s*/,'').split(/\s+/).filter(Boolean)}
function faaPeriodText(x){const start=x.ground_stop_start_utc||x.faa_start_time,end=x.ground_stop_end_utc||x.faa_end_time;if(start&&end)return `${faaZuluTime(start)} – ${faaZuluTime(end)}`;if(start)return faaZuluTime(start);if(end)return `Until ${faaZuluTime(end)}`;const raw=String(x.ground_stop_period_raw||'').trim();return /(?:Z|UTC|GMT)\b/i.test(raw)&&!/\b(?:EDT|EST)\b/i.test(raw)?raw:'Not supplied'}
function faaLocalPeriodText(x){const start=x.ground_stop_start_utc||x.faa_start_time,end=x.ground_stop_end_utc||x.faa_end_time;if(start&&end)return `${faaLocalTime(start)} – ${faaLocalTime(end)}`;if(start)return faaLocalTime(start);return end?`Until ${faaLocalTime(end)}`:'Not supplied'}
function activeFaaAreaData(){return faaArea==='history'?faaHistoryData:faaCurrentData}
function populateFaaAirportFilter(){const el=$('#faaAirportFilter');if(!el)return;const current=el.value||'ALL',codes=[...new Set([...faaCurrentData,...faaHistoryData].map(x=>String(x.airport_code||'').toUpperCase()).filter(Boolean))].sort();el.innerHTML='<option value="ALL">All airports</option>'+codes.map(c=>`<option value="${esc(c)}">${esc(c)} — ${esc(airportName(faaStationCode(c)))}</option>`).join('');el.value=codes.includes(current)?current:'ALL'}
function setFaaArea(area){faaArea=area==='history'?'history':'current';faaData=activeFaaAreaData();$$('[data-faa-area]').forEach(b=>b.classList.toggle('active',b.dataset.faaArea===faaArea));const status=$('#faaStatusFilter'),range=$('#faaHistoryRange');if(status){status.hidden=faaArea==='history';status.innerHTML='<option value="ALL">All current statuses</option><option value="ACTIVE">Active</option><option value="UPCOMING">Upcoming</option>';status.value='ALL'}if(range)range.hidden=faaArea!=='history';renderFaa()}
function filteredFaa(){const q=($('#faaFilter')?.value||'').trim().toLowerCase(),airport=$('#faaAirportFilter')?.value||'ALL',status=$('#faaStatusFilter')?.value||'ALL';return activeFaaAreaData().map((x,index)=>({...x,__index:index})).filter(x=>{const timing=faaTiming(x),state=timing.upcoming?'UPCOMING':'ACTIVE',hay=`${x.airport_code||''} ${airportName(faaStationCode(x.airport_code))} ${x.event_type||''} ${x.reason||''} ${x.impacting_condition||''} ${x.probability_extension||''} ${x.dep_facilities_included||''} ${x.faa_comments||''} ${x.raw_advisory||''}`.toLowerCase();return(!q||hay.includes(q))&&(airport==='ALL'||String(x.airport_code||'').toUpperCase()===airport)&&(faaArea==='history'||status==='ALL'||state===status)})}
function faaHistoryStatus(x){return Number(x.observed_active)===1?'Observed active':'Cleared snapshot'}
function renderFaa(){faaData=activeFaaAreaData();const d=filteredFaa(),count=$('#faaPanelCount');if(count)count.textContent=faaArea==='history'?`${d.length} shown · ${faaHistoryData.length} historical records · times in Zulu`:`${d.length} shown · ${faaCurrentData.length} currently active · times in Zulu`;$('#faaList').innerHTML=d.map(x=>{const timing=faaTiming(x),isHistory=faaArea==='history',status=isHistory?faaHistoryStatus(x):(timing.upcoming?'Upcoming':'Active'),statusClass=isHistory?(Number(x.observed_active)===1?'historical-active':'cleared'):(timing.upcoming?'upcoming':'active'),severity=faaSeverity(x),code=String(x.airport_code||'—').toUpperCase(),station=faaStationCode(code),name=airportName(station),startData=esc(x.ground_stop_start_utc||x.faa_start_time||''),endData=esc(x.ground_stop_end_utc||x.faa_end_time||''),stamp=isHistory?`<span class="faa-history-time">Recorded ${time(x.received_at)}</span>`:`<span class="faa-countdown" data-faa-countdown data-start="${startData}" data-end="${endData}"></span>`,condition=x.impacting_condition||x.reason||'No reason supplied by the FAA feed.',extension=x.probability_extension?`<span class="faa-extension ${String(x.probability_extension).toLowerCase()}">Extension: ${esc(x.probability_extension)}</span>`:'';return `<article class="item faa-card ${statusClass} severity-${severity.className}" tabindex="0" data-faa-index="${x.__index}"><div class="faa-card-top"><div><span class="faa-status ${statusClass}">${status}</span><span class="faa-severity ${severity.className}">${severity.label}</span>${extension}</div>${stamp}</div><strong class="faa-title"><span>${esc(code)}</span> ${esc(x.event_type||'FAA Advisory')}</strong><small class="faa-airport-name">${esc(name)}</small><p class="faa-reason">${esc(condition)}</p><div class="faa-period"><b>FAA period (Zulu)</b><span>${esc(faaPeriodText(x))}<small class="aviation-local-time">Local: ${esc(faaLocalPeriodText(x))}</small></span></div>${faaDelayCardHtml(x)}<div class="faa-card-actions"><button type="button" data-faa-details="${x.__index}">View full advisory</button><button type="button" data-faa-zoom="${x.__index}">Zoom to airport</button></div></article>`}).join('')||`<div class="empty">No ${faaArea==='history'?'historical':'current'} FAA advisories match the selected filters.</div>`;updateFaaCountdowns();renderMetar()}
function faaModalHtml(x){const timing=faaTiming(x),severity=faaSeverity(x),code=String(x.airport_code||'—').toUpperCase(),station=faaStationCode(code),isHistory=x.record_area==='history',status=isHistory?faaHistoryStatus(x):(timing.upcoming?'Upcoming':'Active'),statusClass=isHistory?(Number(x.observed_active)===1?'historical-active':'cleared'):(timing.upcoming?'upcoming':'active'),facilities=faaFacilities(x),comments=x.faa_comments||'',condition=x.impacting_condition||x.reason||'No reason supplied';return `<div class="faa-modal-summary"><div><span class="faa-status ${statusClass}">${status}</span><span class="faa-severity ${severity.className}">${severity.label}</span>${x.probability_extension?`<span class="faa-extension ${String(x.probability_extension).toLowerCase()}">Extension: ${esc(x.probability_extension)}</span>`:''}</div><h3>${esc(code)} — ${esc(x.event_type||'FAA Advisory')}</h3><p>${esc(airportName(station))}</p></div><dl class="faa-detail-grid"><div><dt>Area</dt><dd>${isHistory?'Historical advisory log':'Current FAA status'}</dd></div><div><dt>Impacting condition</dt><dd>${esc(condition)}</dd></div><div class="wide"><dt>Ground stop / advisory period</dt><dd>${esc(faaPeriodText(x))}</dd></div><div><dt>Start (Zulu / Eastern)</dt><dd>${esc(faaDualTime(x.ground_stop_start_utc||x.faa_start_time))}</dd></div><div><dt>End (Zulu / Eastern)</dt><dd>${esc(faaDualTime(x.ground_stop_end_utc||x.faa_end_time))}</dd></div><div><dt>${isHistory?'Recorded locally':'Last seen locally'}</dt><dd>${time(x.received_at||x.last_seen_at)}</dd></div><div><dt>Airport identifier</dt><dd>${esc(code)} / ${esc(station)}</dd></div></dl>${faaDelayModalHtml(x)}${facilities.length?`<section class="faa-modal-section"><h4>Departure facilities included</h4><div class="faa-facilities">${facilities.map(v=>`<span>${esc(v)}</span>`).join('')}</div></section>`:''}${comments?`<section class="faa-modal-section faa-comments"><h4>Operational comments</h4><p>${esc(comments)}</p></section>`:''}${x.raw_advisory?`<details class="faa-raw"><summary>Raw FAA advisory</summary><pre>${esc(x.raw_advisory)}</pre></details>`:''}<p class="faa-modal-note">FAA operational periods are displayed in UTC/Zulu. Local ingestion and observation timestamps remain Eastern. Confirm operational decisions through official FAA channels.</p>`}
function openFaaAdvisory(index){const x=activeFaaAreaData()[Number(index)],modal=$('#faaModal');if(!x||!modal)return;modal.dataset.faaIndex=String(index);modal.dataset.faaArea=faaArea;$('#faaModalTitle').textContent=`${String(x.airport_code||'FAA').toUpperCase()} ${x.event_type||'Advisory'}`;$('#faaModalBody').innerHTML=faaModalHtml(x);modal.hidden=false;modal.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');$('#faaModalClose')?.focus()}
window.openFaaAdvisory=openFaaAdvisory;
function openFaaCurrentAdvisory(index){const prior=faaArea;faaArea='current';openFaaAdvisory(index);faaArea=prior;const modal=$('#faaModal');if(modal)modal.dataset.faaArea='current'}
window.openFaaCurrentAdvisory=openFaaCurrentAdvisory;
function closeFaaModal(){const modal=$('#faaModal');if(!modal)return;modal.hidden=true;modal.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open')}
function zoomToFaaAirport(index){const area=$('#faaModal')?.dataset.faaArea||faaArea,x=(area==='history'?faaHistoryData:faaCurrentData)[Number(index)];if(!x)return;const station=faaStationCode(x.airport_code),c=airportCoordinates(station,airportRow(station));if(!c){toast(`Coordinates are unavailable for ${x.airport_code}.`,'warning');return}map.setView(c,11,{animate:true});$('#layerFaa').checked=true;renderOperationalOverlays();setTimeout(()=>{faaMapLayer.eachLayer(layer=>{const ll=layer.getLatLng?.();if(ll&&Math.abs(ll.lat-c[0])<.01&&Math.abs(ll.lng-c[1])<.01)layer.openPopup()})},350);closeFaaModal()}
async function faa(){const days=$('#faaHistoryRange')?.value||30,payload=await api(`faa.php?history_days=${encodeURIComponent(days)}`);faaCurrentData=Array.isArray(payload)?payload:(payload.current||[]);faaHistoryData=Array.isArray(payload)?[]:(payload.history||[]);faaData=activeFaaAreaData();populateFaaAirportFilter();renderFaa();renderOperationalOverlays()}

function aqi(pm){pm=Number(pm||0);if(pm<=12)return['Good','#22c55e'];if(pm<=35.4)return['Moderate','#eab308'];if(pm<=55.4)return['USG','#f97316'];if(pm<=150.4)return['Unhealthy','#ef4444'];if(pm<=250.4)return['Very Unhealthy','#8b5cf6'];return['Hazardous','#7f1d1d']}
async function air(){airData=await api('air.php');renderOperationalOverlays(); const d=airData; airLayer.clearLayers(); let total=0,valid=0; d.forEach(x=>{if(x.latitude&&x.longitude){const [label,c]=aqi(x.pm25_atm); L.circleMarker([x.latitude,x.longitude],{radius:8,color:c,fillColor:c,fillOpacity:.8}).bindPopup(`<b>${esc(x.sensor_name||x.sensor_index)}</b><br>PM2.5: ${esc(x.pm25_atm)}<br>${label}`).addTo(airLayer); total+=Number(x.pm25_atm||0);valid++}}); $('#airSummary').innerHTML=`<span>Sensors: <b>${valid}</b></span><span>Average PM2.5: <b>${valid?(total/valid).toFixed(1):'—'}</b></span>`}
function renderNews(){
 const q=$('#newsFilter').value.toLowerCase(),department=$('#newsDepartment').value;
 const rows=newsData.filter(x=>((x.title||'')+' '+(x.department||'')+' '+(x.article_text||'')).toLowerCase().includes(q)&&(department==='ALL'||(x.department||x.source||'Anne Arundel County')===department));
 $('#newsCount').textContent=`${rows.length} of ${newsData.length} articles`;
 $('#newsList').innerHTML=rows.map(x=>{
  const dept=x.department||x.source||'Anne Arundel County';
  const published=x.published_date?dateOnly(x.published_date):(x.list_date||'Date not provided');
  const article=x.article_text?`<p class="news-text">${esc(x.article_text)}</p>`:'<p class="empty-inline">No article text was stored in the database.</p>';
  const link=x.article_url?`<a class="news-source" href="${esc(x.article_url)}" target="_blank" rel="noopener noreferrer">Read on aacounty.org ↗</a>`:'';
  return `<details class="item news-item searchable"><summary><strong>${esc(x.title)}</strong><small>${esc(dept)} · ${esc(published)}</small></summary><div class="news-detail">${article}<div class="news-meta"><span>First seen: ${time(x.first_seen)}</span><span>Last seen: ${time(x.last_seen)}</span></div>${link}</div></details>`
 }).join('')||'<div class="empty">No county news matches the filters.</div>'
}
const riverCategoryName=v=>{const c=String(v||'NOT DEFINED').replaceAll('_',' ').trim().toUpperCase();return c||'NOT DEFINED'};
const riverCategoryClass=c=>{c=riverCategoryName(c);if(c==='MAJOR'||c==='MODERATE')return 'major';if(c==='MINOR'||c==='ACTION')return 'minor';if(c==='NO FLOODING')return 'normal';return 'unknown'};
const riverValue=(v,unit)=>v===null||v===undefined||Number(v)===-999?'—':`${Number(v).toFixed(2)} ${unit}`;
const riverTime=v=>{const d=utcDate(v);return d&&!Number.isNaN(d.getTime())?new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit',timeZoneName:'short'}).format(d):'—'};
const riverTrend=x=>{const t=String(x.trend||'').trim().toUpperCase();if(t)return t;const h=(x.history||[]).filter(r=>String(r.record_type||'').toUpperCase()==='OBSERVED'&&r.stage_value!==null&&r.stage_value!==undefined);if(h.length<2)return 'UNKNOWN';const a=Number(h[0].stage_value),b=Number(h[1].stage_value),delta=a-b;return Math.abs(delta)<0.02?'STEADY':delta>0?'RISING':'FALLING'};
const riverTrendClass=t=>String(t).toLowerCase();
const riverHistoryRows=x=>(x.history||[]).slice(0,12).map(r=>`<tr><td>${esc(String(r.record_type||'').toUpperCase())}</td><td>${riverTime(r.valid_time||r.observed_at||r.forecast_at)}</td><td>${riverValue(r.stage_value??r.forecast_stage,'ft')}</td><td>${riverValue(r.flow_value??r.forecast_flow,'kcfs')}</td></tr>`).join('')||'<tr><td colspan="4">No recent history is available.</td></tr>';
function renderRivers(){
 const q=($('#riverFilter')?.value||'').toLowerCase(),filter=$('#riverCategory')?.value||'ALL';
 const rows=riverData.filter(x=>{const c=riverCategoryName(x.flood_category),matchCategory=filter==='ALL'||(filter==='OTHER'?!['MAJOR','MODERATE','MINOR','ACTION','NO FLOODING'].includes(c):c===filter);return matchCategory&&`${x.gauge_id} ${x.station_name} ${x.gauge_name} ${x.waterbody_name} ${x.county_name} ${x.wfo}`.toLowerCase().includes(q)});
 if($('#riverCount'))$('#riverCount').textContent=`${fmt(rows.length)} of ${fmt(riverData.length)} Maryland gauges · latest poll ${riverTime(riverSummary?.latest_poll)}`;
 $('#riverList').innerHTML=rows.map(x=>{const category=riverCategoryName(x.flood_category),cls=riverCategoryClass(category),trend=riverTrend(x);return `<details class="item river-card"><summary class="river-card-head"><div><strong>${esc(x.station_name||x.gauge_name||x.gauge_id)}</strong><small>${esc(x.waterbody_name||'River name unavailable')} · ${esc(x.gauge_id)}${x.county_name?` · ${esc(x.county_name)}`:''}${x.wfo?` · WFO ${esc(x.wfo)}`:''}</small></div><div class="river-card-badges"><span class="river-trend ${riverTrendClass(trend)}">${esc(trend)}</span><span class="river-status ${cls}">${esc(category)}</span></div></summary><div class="river-detail"><div class="river-metrics"><span><b>${riverValue(x.observed_stage,'ft')}</b><small>Current stage</small></span><span><b>${riverValue(x.observed_flow,'kcfs')}</b><small>Current flow</small></span><span><b>${riverValue(x.forecast_stage,'ft')}</b><small>Forecast crest</small></span></div><div class="river-thresholds"><span>Action ${riverValue(x.action_stage,'ft')}</span><span>Minor ${riverValue(x.minor_stage,'ft')}</span><span>Moderate ${riverValue(x.moderate_stage,'ft')}</span><span>Major ${riverValue(x.major_stage,'ft')}</span></div><div class="river-times"><span><b>Last observation</b>${riverTime(x.observed_time)}</span><span><b>Forecast valid</b>${riverTime(x.forecast_time)}</span><span><b>Database poll</b>${riverTime(x.source_polled_at||x.last_seen_at)}</span></div><div class="river-history"><h4>Recent observation and forecast history</h4><div class="table-scroll"><table><thead><tr><th>Type</th><th>Valid time</th><th>Stage</th><th>Flow</th></tr></thead><tbody>${riverHistoryRows(x)}</tbody></table></div></div></div></details>`}).join('')||'<div class="empty">No Maryland river gauges match the selected filters.</div>';
}
async function rivers(){const payload=await api('rivers.php');riverData=payload.gauges||[];riverSummary=payload.summary||{};renderRivers();renderOperationalOverlays()}
const roadCategoryName=v=>String(v||'OTHER').trim().toUpperCase()||'OTHER';
const roadCategoryClass=v=>{const c=roadCategoryName(v);return ['INCIDENT','WEATHER','CONSTRUCTION','EVENT'].includes(c)?c.toLowerCase():'other'};
const roadTime=v=>{const d=utcDate(v);return d&&!Number.isNaN(d.getTime())?new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit',timeZoneName:'short'}).format(d):'—'};
const roadLocation=x=>{const crosses=[x.cross_street_1,x.cross_street_2].filter(Boolean).join(' and ');return [crosses?`Near ${crosses}`:'',x.jurisdiction,x.zipcode?`ZIP ${x.zipcode}`:''].filter(Boolean).join(' · ')||'Maryland'};
const roadPeriod=x=>{const start=roadTime(x.closure_start_utc),end=roadTime(x.closure_end_utc);if(start==='—'&&end==='—')return 'Closure period unavailable';if(end==='—')return `Started ${start}`;if(start==='—')return `Until ${end}`;return `${start} through ${end}`};
const roadFlags=x=>[['Construction',x.construction_flag],['Accident',x.accident_flag],['High water',x.water_flag],['Weather',x.weather_flag],['Debris',x.debris_flag],['Fire',x.fire_flag],['Hazmat',x.hazmat_flag],['Ice',x.ice_flag],['Snow',x.snow_flag],['Trees',x.trees_flag],['Wires',x.wire_flag],['Special event',x.special_flag],['Parade',x.parade_flag],['Blocked',x.block_flag]].filter(([,v])=>Number(v)===1).map(([k])=>k);
function renderRoads(){
 const q=($('#roadFilter')?.value||'').toLowerCase(),filter=$('#roadCategory')?.value||'ALL';
 const rows=roadData.filter(x=>{const c=roadCategoryName(x.dashboard_category);return (filter==='ALL'||c===filter)&&`${x.road_name} ${x.closure_type} ${x.closure_summary} ${x.comments} ${x.jurisdiction} ${x.zipcode} ${x.cross_street_1} ${x.cross_street_2} ${x.direction} ${x.lanes}`.toLowerCase().includes(q)});
 if($('#roadCount'))$('#roadCount').textContent=`${fmt(rows.length)} of ${fmt(roadData.length)} active Maryland closures · latest poll ${roadTime(roadSummary?.latest_poll)}`;
 $('#roadList').innerHTML=rows.map(x=>{const category=roadCategoryName(x.dashboard_category),cls=roadCategoryClass(category),flags=roadFlags(x),lat=Number(x.latitude),lon=Number(x.longitude),mapButton=Number.isFinite(lat)&&Number.isFinite(lon)?`<button type="button" class="road-map-focus" data-road-lat="${lat}" data-road-lon="${lon}" data-road-name="${esc(x.road_name||'Road closure')}">Show on street map</button>`:'';return `<details class="item road-card"><summary class="road-card-head"><div><strong>${esc(x.road_name||'Unnamed road')}</strong><small>${esc(roadLocation(x))}</small></div><span class="road-status ${cls}">${esc(category)}</span></summary><div class="road-detail"><p class="road-summary">${esc(x.closure_summary||x.type_summary||x.closure_type||'Active road closure')}</p>${x.comments?`<p>${esc(x.comments)}</p>`:''}<div class="road-metrics"><span><b>${esc(x.direction||'—')}</b><small>Direction</small></span><span><b>${esc(x.lanes||'—')}</b><small>Lanes</small></span><span><b>${esc(x.current_status||'ACTIVE')}</b><small>Status</small></span></div>${flags.length?`<div class="road-flags">${flags.map(f=>`<span>${esc(f)}</span>`).join('')}</div>`:''}<div class="road-times"><span><b>Closure period</b>${esc(roadPeriod(x))}</span><span><b>Last source edit</b>${roadTime(x.source_edited_utc)}</span><span><b>Database poll</b>${roadTime(x.source_polled_at||x.last_seen_at)}</span></div>${mapButton}</div></details>`}).join('')||'<div class="empty">No active road closures match the selected filters.</div>';
 $$('.road-map-focus').forEach(btn=>btn.addEventListener('click',()=>{const lat=Number(btn.dataset.roadLat),lon=Number(btn.dataset.roadLon);if(!Number.isFinite(lat)||!Number.isFinite(lon))return;map.setView([lat,lon],17,{animate:true});setTimeout(()=>{let nearest=null,best=Infinity;roadMapLayer.eachLayer(layer=>{const p=layer.getLatLng?.();if(!p)return;const d=Math.abs(p.lat-lat)+Math.abs(p.lng-lon);if(d<best){best=d;nearest=layer}});nearest?.openPopup()},350);toast(`Zoomed to ${btn.dataset.roadName}.`)}));
}
async function roads(){const payload=await api('road_closures.php');roadData=payload.closures||[];roadSummary=payload.summary||{};renderRoads();renderOperationalOverlays()}


async function news(){
 newsData=await api('news.php');
 const departments=[...new Set(newsData.map(x=>x.department||x.source||'Anne Arundel County'))].sort();
 const current=$('#newsDepartment').value;
 $('#newsDepartment').innerHTML='<option value="ALL">All departments</option>'+departments.map(x=>`<option>${esc(x)}</option>`).join('');
 if(departments.includes(current))$('#newsDepartment').value=current;
 renderNews();
 notifyNewItems();
}

async function refresh(){
 const b=$('#refreshBtn');
 b.disabled=true;b.textContent='Refreshing…';
 const status=$('#systemStatus');
 status.textContent='Updating data';status.classList.remove('status-error');status.removeAttribute('title');
 const jobs=[
  {name:'Overview / KPIs',run:overview()},
  {name:'Power outages',run:outages()},
  {name:'Outage history',run:loadOutageHistory()},
  {name:'Gas prices',run:gas()},
  {name:'Airport METAR',run:metar()},
  {name:'NWS watches and warnings',run:alerts()},
  {name:'FAA advisories',run:faa()},
  {name:'ZIP-code outages',run:zipOutages()},
  {name:'PurpleAir air quality',run:air()},
  {name:'Maryland NWPS river gauges',run:rivers()},
  {name:'Maryland road closures',run:roads()},
  {name:'Anne Arundel County news',run:news()}
 ];
 const results=await Promise.allSettled(jobs.map(j=>j.run));
 const failures=results.map((r,i)=>({result:r,name:jobs[i].name})).filter(x=>x.result.status==='rejected');
 $('#lastUpdated').textContent='Updated '+new Date().toLocaleTimeString();
 if(failures.length){
  const names=failures.map(x=>x.name);
  const details=failures.map(x=>`${x.name}: ${x.result.reason?.message||'Request failed'}`);
  status.textContent=`Unavailable: ${names.join(', ')}`;
  status.title=details.join('\n');
  status.classList.add('status-error');
  console.error('Dashboard data-source failures',failures);
 }else{
  status.textContent='All data services operational';
 }
 b.disabled=false;b.textContent='Refresh now';renderOperationalOverlays();applyGlobalSearch()
}
function resetTimer(){clearInterval(refreshTimer); if($('#autoRefresh').checked)refreshTimer=setInterval(refresh,Number($('#refreshInterval').value)*1000)}
function applyGlobalSearch(){const q=$('#globalSearch').value.toLowerCase(); $$('.panel .item,.panel tbody tr').forEach(el=>el.classList.toggle('global-hidden',q&&!el.textContent.toLowerCase().includes(q)))}


function toast(message,type='info'){
 const el=document.createElement('div');el.className=`toast ${type}`;el.textContent=message;$('#toastRegion').appendChild(el);setTimeout(()=>el.classList.add('show'),10);setTimeout(()=>{el.classList.remove('show');setTimeout(()=>el.remove(),250)},6000)
}
function notifyNewItems(){
 const newestNews=newsData[0]?.url_hash||null, newestAlert=alertData[0]?.group_id||alertData[0]?.alert_id||alertData[0]?.id||null;
 const oldNews=localStorage.getItem('eocNewestNews'),oldAlert=localStorage.getItem('eocNewestAlert');
 if(oldNews&&newestNews&&oldNews!==newestNews){toast(`New Anne Arundel County news: ${newsData[0].title}`,'info');playAlertTone()}
 if(oldAlert&&newestAlert&&oldAlert!==newestAlert){toast(`New weather alert: ${alertData[0].event||alertData[0].headline}`,'warning');playAlertTone()}
 if(newestNews)localStorage.setItem('eocNewestNews',newestNews);if(newestAlert)localStorage.setItem('eocNewestAlert',newestAlert)
}
function savePreferences(){
 const order=$$('#dashboardGrid>.panel').map(p=>p.id); const collapsed=$$('#dashboardGrid>.panel.collapsed').map(p=>p.id);
 localStorage.setItem('eocLayout',JSON.stringify({order,collapsed,theme:document.body.dataset.theme||'dark',basemap:activeBasemap,auto:$('#autoRefresh').checked,interval:$('#refreshInterval').value}))
}
function restorePreferences(){
 try{const p=JSON.parse(localStorage.getItem('eocLayout')||'{}'),grid=$('#dashboardGrid');(p.order||[]).forEach(id=>{const el=$('#'+id);if(el)grid.appendChild(el)});(p.collapsed||[]).forEach(id=>{const el=$('#'+id);if(el){el.classList.add('collapsed');const b=el.querySelector('.collapse');if(b)b.textContent='+'}});if(p.theme==='light')setTheme('light');if(typeof p.auto==='boolean')$('#autoRefresh').checked=p.auto;if(p.interval)$('#refreshInterval').value=p.interval;if(p.basemap&&['streets','satellite','topo','none'].includes(p.basemap)){const select=$('#basemapSelect');if(select)select.value=p.basemap;setBasemap(p.basemap)}}catch(e){console.warn('Could not restore dashboard preferences',e)}
}
function setTheme(theme){document.body.dataset.theme=theme;$('#themeBtn').textContent=theme==='light'?'Dark mode':'Light mode';savePreferences(); if(gasData)renderGasChart();if(outageHistoryChart)loadOutageHistory().catch(console.error)}
function exportJson(){
 const payload={exported_at:new Date().toISOString(),outages:outageData,gas:gasData,metar:metarData,alerts:alertData,faa:faaData,air_quality:airData,rivers:riverData,road_closures:roadData,anne_arundel_news:newsData};
 const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([JSON.stringify(payload,null,2)],{type:'application/json'}));a.download=`maryland-eoc-${new Date().toISOString().slice(0,19).replace(/[:T]/g,'-')}.json`;a.click();URL.revokeObjectURL(a.href)
}
function enablePanelDrag(){let dragged=null;$$('#dashboardGrid>.panel').forEach(p=>{p.addEventListener('dragstart',e=>{if(e.target.closest('input,select,button,a,details,table,#map,#airMap')){e.preventDefault();return}dragged=p;p.classList.add('dragging')});p.addEventListener('dragend',()=>{p.classList.remove('dragging');dragged=null;savePreferences()});p.addEventListener('dragover',e=>{e.preventDefault();if(!dragged||dragged===p)return;const r=p.getBoundingClientRect(),after=e.clientY>r.top+r.height/2;p.parentNode.insertBefore(dragged,after?p.nextSibling:p)})})}

$('#outageTime').onclick=()=>{snapshotCompact=!snapshotCompact;updateSnapshotDisplay()}; $('#outageTime').onkeydown=e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();snapshotCompact=!snapshotCompact;updateSnapshotDisplay()}};
$('#marylandHome').onclick=()=>{selectedCounty=null;$('#countyDetail').textContent='Select a county on the map or table.';renderOutageTable();showMaryland()};
window.addEventListener('resize',()=>{clearTimeout(window.__mdMapResize);window.__mdMapResize=setTimeout(()=>{map.invalidateSize();if(!selectedCounty)showMaryland()},180)});
$$('[data-faa-area]').forEach(b=>b.addEventListener('click',()=>setFaaArea(b.dataset.faaArea)));$('#faaHistoryRange')?.addEventListener('change',()=>faa().catch(console.error));$('#faaFilter')?.addEventListener('input',renderFaa);$('#faaAirportFilter')?.addEventListener('change',renderFaa);$('#faaStatusFilter')?.addEventListener('change',renderFaa);$('#faaViewAll')?.addEventListener('click',()=>{$('#faaFilter').value='';$('#faaAirportFilter').value='ALL';$('#faaStatusFilter').value='ALL';renderFaa();$('#faaList').scrollIntoView({behavior:'smooth',block:'nearest'})});$('#faaList')?.addEventListener('click',e=>{const details=e.target.closest('[data-faa-details]'),zoom=e.target.closest('[data-faa-zoom]');if(details){e.stopPropagation();openFaaAdvisory(details.dataset.faaDetails)}else if(zoom){e.stopPropagation();zoomToFaaAirport(zoom.dataset.faaZoom)}});$('#faaList')?.addEventListener('keydown',e=>{const card=e.target.closest('[data-faa-index]');if(card&&(e.key==='Enter'||e.key===' ')){e.preventDefault();openFaaAdvisory(card.dataset.faaIndex)}});$('#faaModalClose')?.addEventListener('click',closeFaaModal);$$('[data-close-faa-modal]').forEach(el=>el.addEventListener('click',closeFaaModal));$('#faaZoomAirport')?.addEventListener('click',()=>zoomToFaaAirport($('#faaModal')?.dataset.faaIndex));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!$('#faaModal')?.hidden)closeFaaModal()});
$('#gasKpi')?.addEventListener('click',openGasModal);$('#gasKpi')?.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();openGasModal()}});$('#gasModalClose')?.addEventListener('click',closeGasModal);$$('[data-close-gas-modal]').forEach(x=>x.addEventListener('click',closeGasModal));$('#gasHistoryRange')?.addEventListener('change',()=>loadGasHistory().catch(e=>{toast('Gas price history could not be loaded.','warning');console.error(e)}));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!$('#gasModal')?.hidden)closeGasModal()});
$('#outageKpi')?.addEventListener('click',openOutageModal);$('#outageKpi')?.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();openOutageModal()}});$('#outageModalClose')?.addEventListener('click',closeOutageModal);$$('[data-close-outage-modal]').forEach(x=>x.addEventListener('click',closeOutageModal));$('#statewideOutageRange')?.addEventListener('change',()=>loadStatewideOutageHistory().catch(e=>{toast('Statewide outage history could not be loaded.','warning');console.error(e)}));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!$('#outageModal')?.hidden)closeOutageModal()});
$('#basemapSelect').addEventListener('change',e=>setBasemap(e.target.value));
$('#mapFullscreen').addEventListener('click',async()=>{const stage=document.querySelector('.map-stage');try{if(!document.fullscreenElement)await stage.requestFullscreen();else await document.exitFullscreen();setTimeout(()=>map.invalidateSize(),250)}catch(e){toast('Fullscreen mode is not available in this browser.','warning')}});
document.addEventListener('fullscreenchange',()=>setTimeout(()=>map.invalidateSize(),250));
$('#refreshBtn').onclick=refresh; $('#autoRefresh').onchange=()=>{resetTimer();savePreferences()}; $('#refreshInterval').onchange=()=>{resetTimer();savePreferences()}; $('#countyFilter').oninput=renderOutageTable; $('#zipFilter').oninput=renderZipIntelligence; $('#zipIntelligenceFilter').oninput=renderZipIntelligence; $('#zipSort').onchange=renderZipIntelligence; $('#outageView').onchange=()=>setOutageView($('#outageView').value); $('#zipOpacity').oninput=()=>{zipLayerOpacity=Number($('#zipOpacity').value)/100;renderZipOutages()}; $('#zipHistoryClose').onclick=()=>{$('#zipHistoryPanel').hidden=true}; $('#zipHistoryRange').onchange=()=>{if(selectedZip)loadZipHistory(selectedZip)}; $('#clearCounty').onclick=()=>{selectedCounty=null;$('#countyDetail').textContent='Select a county on the map or table.';renderOutageTable();renderCountyMap()}; $('#outageMetric').onchange=()=>{updateMapLegend();renderCountyMap();renderZipOutages()}; $('#outageHistoryScope').onchange=()=>loadOutageHistory().catch(e=>{toast('Outage history could not be loaded.','warning');console.error(e)}); $('#outageHistoryRange').onchange=()=>loadOutageHistory().catch(e=>{toast('Outage history could not be loaded.','warning');console.error(e)}); $('#gasMetric').onchange=renderGasCardsAndChart; $('#airportFilter').oninput=renderMetar; $('#flightFilter').onchange=renderMetar; $('#alertFilter').oninput=renderAlerts; $('#severityFilter').onchange=renderAlerts; $('#newsFilter').oninput=renderNews; $('#newsDepartment').onchange=renderNews; $('#riverFilter').oninput=renderRivers; $('#riverCategory').onchange=renderRivers; $('#roadFilter').oninput=renderRoads; $('#roadCategory').onchange=renderRoads; $('#globalSearch').oninput=applyGlobalSearch;
$$('th[data-sort]').forEach(th=>th.onclick=()=>{if(sortKey===th.dataset.sort)sortDir*=-1;else{sortKey=th.dataset.sort;sortDir=sortKey==='area'?1:-1}renderOutageTable()});
$$('.collapse').forEach(b=>b.onclick=()=>{const panel=b.closest('.panel');panel.classList.toggle('collapsed');b.textContent=panel.classList.contains('collapsed')?'+':'−';savePreferences();setTimeout(()=>{map.invalidateSize();airMap.invalidateSize()},250)});
$$('.fullscreen').forEach(b=>b.onclick=()=>{const el=$('#'+b.dataset.target);el.classList.toggle('map-fullscreen');document.body.classList.toggle('no-scroll',el.classList.contains('map-fullscreen'));setTimeout(()=>{map.invalidateSize();airMap.invalidateSize()},100)});
$$('[data-jump]').forEach(k=>k.onclick=()=>$('#'+k.dataset.jump).scrollIntoView({behavior:'smooth',block:'start'}));
['layerOutages','layerZipOutages','layerAirports','layerFaa','layerAqi','layerRivers','layerRoads'].forEach(id=>$('#'+id)?.addEventListener('change',()=>{renderOperationalOverlays();if(id==='layerZipOutages')renderZipOutages()}));
$('#layoutMode').value=localStorage.getItem('eocLayoutMode')||'operations';$('#layoutMode').onchange=e=>applyLayoutMode(e.target.value);$('#soundAlerts').checked=localStorage.getItem('eocSoundAlerts')==='1';$('#soundAlerts').onchange=e=>localStorage.setItem('eocSoundAlerts',e.target.checked?'1':'0');
$('#themeBtn').onclick=()=>setTheme(document.body.dataset.theme==='light'?'dark':'light');$('#exportBtn').onclick=exportJson;$('#printBtn').onclick=()=>window.print();$('#resetLayoutBtn').onclick=()=>{localStorage.removeItem('eocLayout');location.reload()};restorePreferences();applyLayoutMode($('#layoutMode').value);enablePanelDrag();setOutageView(document.querySelector("#outageView").value);refresh();resetTimer();

/* Polished V3 header bridge */
(() => {
  const clock = document.getElementById('headerClock');
  const date = document.getElementById('headerDate');
  const headerStatus = document.getElementById('systemStatusHeader');
  const sourceStatus = document.getElementById('systemStatus');
  const tick = () => {
    const now = new Date();
    if (clock) clock.textContent = new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',hour:'numeric',minute:'2-digit',second:'2-digit',timeZoneName:'short'}).format(now);
    if (date) date.textContent = new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',weekday:'long',month:'long',day:'numeric',year:'numeric'}).format(now);
    if (headerStatus && sourceStatus) headerStatus.textContent = sourceStatus.textContent.includes('Unavailable') ? sourceStatus.textContent : 'All Systems Operational';
  };
  tick(); setInterval(tick,1000);
})();

/* Version 4.0: map-centered COP, correlation and historical playback */
let timelinePoints=[],timelineIndex=0,timelineTimer=null,isHistoricalMode=false,liveOutageData=[];
function buildIncidentSummary(){
 const totalOut=outageData.reduce((s,x)=>s+Number(x.outages||0),0);
 const totalCustomers=outageData.reduce((s,x)=>s+Number(x.customers||0),0);
 const statewidePct=totalCustomers>0?(totalOut/totalCustomers)*100:0;
 const countiesOverOnePct=outageData.filter(x=>Number(x.percent_out||0)>=1).length;
 const extremeAlerts=alertData.filter(x=>/extreme/i.test(x.severity||'')).length;
 const severeAlerts=alertData.filter(x=>/severe/i.test(x.severity||'')).length;
 const warningAlerts=alertData.filter(x=>/warning/i.test(x.event||x.headline||'')).length;
 const nonVfr=metarData.filter(x=>!['VFR',''].includes(String(x.flight_category||''))).length;
 const criticalFlight=metarData.filter(x=>/IFR|LIFR/i.test(String(x.flight_category||''))).length;
 const faa=faaCurrentData.length;
 const factors=[];
 let score=0, emergency=false;

 if(totalOut>=100000){emergency=true;score+=8;factors.push(`${fmt(totalOut)} customers without power statewide`)}
 else if(totalOut>=25000){score+=5;factors.push(`${fmt(totalOut)} customers without power statewide`)}
 else if(totalOut>=5000){score+=3;factors.push(`${fmt(totalOut)} customers without power statewide`)}
 else if(totalOut>=1000){score+=2;factors.push(`${fmt(totalOut)} customers without power statewide`)}
 else if(statewidePct>=0.5){score+=1;factors.push(`${statewidePct.toFixed(2)}% statewide outage rate`)}

 if(countiesOverOnePct>0){score+=Math.min(2,countiesOverOnePct);factors.push(`${fmt(countiesOverOnePct)} ${countiesOverOnePct===1?'county':'counties'} at or above 1% out`)}
 if(extremeAlerts>0){emergency=true;score+=6;factors.push(`${fmt(extremeAlerts)} extreme weather ${extremeAlerts===1?'alert':'alerts'}`)}
 else if(severeAlerts>0){score+=3;factors.push(`${fmt(severeAlerts)} severe weather ${severeAlerts===1?'alert':'alerts'}`)}
 else if(warningAlerts>0){score+=2;factors.push(`${fmt(warningAlerts)} active weather ${warningAlerts===1?'warning':'warnings'}`)}
 if(faa>0){score+=Math.min(3,faa);factors.push(`${fmt(faa)} active FAA ${faa===1?'advisory':'advisories'}`)}
 if(criticalFlight>=2){score+=2;factors.push(`${fmt(criticalFlight)} airports reporting IFR/LIFR`)}
 else if(nonVfr>=3){score+=1;factors.push(`${fmt(nonVfr)} airports below VFR`)}

 let label='NORMAL OPERATIONS',state='normal',meaning='No monitored condition currently meets an elevated threshold.';
 if(emergency||score>=10){label='EMERGENCY OPERATIONS';state='emergency';meaning='A critical or widespread condition requires immediate operational attention.'}
 else if(score>=6){label='HIGH OPERATIONAL IMPACT';state='high';meaning='Multiple or significant operational impacts are active.'}
 else if(score>=2){label='ELEVATED OPERATIONS';state='elevated';meaning='One or more monitored conditions require increased awareness.'}

 const risk=$('#incidentRisk'); if(!risk)return;
 risk.className=`risk-state ${state}`;risk.textContent=label;risk.title=meaning;
 const factorHtml=factors.length?`<div class="incident-factors"><strong>Contributing factors</strong><ul>${factors.map(x=>`<li>${esc(x)}</li>`).join('')}</ul></div>`:`<div class="incident-factors clear"><strong>Status basis</strong><p>${esc(meaning)}</p></div>`;
 $('#incidentSummary').innerHTML=`<p class="incident-meaning">${esc(meaning)}</p>${factorHtml}<div class="incident-metrics"><div class="incident-row"><span>Power</span><b>${fmt(totalOut)} out · ${statewidePct.toFixed(3)}%</b></div><div class="incident-row"><span>Weather</span><b>${fmt(alertData.length)} alerts · ${fmt(severeAlerts+extremeAlerts)} severe/extreme</b></div><div class="incident-row"><span>Aviation</span><b>${fmt(nonVfr)} non-VFR · ${fmt(faa)} FAA</b></div></div>`;
}
async function loadTimeline(){
 const range=$('#timelineRange').value;const d=await api(`outage_history.php?range=${encodeURIComponent(range)}&scope=state`);timelinePoints=d.points||[];
 $('#timelineSlider').max=Math.max(0,timelinePoints.length-1);timelineIndex=Math.max(0,timelinePoints.length-1);$('#timelineSlider').value=timelineIndex;updateTimelineLabel();
}
function updateTimelineLabel(){const p=timelinePoints[timelineIndex];$('#timelineTimestamp').textContent=p?time(p.timestamp_iso||p.timestamp):'No history';}
async function showHistoricalSnapshot(index){
 if(!timelinePoints.length)return;timelineIndex=Math.max(0,Math.min(index,timelinePoints.length-1));$('#timelineSlider').value=timelineIndex;updateTimelineLabel();
 const p=timelinePoints[timelineIndex],snap=await api(`outage_snapshot.php?timestamp=${p.timestamp_epoch}`);if(!isHistoricalMode)liveOutageData=outageData.slice();isHistoricalMode=true;
 outageData=snap.counties||[];snapshotEpoch=snap.timestamp_epoch;renderOutageTable();await renderCountyMap(snap.timestamp);updateSnapshotDisplay();
 $('#mapModeLabel').textContent='Historical playback · '+time(snap.timestamp_iso||snap.timestamp);$('#timelineLive').classList.remove('active');buildIncidentSummary();
}
function returnLive(){clearInterval(timelineTimer);timelineTimer=null;$('#timelinePlay').textContent='▶';isHistoricalMode=false;if(liveOutageData.length)outageData=liveOutageData.slice();$('#timelineLive').classList.add('active');$('#mapModeLabel').textContent='Live statewide conditions';renderOutageTable();renderCountyMap();buildIncidentSummary();}
function togglePlayback(){if(timelineTimer){clearInterval(timelineTimer);timelineTimer=null;$('#timelinePlay').textContent='▶';return}if(!timelinePoints.length)return;$('#timelinePlay').textContent='❚❚';const step=async()=>{if(timelineIndex>=timelinePoints.length-1){clearInterval(timelineTimer);timelineTimer=null;$('#timelinePlay').textContent='▶';return}await showHistoricalSnapshot(timelineIndex+1)};showHistoricalSnapshot(Math.max(0,timelineIndex));timelineTimer=setInterval(step,Number($('#playbackSpeed').value));}
function enrichMapPopups(){
 if(countyLayer)countyLayer.eachLayer(layer=>{const name=normalizeCounty(layer.feature?.properties?.NAME),x=outageData.find(r=>normalizeCounty(r.area)===name);if(!x)return;const related=alertData.filter(a=>JSON.stringify(a).toLowerCase().includes(name.toLowerCase())).slice(0,3);layer.bindPopup(`<div class="rich-popup"><h3>${esc(name)} County</h3><div class="rich-popup-grid"><span><b>${fmt(x.outages)}</b><br>customers out</span><span><b>${Number(x.percent_out||0).toFixed(3)}%</b><br>outage rate</span><span><b>${fmt(x.customers)}</b><br>customers served</span><span><b>${related.length}</b><br>related alerts</span></div>${related.length?`<p><b>Weather:</b> ${related.map(a=>esc(a.event||a.headline)).join(', ')}</p>`:''}<small>${isHistoricalMode?'Historical snapshot':'Current snapshot'} · ${time(x.dt_stamp || (snapshotEpoch ? new Date(snapshotEpoch * 1000).toISOString() : null))}</small></div>`)});
}
const originalRenderOperationalOverlays=renderOperationalOverlays;renderOperationalOverlays=function(){originalRenderOperationalOverlays();setTimeout(enrichMapPopups,0);buildIncidentSummary()};
const originalRefresh=refresh;refresh=async function(){await originalRefresh();if(!isHistoricalMode)liveOutageData=outageData.slice();buildIncidentSummary();if(!timelinePoints.length)await loadTimeline().catch(console.error)};
$$('.float-collapse').forEach(b=>b.addEventListener('click',()=>{const p=$('#'+b.dataset.float);p.classList.toggle('collapsed');b.textContent=p.classList.contains('collapsed')?'+':'−';setTimeout(()=>map.invalidateSize(),260)}));
$$('.tab-buttons button').forEach(b=>b.addEventListener('click',()=>{$$('.tab-buttons button').forEach(x=>x.classList.remove('active'));$$('.tab-pane').forEach(x=>x.classList.remove('active'));b.classList.add('active');$('#'+b.dataset.tab).classList.add('active')}));
$('#timelineRange').addEventListener('change',()=>loadTimeline().catch(e=>toast(e.message,'warning')));$('#timelineSlider').addEventListener('input',e=>showHistoricalSnapshot(Number(e.target.value)).catch(console.error));$('#timelinePlay').addEventListener('click',togglePlayback);$('#timelineLive').addEventListener('click',returnLive);$('#playbackSpeed').addEventListener('change',()=>{if(timelineTimer){clearInterval(timelineTimer);timelineTimer=null;togglePlayback()}});
const setMobileView=(view)=>{
  const left=$('#leftPanel'),right=$('#rightPanel');
  left.classList.toggle('mobile-open',view==='operations');
  right.classList.toggle('mobile-open',view==='intelligence');
  $$('.mobile-dock [data-mobile-view]').forEach(btn=>{
    const active=btn.dataset.mobileView===view;
    btn.classList.toggle('active',active);
    btn.setAttribute('aria-pressed',String(active));
  });
  if(view==='map') setTimeout(()=>map.invalidateSize(),240);
};
$('#mobilePanelsBtn').addEventListener('click',()=>setMobileView('operations'));
$$('.mobile-dock [data-mobile-view]').forEach(btn=>btn.addEventListener('click',()=>setMobileView(btn.dataset.mobileView)));
document.querySelector('.map-title').addEventListener('dblclick',()=>setMobileView('intelligence'));
setTimeout(()=>{loadTimeline().catch(console.error);buildIncidentSummary();},800);
