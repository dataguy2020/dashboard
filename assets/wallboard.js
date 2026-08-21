(()=>{
  const $=s=>document.querySelector(s), esc=v=>String(v??'—').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
  const num=v=>v==null?'—':Number(v).toLocaleString();
  let outageChart=null;
  const wall=v=>{if(!v)return'Unavailable';let m=String(v).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);if(!m)return String(v);let h=Number(m[4]),suffix=h>=12?'PM':'AM';h=h%12||12;return ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][Number(m[2])-1]+' '+Number(m[3])+', '+h+':'+m[5]+' '+suffix+' ET'};
  const badgeClass=v=>{let x=String(v||'Unknown').toUpperCase();return /EXTREME|SEVERE|MAJOR|WARNING|TORNADO|FLOOD/.test(x)?'red':/MODERATE|WATCH|ADVISORY|MINOR/.test(x)?'orange':/ACTION/.test(x)?'yellow':/NO FLOOD|VFR|SUCCESS/.test(x)?'green':/MVFR/.test(x)?'blue':'gray'};
  const badge=v=>`<span class="badge ${badgeClass(v)}">${esc(v||'Unknown')}</span>`;
  const row=(one,two,three='')=>`<div class="feed-row"><b title="${esc(one)}">${esc(one)}</b><span>${two}</span><small>${esc(three)}</small></div>`;
  function render(d){
    const s=d.summary||{}, riverCounts={}, flightCounts={};
    (d.rivers||[]).forEach(x=>{let c=String(x.flood_category||'Unknown').replaceAll('_',' ');riverCounts[c]=(riverCounts[c]||0)+1});
    (d.metar||[]).forEach(x=>{let c=String(x.flight_category||'N/A').toUpperCase();flightCounts[c]=(flightCounts[c]||0)+1});
    const cards=[
      ['Active Alerts',s.active_alerts,'Official NWS alerts','--red'],
      ['Customers Out',num(s.customers_out),'Latest county total','--yellow'],
      ['Road Closures',s.road_closures,'Active Maryland records','--orange'],
      ['Flood Stage Gauges',s.flood_stage_gauges,'Minor, moderate, or major','--blue'],
      ['Airport Impacts',s.airports_impacted,'Active FAA impacts','--purple'],
      ['Average Gas Price',s.gas_regular==null?'—':'$'+Number(s.gas_regular).toFixed(2),'Maryland regular','--green']
    ];
    $('#kpis').innerHTML=cards.map(x=>`<article class="kpi" style="--accent:var(${x[3]})"><span>${x[0]}</span><b>${x[1]??'—'}</b><small>${x[2]}</small></article>`).join('');
    $('#alert-count').textContent=num((d.alerts||[]).length);
    $('#alerts').innerHTML=(d.alerts||[]).map(x=>row(x.event||x.headline||'Weather alert',badge(x.severity)+'<span class="alert-areas">'+esc(x.area_desc||'Jurisdiction unavailable')+'</span>',x.expires?'Until '+wall(x.expires):'Expiration unavailable')).join('')||'<div class="empty">No active weather alerts are currently reported.</div>';
    $('#counties').innerHTML=(d.county||[]).slice(0,8).map(x=>row(x.area||'County','<b>'+num(x.outages)+'</b> out',x.percent_out==null?'':Number(x.percent_out).toFixed(2)+'%')).join('')||'<div class="empty">County outage data is unavailable.</div>';
    const riverOrder=['MAJOR','MODERATE','MINOR','ACTION','NO FLOODING','UNKNOWN'];
    $('#rivers').innerHTML=riverOrder.filter(x=>riverCounts[x]).map(x=>`<div class="status"><b>${num(riverCounts[x])}</b><span>${esc(x.replace('NO FLOODING','No flooding').replace('UNKNOWN','Unknown'))}</span></div>`).join('')||'<div class="empty">River data is unavailable.</div>';
    $('#airports').innerHTML=Object.entries(flightCounts).sort().map(([x,n])=>`<div class="status"><b>${num(n)}</b><span>${esc(x)}</span></div>`).join('')||'<div class="empty">Airport observations are unavailable.</div>';
    const f=d.fresh||{};
    $('#freshness').innerHTML=[['Weather alerts',f.weather],['County outages',f.county_outages],['Rivers',f.rivers],['Airport observations',f.metar]].map(x=>row(x[0],'<span class="badge green">Loaded</span>',wall(x[1]))).join('');
    if(outageChart)outageChart.destroy();
    outageChart=new Chart($('#outage-chart'),{type:'line',data:{labels:(d.history||[]).map(x=>wall(x.dt_stamp)),datasets:[{label:'County customers out',data:(d.history||[]).map(x=>x.outages),borderColor:'#f5ca3e',backgroundColor:'#f5ca3e22',fill:true,tension:.25,pointRadius:0,borderWidth:2}]},options:{responsive:true,maintainAspectRatio:false,animation:false,plugins:{legend:{labels:{color:'#dcecf6'}}},scales:{x:{ticks:{color:'#8ca7ba',maxTicksLimit:8},grid:{display:false}},y:{beginAtZero:true,ticks:{color:'#8ca7ba'},grid:{color:'#1a354a'}}}}});
    $('#updated').textContent='Last wallboard refresh: '+new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',hour:'numeric',minute:'2-digit',second:'2-digit',timeZoneName:'short'}).format(new Date());
  }
  async function refresh(){try{let r=await fetch('api/operations.php?range=24h',{cache:'no-store'}),raw=await r.text(),j;try{j=JSON.parse(raw)}catch(_){throw Error('The operations feed returned an invalid response.')}if(!r.ok||!j.ok)throw Error(j.error||'The operations feed is unavailable.');render(j.data);$('#message').hidden=true}catch(e){$('#message').textContent='Wallboard data is temporarily unavailable. '+e.message;$('#message').hidden=false}}
  function clock(){$('#clock').textContent=new Intl.DateTimeFormat('en-US',{timeZone:'America/New_York',weekday:'short',month:'short',day:'numeric',hour:'numeric',minute:'2-digit',second:'2-digit',timeZoneName:'short'}).format(new Date())}
  document.addEventListener('DOMContentLoaded',()=>{clock();setInterval(clock,1000);refresh();setInterval(refresh,600000)});
})();
