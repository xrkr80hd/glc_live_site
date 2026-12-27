const squareUIStyles=document.createElement('link');squareUIStyles.rel='stylesheet';squareUIStyles.href='/assets/ui-preferences.css';document.head.append(squareUIStyles);
// Shows the features that are turned on in Admin › Features: a homepage banner and a menu tab for each.
(async()=>{
 try {
  const response=await fetch('/api/feature/',{cache:'no-store'}); if(!response.ok)return;
  const data=await response.json();
  const features=Array.isArray(data.features)?data.features:(data.enabled?[{slug:'operation-christmas-child',title:data.title,href:'/operation-christmas-child',nav_label:'Christmas Child',nav_class:'occ-nav-tab'}]:[]);
  if(!features.length)return;
  const banners={
   'operation-christmas-child':()=>'<div class="occ-banner"><img src="/assets/operation-christmas-child.jpg" alt="Liberty Church Operation Christmas Child. Pack a shoebox. Share the love of Christ. Shoeboxes due Sunday, November 15."><a class="occ-learn" href="/operation-christmas-child">Learn More <span aria-hidden="true">›</span></a></div>',
   'church-info':()=>'<div class="ci-feature-card"><div class="ci-feature-copy"><p class="ci-feature-label">Church Info</p><h2>Help us update the church roster</h2><p>Pastor is updating our church roster. It takes about two minutes to add your household.</p></div><a class="ci-feature-button" href="/church-info/">Update your info <span aria-hidden="true">›</span></a></div>'
  };
  const slot=document.getElementById('church-feature');
  if(slot){
   const html=features.filter(f=>banners[f.slug]).map(f=>'<div class="feature-item feature-'+f.slug+'">'+banners[f.slug]()+'</div>').join('');
   if(html){slot.hidden=false;slot.innerHTML=html;slot.classList.toggle('has-occ',features.some(f=>f.slug==='operation-christmas-child'));}
  }
  const style=document.createElement('style');
  style.textContent='#mainNav a.occ-nav-tab{background:#b5222b!important;color:#fff!important;border:1px solid #b5222b;border-radius:0;padding:9px 12px;white-space:nowrap;font-weight:700}#mainNav a.occ-nav-tab:hover{background:#8f1820!important}#mainNav a.occ-nav-tab:focus-visible{outline:3px solid #e4b95b;outline-offset:3px}#mainNav a.ci-nav-tab{border:1px solid #fff;border-radius:0;padding:9px 12px;white-space:nowrap;font-weight:700}#mainNav a.ci-nav-tab:focus-visible{outline:3px solid #e4b95b;outline-offset:3px}'
   +'#church-feature:not(.has-occ){background:transparent}#church-feature .feature-item+.feature-item{margin-top:clamp(16px,3vw,28px)}'
   +'.ci-feature-card{max-width:1400px;margin:auto;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px 24px;padding:clamp(18px,3vw,32px);background:#1F4D3A;color:#fff;border-radius:6px;box-shadow:0 12px 32px rgba(17,32,22,.14)}'
   +'.ci-feature-copy{flex:1 1 280px;min-width:0}.ci-feature-label{margin:0 0 4px;text-transform:uppercase;letter-spacing:.14em;font-size:.75rem;font-weight:700;color:#c6f1da}.ci-feature-card h2{margin:0 0 6px;font-size:clamp(1.35rem,3vw,1.9rem);line-height:1.2;color:#fff}.ci-feature-card h2::after{display:none}.ci-feature-card p{margin:0;color:#e3efe8}'
   +'.ci-feature-button{flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:12px 22px;background:#fff;color:#1F4D3A;font-weight:700;text-decoration:none;border-radius:4px}.ci-feature-button:hover{background:#c6f1da}.ci-feature-button:focus-visible{outline:3px solid #e4b95b;outline-offset:3px}@media(max-width:560px){.ci-feature-button{width:100%}}';
  document.head.append(style);
  const nav=document.querySelector('#mainNav ul');
  if(nav){
   features.forEach(f=>{
    if(nav.querySelector('a.'+f.nav_class))return;
    const li=document.createElement('li');const a=document.createElement('a');a.href=f.href;a.textContent=f.nav_label;a.className=f.nav_class;a.setAttribute('aria-label',f.title);
    if(location.pathname.replace(/\/$/,'')===f.href.replace(/\/$/,''))a.classList.add('active');
    li.append(a);nav.insertBefore(li,nav.lastElementChild);
   });
  }
 } catch(e){console.warn('Feature is unavailable.');}
})();
