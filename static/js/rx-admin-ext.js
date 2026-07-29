/**
 * GrandRX Admin Extension v2
 * Blog + Rank Math SEO, Analytics, CMS, Orders (full detail), Staff (full CRUD)
 */
(function () {
  'use strict';

  var API  = '/api/admin/pharmacy';
  var BLOG = '/api/admin/blog';

  /* ═══════════════════════ STATE ══════════════════════════════════════════ */
  var X = {
    posts: [], postCats: [], postEditing: null, blogFilter: 'all', blogCatManaging: false,
    seoProduct: null, seoSubTab: 0, seoRedirectEditing: null,
    redirects: [],
    analytics: null, analyticsDays: 30,
    cmsBlocks: {}, cmsSubTab: 0, cmsStaticPage: 'terms',
    orders: [], orderFilter: 'all', selOrder: null, orderSearch: '', orderDateFrom: '', orderDateTo: '',
    staff: [], staffEditing: null, staffSearch: '',
  };

  /* ═══════════════════════ HELPERS ════════════════════════════════════════ */
  function tok()  { return localStorage.getItem('grandrx_admin_token') || ''; }
  function hdrs() { var h={'Content-Type':'application/json'}; var t=tok(); if(t)h['Authorization']='Bearer '+t; return h; }
  function req(m,u,b){ var o={method:m,headers:hdrs()}; if(b!==undefined)o.body=JSON.stringify(b); return fetch(u,o).then(function(r){return r.json().then(function(d){if(!r.ok)throw new Error(d.error||'HTTP '+r.status);return d;});}); }
  var GET   = function(u){ return req('GET',u); };
  var POST  = function(u,b){ return req('POST',u,b); };
  var PUT   = function(u,b){ return req('PUT',u,b); };
  var PATCH = function(u,b){ return req('PATCH',u,b); };
  var DEL   = function(u){ return req('DELETE',u); };
  function esc(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }
  function sym(){ return (window.rxP&&window.rxP._sym)?window.rxP._sym():'£'; }
  function fmt(p){ return sym()+(Number(p||0)/100).toFixed(2); }
  function toast(msg,t){ if(window.rxP&&window.rxP._toast)window.rxP._toast(msg,t); else console.log(msg); }
  function render(){ if(window.rxP&&window.rxP._renderExt)window.rxP._renderExt(); }
  function g(id){ return (document.getElementById(id)||{}).value||''; }
  function slugify(s){ return String(s||'').toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,''); }
  function stripHtml(h){ return (h||'').replace(/<[^>]+>/g,' ').replace(/\s+/g,' ').trim(); }

  /* ═══════════════════════ DATA LOADERS ══════════════════════════════════ */
  function loadPosts()     { return GET(BLOG+'/posts').then(function(d){ X.posts=d.posts||[]; }); }
  function loadPostCats()  { return GET(BLOG+'/categories').then(function(d){ X.postCats=d.categories||[]; }); }
  function loadAnalytics() { return GET(API+'/analytics?days='+X.analyticsDays).then(function(d){ X.analytics=d; }); }
  function loadCms()       { return GET(API+'/cms').then(function(d){ X.cmsBlocks=d.blocks||{}; }); }
  function loadOrders()    { return GET(API+'/orders').then(function(d){ X.orders=d.orders||[]; }); }
  function loadStaff()     { return GET('/api/admin/staff').then(function(d){ X.staff=d.staff||[]; }); }
  function loadRedirects() { return GET(API+'/redirects').then(function(d){ X.redirects=d.redirects||[]; }); }

  /* ═══════════════════════ SEO ANALYSIS ENGINE ═══════════════════════════ */
  function computeSeoAnalysis(opts) {
    var title     = (opts.title||'').trim();
    var slug      = (opts.slug||slugify(title));
    var metaTitle = ((opts.metaTitle||'').trim())||title;
    var metaDesc  = (opts.metaDesc||'').trim();
    var focusKw   = (opts.focusKw||'').toLowerCase().trim();
    var content   = opts.content||'';
    var featImg   = (opts.featImg||'').trim();
    var ctxt      = stripHtml(content).toLowerCase();
    var words     = ctxt.split(/\s+/).filter(function(w){return w.length>0;});
    var wc        = words.length;

    function kwIn(str){ return focusKw.length>0&&str.toLowerCase().indexOf(focusKw)>=0; }
    function kwCount(){
      if(!focusKw||!ctxt)return 0;
      var re=new RegExp(focusKw.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'),'gi');
      return (ctxt.match(re)||[]).length;
    }
    var kc    = kwCount();
    var kdens = wc>0?(kc/wc)*100:0;
    var heads = (content.match(/<h[2-6][^>]*>(.*?)<\/h[2-6]>/gi)||[]).map(function(h){return h.replace(/<[^>]+>/g,'').toLowerCase();});
    var intro = ctxt.slice(0,Math.min(600,Math.max(200,ctxt.length*0.15)));
    var imgs  = (content.match(/<img[^>]+>/gi)||[]).length;
    var links = (content.match(/<a\s[^>]+>/gi)||[]).length;

    var checks=[];

    if(focusKw){
      checks.push({label:'Focus keyword in SEO title',           pass:kwIn(metaTitle),            pts:9,  tip:'Add "'+focusKw+'" to your SEO title.'});
      checks.push({label:'Focus keyword in URL slug',            pass:kwIn(slug.replace(/-/g,' ')),pts:7,  tip:'Include "'+focusKw+'" in the URL slug.'});
      checks.push({label:'Focus keyword in meta description',    pass:kwIn(metaDesc),             pts:7,  tip:'Include "'+focusKw+'" in the meta description.'});
      checks.push({label:'Focus keyword in introduction',        pass:kwIn(intro),                pts:8,  tip:'Mention "'+focusKw+'" in the opening paragraph.'});
      checks.push({label:'Keyword density '+kdens.toFixed(1)+'% (0.5–2.5%)', pass:kc>0&&kdens>=0.5&&kdens<=2.5, pts:7, tip:kdens<0.5?'Use "'+focusKw+'" more in your content.':'Keyword appears too often — may look like stuffing.'});
      checks.push({label:'Focus keyword in a subheading',        pass:heads.some(function(h){return h.indexOf(focusKw)>=0;}), pts:6, tip:'Use "'+focusKw+'" in at least one H2–H4 heading.'});
    } else {
      checks.push({label:'Set a focus keyword to unlock analysis',pass:false,pts:0,na:true,tip:'Enter a focus keyword above.'});
    }

    var mtl=metaTitle.length;
    checks.push({label:'SEO title length '+mtl+'/60 chars',      pass:mtl>=40&&mtl<=60,           pts:8,  tip:mtl<40?'Title too short — aim for 40–60 chars.':'Title too long — keep under 60 chars.'});
    var mdl=metaDesc.length;
    checks.push({label:'Meta description '+mdl+'/155 chars',     pass:mdl>=100&&mdl<=155,         pts:7,  tip:mdl===0?'Add a meta description.':mdl<100?'Too short — aim for 100–155 chars.':'Too long — keep under 155 chars.'});
    checks.push({label:'Content length '+wc+' words (min 600)',  pass:wc>=600,                    pts:9,  tip:'Add more content — target 600+ words for rankings.'});
    checks.push({label:'Subheadings (H2/H3) used',               pass:heads.length>=1,            pts:5,  tip:'Break up your content with subheadings.'});
    checks.push({label:'Links in content ('+links+' found)',     pass:links>=1,                   pts:5,  tip:'Add at least one internal or external link.'});
    checks.push({label:'Images ('+imgs+(featImg?' + featured':'')+')', pass:imgs>0||featImg.length>0, pts:5, tip:'Add images to make content more engaging.'});

    var maxPts=checks.reduce(function(s,c){return s+(c.na?0:c.pts);},0);
    var earned=checks.reduce(function(s,c){return s+(c.pass&&!c.na?c.pts:0);},0);
    var score=maxPts>0?Math.round(earned/maxPts*100):0;
    return {score:score,checks:checks,wordCount:wc,kwDensity:kdens};
  }

  function analyzeReadability(content) {
    var text=stripHtml(content);
    var sents=text.split(/[.!?]+/).filter(function(s){return s.trim().split(/\s+/).length>2;});
    var words=text.split(/\s+/).filter(function(w){return w.length>0;});
    var avgSL=sents.length>0?words.length/sents.length:0;
    var paras=(content.split(/<\/p>|<\/li>|\n\n+/i)||[]).map(function(p){return stripHtml(p).trim();}).filter(function(p){return p.length>20;});
    var longP=paras.filter(function(p){return p.split(/\s+/).length>100;}).length;
    var tw=['however','therefore','furthermore','moreover','additionally','consequently','in addition','as a result','for example','for instance','in contrast','similarly','in conclusion','finally','also','because','since','while','although','nevertheless','thus','meanwhile'];
    var tl=text.toLowerCase();
    var twc=tw.filter(function(t){return tl.indexOf(t)>=0;}).length;
    var passC=(text.match(/\b(is|are|was|were|been|being)\s+\w+ed\b/gi)||[]).length;
    var passR=sents.length>0?passC/sents.length:0;
    var syl=function(w){return Math.max(1,(w.match(/[aeiou]/gi)||[]).length);};
    var avgSy=words.length>0?words.reduce(function(s,w){return s+syl(w);},0)/words.length:1;
    var flesch=sents.length>0?Math.max(0,Math.min(100,Math.round(206.835-1.015*avgSL-84.6*avgSy))):0;
    var fl=flesch>=70?'Easy':flesch>=50?'Fairly difficult':flesch>=30?'Difficult':'Very difficult';
    var fc=flesch>=70?'#0ecb81':flesch>=50?'#f0b90b':'#f6465d';
    var checks=[
      {label:'Sentence length (avg '+Math.round(avgSL)+' words)',pass:avgSL<=20, tip:'Try shorter sentences — aim for under 20 words.'},
      {label:'Paragraph length',                                  pass:longP===0, tip:'Keep paragraphs under 100 words.'},
      {label:'Transition words ('+twc+' found)',                  pass:twc>=3,    tip:'Use more transition words to improve flow.'},
      {label:'Passive voice ('+Math.round(passR*100)+'%)',        pass:passR<=0.1,tip:'Use active voice. Keep passive below 10%.'},
      {label:'Content length ('+words.length+' words)',           pass:words.length>=300,tip:'Write at least 300 words.'},
    ];
    var rs=Math.round(checks.filter(function(c){return c.pass;}).length/checks.length*100);
    return {score:rs,checks:checks,flesch:flesch,fleschLabel:fl,fleschColor:fc,wordCount:words.length};
  }

  function seoScoreCircleHTML(score,label) {
    var color=score>=70?'#0ecb81':score>=40?'#f0b90b':'#f6465d';
    var lbl=label||(score>=70?'Good':score>=40?'Needs work':'Poor');
    var r=30,c=2*Math.PI*r,off=c*(1-score/100);
    return '<div style="display:flex;flex-direction:column;align-items:center;gap:6px;padding:10px 0">'+
      '<div style="position:relative;width:76px;height:76px">'+
        '<svg width="76" height="76" style="transform:rotate(-90deg)">'+
          '<circle cx="38" cy="38" r="'+r+'" fill="none" stroke="rgba(255,255,255,.07)" stroke-width="6"/>'+
          '<circle cx="38" cy="38" r="'+r+'" fill="none" stroke="'+color+'" stroke-width="6" stroke-dasharray="'+c.toFixed(0)+'" stroke-dashoffset="'+off.toFixed(0)+'" stroke-linecap="round"/>'+
        '</svg>'+
        '<div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center">'+
          '<span style="font-size:20px;font-weight:800;color:'+color+';line-height:1">'+score+'</span>'+
          '<span style="font-size:9px;color:'+color+';opacity:.6">/100</span>'+
        '</div>'+
      '</div>'+
      '<span style="font-size:11px;font-weight:700;color:'+color+'">'+lbl+'</span>'+
    '</div>';
  }

  function buildChecksHTML(checks) {
    return checks.map(function(c){
      var icon=c.na?'<span style="color:#707a8a">○</span>':(c.pass?'<span style="color:#0ecb81">✓</span>':'<span style="color:#f6465d">✗</span>');
      var col=c.na?'#707a8a':(c.pass?'#c1d6ff':'#eaecef');
      return '<div style="display:flex;gap:8px;align-items:flex-start;padding:6px 0;border-bottom:1px solid rgba(255,255,255,.04)">'+
        '<span style="flex-shrink:0;margin-top:1px;font-size:13px">'+icon+'</span>'+
        '<div>'+
          '<div style="font-size:12px;color:'+col+'">'+esc(c.label)+'</div>'+
          (!c.pass&&c.tip&&!c.na?'<div style="font-size:10px;color:#707a8a;margin-top:2px">'+esc(c.tip)+'</div>':'')+
        '</div>'+
      '</div>';
    }).join('');
  }

  function buildSerpHTML(metaTitle,metaDesc,slug) {
    var t=metaTitle||'(no title set)';
    var d=metaDesc||'No meta description — search engines will pick a snippet automatically.';
    var tl=metaTitle.length,dl=metaDesc.length;
    var tc=tl>60?'#e53e3e':tl>50?'#d97706':'#059669';
    var dc=dl>155?'#e53e3e':dl>140?'#d97706':'#059669';
    return '<div style="background:#fff;border-radius:8px;padding:12px 14px;font-family:Arial,sans-serif">'+
      '<div style="font-size:12px;color:#006621;margin-bottom:2px">grandrx.co.uk/blog/'+esc(slug||'post-slug')+'</div>'+
      '<div style="font-size:17px;color:#1a0dab;margin-bottom:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="'+esc(t)+'">'+esc(t)+'</div>'+
      '<div style="font-size:13px;color:#545454;line-height:1.45">'+esc(d.length>165?d.slice(0,162)+'…':d)+'</div>'+
    '</div>'+
    '<div style="display:flex;gap:12px;margin-top:6px;font-size:10px">'+
      '<span style="color:'+tc+'">Title: '+tl+'/60</span>'+
      '<span style="color:'+dc+'">Desc: '+dl+'/155</span>'+
    '</div>';
  }

  /* ═══════════════════════ ANALYTICS ═════════════════════════════════════ */
  function analyticsHTML() {
    if(!X.analytics)return'<div style="padding:40px;text-align:center;color:#707a8a">Loading analytics…</div>';
    var a=X.analytics;
    function card(v,l,color,sub){return'<div class="rx-stat"><div class="rx-stat-v" style="color:'+(color||'#eaecef')+'">'+v+'</div><div class="rx-stat-l">'+l+'</div>'+(sub?'<div style="font-size:10px;color:#707a8a;margin-top:2px">'+sub+'</div>':'')+' </div>';}
    var stats='<div class="rx-stats">'+
      card(a.views,'Page Views','#3B82F6')+
      card(a.orders,'Orders','#0ecb81')+
      card(fmt(a.revenue||0),'Revenue','#f0b90b')+
      card(a.searches,'Searches','#848e9c')+
      (a.low_stock>0?card(a.low_stock,'Low Stock','#f6465d','products ≤ 10 units'):'')+'</div>';

    var chartHtml='';
    if(a.daily_views&&a.daily_views.length){
      var maxV=Math.max.apply(null,a.daily_views.map(function(d){return d.hits||0;}));
      chartHtml='<div class="rx-stat" style="margin-bottom:16px;grid-column:1/-1;padding:16px 20px">'+
        '<div class="rx-section-lbl" style="margin-bottom:12px">📈 Daily Page Views (last '+X.analyticsDays+' days)</div>'+
        '<div style="display:flex;align-items:flex-end;gap:2px;height:80px;overflow-x:auto">'+
        a.daily_views.map(function(d){
          var h=maxV>0?Math.max(4,Math.round((d.hits/maxV)*74)):4;
          return'<div title="'+d.day+': '+d.hits+' views" style="flex:1;min-width:6px;display:flex;flex-direction:column;align-items:center;justify-content:flex-end">'+
            '<div style="width:100%;background:#3B82F6;border-radius:2px 2px 0 0;height:'+h+'px"></div>'+
          '</div>';
        }).join('')+'</div></div>';
    }
    var pagesHtml='',searchHtml='';
    if(a.top_pages&&a.top_pages.length){
      pagesHtml='<div class="rx-stat" style="grid-column:1/span 2">'+
        '<div class="rx-section-lbl" style="margin-bottom:10px">🔝 Top Pages</div>'+
        '<table style="width:100%;border-collapse:collapse;font-size:12px"><thead><tr style="color:#707a8a;text-align:left"><th style="padding:4px 6px">Page</th><th style="padding:4px 6px;text-align:right">Views</th></tr></thead><tbody>'+
        a.top_pages.map(function(p){return'<tr style="border-top:1px solid rgba(255,255,255,.04)"><td style="padding:5px 6px;color:#848e9c;font-size:11px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+esc(p.path)+'</td><td style="padding:5px 6px;text-align:right;font-weight:700;color:#eaecef">'+p.hits+'</td></tr>';}).join('')+
        '</tbody></table></div>';
    }
    if(a.top_searches&&a.top_searches.length){
      searchHtml='<div class="rx-stat" style="grid-column:3/span 2">'+
        '<div class="rx-section-lbl" style="margin-bottom:10px">🔍 Top Searches</div>'+
        '<table style="width:100%;border-collapse:collapse;font-size:12px"><thead><tr style="color:#707a8a;text-align:left"><th style="padding:4px 6px">Query</th><th style="padding:4px 6px;text-align:right">Count</th></tr></thead><tbody>'+
        a.top_searches.map(function(p){return'<tr style="border-top:1px solid rgba(255,255,255,.04)"><td style="padding:5px 6px;color:#848e9c;font-size:11px">'+esc(p.query)+'</td><td style="padding:5px 6px;text-align:right;font-weight:700;color:#eaecef">'+p.hits+'</td></tr>';}).join('')+
        '</tbody></table></div>';
    }
    var warn=a.low_stock>0?'<div style="background:rgba(246,70,93,.08);border:1px solid rgba(246,70,93,.25);border-radius:10px;padding:10px 14px;margin-bottom:14px;font-size:12px;color:#f6465d;">⚠️ <strong>'+a.low_stock+' product'+(a.low_stock!==1?'s':'')+' low or out of stock.</strong></div>':'';
    var btns=[7,14,30,60,90].map(function(d){
      return'<button onclick="rxExt.setAnalyticsDays('+d+')" style="padding:4px 10px;font-size:11px;border-radius:5px;cursor:pointer;border:1px solid '+(X.analyticsDays===d?'#f0b90b':'rgba(255,255,255,.12)')+';background:'+(X.analyticsDays===d?'rgba(240,185,11,.1)':'transparent')+';color:'+(X.analyticsDays===d?'#f0b90b':'#848e9c')+'">Last '+d+'d</button>';
    }).join('');
    return'<div style="padding:4px 0">'+
      '<div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;flex-wrap:wrap">'+
        '<span class="rx-section-lbl" style="margin:0">Range:</span>'+btns+
        '<button onclick="rxExt.refreshAnalytics()" style="margin-left:auto;padding:4px 10px;font-size:11px;border-radius:5px;cursor:pointer;border:1px solid rgba(255,255,255,.12);background:transparent;color:#848e9c">↻ Refresh</button>'+
      '</div>'+warn+stats+
      '<div class="rx-stats" style="margin-top:14px;grid-template-columns:repeat(4,1fr)">'+chartHtml+pagesHtml+searchHtml+'</div></div>';
  }

  /* ═══════════════════════ BLOG LIST ══════════════════════════════════════ */
  function blogListHTML() {
    var filtered=X.posts.filter(function(p){return X.blogFilter==='all'||p.status===X.blogFilter;});
    var fbtns=['all','published','draft'].map(function(f){
      var cnt=f==='all'?X.posts.length:X.posts.filter(function(p){return p.status===f;}).length;
      return'<button onclick="X_setBlogFilter(\''+f+'\')" style="padding:4px 12px;font-size:12px;border-radius:5px;cursor:pointer;border:1px solid '+(X.blogFilter===f?'#f0b90b':'rgba(255,255,255,.12)')+';background:'+(X.blogFilter===f?'rgba(240,185,11,.1)':'transparent')+';color:'+(X.blogFilter===f?'#f0b90b':'#848e9c')+'">'+(f==='all'?'All':f.charAt(0).toUpperCase()+f.slice(1))+' ('+cnt+')</button>';
    }).join('');
    var rows=filtered.map(function(p){
      var seoOk=p.focus_keyword&&p.meta_title&&p.meta_description;
      var seoLabel=seoOk?'<span style="color:#0ecb81;font-size:10px;font-weight:700">✓ SEO</span>':
        (p.focus_keyword?'<span style="color:#f0b90b;font-size:10px">Partial</span>':'<span style="color:#707a8a;font-size:10px">—</span>');
      return'<tr style="border-top:1px solid rgba(255,255,255,.05);cursor:pointer" onclick="rxExt.openPost('+p.id+')">'+
        '<td style="padding:10px 12px;font-weight:600;color:#eaecef;max-width:260px">'+
          '<div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+esc(p.title)+'</div>'+
          '<div style="font-size:10px;color:#707a8a;font-family:monospace">/blog/'+esc(p.slug)+'</div>'+
        '</td>'+
        '<td style="padding:10px 12px;color:#848e9c;font-size:12px">'+(p.category_name||'—')+'</td>'+
        '<td style="padding:10px 12px"><span style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:10px;font-weight:700;'+(p.status==='published'?'background:rgba(14,203,129,.1);color:#0ecb81;border:1px solid rgba(14,203,129,.2)':'background:rgba(240,185,11,.08);color:#f0b90b;border:1px solid rgba(240,185,11,.2)')+'">'+(p.status==='published'?'Published':'Draft')+'</span></td>'+
        '<td style="padding:10px 12px">'+seoLabel+'</td>'+
        '<td style="padding:10px 12px;color:#707a8a;font-size:11px">'+(p.published_at?p.published_at.slice(0,10):'—')+'</td>'+
        '<td style="padding:10px 12px;color:#707a8a;font-size:11px">'+(p.author_name||'—')+'</td>'+
        '<td style="padding:10px 12px;text-align:right;white-space:nowrap">'+
          (p.status==='published'?'<a href="/blog/'+esc(p.slug)+'" target="_blank" onclick="event.stopPropagation()" style="font-size:11px;color:#848e9c;text-decoration:none;margin-right:6px">↗</a>':'')+
          '<button onclick="event.stopPropagation();rxExt.delPost('+p.id+')" style="background:none;border:none;color:#f6465d;cursor:pointer;font-size:13px">✕</button>'+
        '</td>'+
      '</tr>';
    }).join('');
    return'<div>'+
      '<div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;flex-wrap:wrap">'+fbtns+
        '<button onclick="rxExt.openCatMgr()" style="margin-left:auto;padding:4px 10px;font-size:11px;border-radius:5px;cursor:pointer;border:1px solid rgba(255,255,255,.12);background:transparent;color:#848e9c">🗂 Manage Categories</button>'+
      '</div>'+
      (filtered.length===0?'<div style="padding:30px;text-align:center;color:#707a8a">No posts yet. Click "+ New Post" to create one.</div>':
      '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">'+
        '<thead><tr style="color:#707a8a;text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.04em">'+
          '<th style="padding:8px 12px">Title / Slug</th><th style="padding:8px 12px">Category</th><th style="padding:8px 12px">Status</th><th style="padding:8px 12px">SEO</th><th style="padding:8px 12px">Published</th><th style="padding:8px 12px">Author</th><th></th>'+
        '</tr></thead><tbody>'+rows+'</tbody></table></div>')+
    '</div>';
  }
  window.X_setBlogFilter=function(f){X.blogFilter=f;render();};

  /* ═══════════════════════ BLOG CATEGORY MANAGEMENT ═══════════════════════ */
  function blogCatHTML() {
    var editId = X._catEditId||0;
    var editCat = editId ? X.postCats.find(function(c){return c.id===editId;})||{} : null;
    return'<div>'+
      '<button onclick="rxExt.closeCatMgr()" style="background:none;border:none;color:#707a8a;cursor:pointer;font-size:13px;margin-bottom:16px">← Back to posts</button>'+
      '<div class="rx-section-lbl" style="margin-bottom:14px">Blog Categories</div>'+
      '<div class="rx-stat" style="margin-bottom:16px">'+
        '<div class="rx-section-lbl" style="margin-bottom:12px">'+(editCat?'Edit Category':'Add Category')+'</div>'+
        '<div style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap">'+
          '<div style="flex:1;min-width:150px"><label class="rx-lbl">Name</label>'+
            '<input class="rx-inp" id="cat-name" placeholder="e.g. Health &amp; Wellness" value="'+esc(editCat?editCat.name:'')+'" oninput="X_autoCatSlug()"></div>'+
          '<div style="flex:1;min-width:150px"><label class="rx-lbl">Slug</label>'+
            '<input class="rx-inp" id="cat-slug" placeholder="health-wellness" value="'+esc(editCat?editCat.slug:'')+'" oninput="window._catSlugManual=true"></div>'+
          (editCat?
            '<button class="aax-btn-binance-primary" onclick="rxExt.saveCatEdit('+editId+')">Save</button>'+
            '<button class="aax-btn-binance-secondary" onclick="rxExt.cancelCatEdit()">Cancel</button>':
            '<button class="aax-btn-binance-primary" onclick="rxExt.addCat()">+ Add</button>')+
        '</div>'+
      '</div>'+
      (X.postCats.length===0?'<div style="padding:20px;text-align:center;color:#707a8a">No categories yet.</div>':
      '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">'+
        '<thead><tr style="color:#707a8a;font-size:11px;text-transform:uppercase;letter-spacing:.04em;text-align:left">'+
          '<th style="padding:8px 12px">Name</th><th style="padding:8px 12px">Slug</th><th style="padding:8px 12px">Posts</th><th></th>'+
        '</tr></thead><tbody>'+
        X.postCats.map(function(c){
          var cnt=X.posts.filter(function(p){return p.category_id===c.id;}).length;
          return'<tr style="border-top:1px solid rgba(255,255,255,.05)">'+
            '<td style="padding:10px 12px;font-weight:600;color:#eaecef">'+esc(c.name)+'</td>'+
            '<td style="padding:10px 12px;font-size:11px;font-family:monospace;color:#707a8a">'+esc(c.slug)+'</td>'+
            '<td style="padding:10px 12px;color:#848e9c;font-size:12px">'+cnt+' post'+(cnt!==1?'s':'')+'</td>'+
            '<td style="padding:10px 12px;text-align:right">'+
              '<div style="display:flex;gap:5px;justify-content:flex-end">'+
                '<button onclick="rxExt.editCat('+c.id+')" style="background:rgba(240,185,11,.1);border:1px solid rgba(240,185,11,.2);color:#f0b90b;cursor:pointer;font-size:11px;padding:3px 10px;border-radius:5px">Edit</button>'+
                '<button onclick="rxExt.delCat('+c.id+')" style="background:none;border:1px solid rgba(246,70,93,.3);color:#f6465d;cursor:pointer;font-size:11px;padding:3px 10px;border-radius:5px">Delete</button>'+
              '</div>'+
            '</td>'+
          '</tr>';
        }).join('')+
        '</tbody></table></div>')+
    '</div>';
  }
  window.X_autoCatSlug=function(){if(!window._catSlugManual){var s=document.getElementById('cat-slug');if(s)s.value=slugify(g('cat-name'));}};

  /* ═══════════════════════ BLOG EDITOR ════════════════════════════════════ */
  function tbtnStyle(){ return 'padding:3px 8px;font-size:12px;border-radius:4px;cursor:pointer;border:1px solid rgba(255,255,255,.1);background:transparent;color:#848e9c;min-width:28px;line-height:1.4'; }
  function tBtn(cmd,html,title){ return'<button type="button" onclick="beFmt(\''+cmd+'\')" title="'+title+'" style="'+tbtnStyle()+'">'+html+'</button>'; }

  function relProdPickerHTML(post){
    var allProds=window._rxProducts||[];
    var relIds=(post.related_products||[]).map(function(r){return Number(r.id);});
    return'<div style="margin-bottom:6px"><input id="prod-picker-search" class="rx-inp" placeholder="Search products…" oninput="X_filterProdPicker(this.value)" style="font-size:11px;padding:5px 8px"></div>'+
      '<div id="bf-prods-list" style="max-height:160px;overflow-y:auto;display:flex;flex-wrap:wrap;gap:5px;padding:4px 0">'+
      allProds.map(function(p){
        var on=relIds.indexOf(Number(p.id))>=0;
        return'<label data-pname="'+esc(p.name.toLowerCase())+'" style="display:flex;align-items:center;gap:4px;font-size:11px;cursor:pointer;padding:3px 8px;border-radius:4px;border:1px solid '+(on?'#f0b90b':'rgba(255,255,255,.1)')+';background:'+(on?'rgba(240,185,11,.08)':'transparent')+';color:'+(on?'#f0b90b':'#848e9c')+'">'+
          '<input type="checkbox" data-pid="'+p.id+'" class="rx-chk" '+(on?'checked':'')+' style="width:11px!important;height:11px!important">'+esc(p.name)+'</label>';
      }).join('')+'</div>';
  }
  window.X_filterProdPicker=function(v){
    var q=v.toLowerCase();
    document.querySelectorAll('#bf-prods-list label[data-pname]').forEach(function(l){
      l.style.display=(!q||l.getAttribute('data-pname').indexOf(q)>=0)?'':'none';
    });
  };

  function blogEditorHTML(post) {
    var p=post||{};
    var catOpts=X.postCats.map(function(c){return'<option value="'+c.id+'"'+(p.category_id==c.id?' selected':'')+'>'+esc(c.name)+'</option>';}).join('');
    var existingTags=(p.tags||[]).map(function(t){return t.name;}).join(', ');

    return'<div>'+
      // ── Top action bar ──────────────────────────────────────────────────
      '<div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;flex-wrap:wrap">'+
        '<button onclick="rxExt.closeEditor()" style="background:none;border:none;color:#707a8a;cursor:pointer;font-size:13px">← Back</button>'+
        '<span style="color:rgba(255,255,255,.12)">|</span>'+
        '<select class="rx-inp" id="bf-status" style="width:130px">'+
          '<option value="draft"'+((!p.status||p.status==='draft')?' selected':'')+'>📝 Draft</option>'+
          '<option value="published"'+(p.status==='published'?' selected':'')+'>🌐 Published</option>'+
        '</select>'+
        '<div style="margin-left:auto;display:flex;gap:8px;align-items:center">'+
          '<button class="aax-btn-binance-secondary" onclick="rxExt.savePost('+(p.id||0)+',true)" style="font-size:12px">Save Draft</button>'+
          '<button class="aax-btn-binance-primary" onclick="rxExt.savePost('+(p.id||0)+',false)">'+(p.id?'Update Post':'Publish Post')+'</button>'+
          (p.id&&p.slug?'<a href="/blog/'+esc(p.slug||'')+'" target="_blank" class="aax-btn-binance-secondary" style="text-decoration:none;font-size:12px" title="View in storefront">View ↗</a>':'')+
        '</div>'+
      '</div>'+

      // ── Title ────────────────────────────────────────────────────────────
      '<input class="rx-inp" id="bf-title" value="'+esc(p.title||'')+'" placeholder="Post title…" style="font-size:19px;font-weight:700;margin-bottom:8px;padding:12px 14px" oninput="rxBlogOnTitleInput()">'+

      // ── Slug row ─────────────────────────────────────────────────────────
      '<div style="display:flex;align-items:center;gap:6px;margin-bottom:14px;background:rgba(255,255,255,.03);padding:7px 12px;border-radius:8px;border:1px solid rgba(255,255,255,.07)">'+
        '<span style="font-size:11px;color:#707a8a;white-space:nowrap">URL: /blog/</span>'+
        '<input id="bf-slug" value="'+esc(p.slug||'')+'" style="background:none;border:none;color:#f0b90b;font-size:11px;font-family:monospace;outline:none;flex:1;min-width:0" placeholder="post-slug" oninput="rxBlogAnalyze()">'+
        '<button onclick="rxBlogRegenSlug()" title="Regenerate from title" style="background:none;border:none;color:#707a8a;cursor:pointer;font-size:11px;flex-shrink:0">↺</button>'+
      '</div>'+

      // ── Two-column layout ─────────────────────────────────────────────────
      '<div style="display:grid;grid-template-columns:1fr 310px;gap:16px;align-items:start">'+

        // LEFT COLUMN ────────────────────────────────────────────────────────
        '<div>'+

          // Cat + Tags
          '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px">'+
            '<div class="rx-field">'+
              '<label class="rx-lbl">Category</label>'+
              '<select class="rx-inp" id="bf-cat"><option value="">— None —</option>'+catOpts+'</select>'+
            '</div>'+
            '<div class="rx-field">'+
              '<label class="rx-lbl">Tags <span style="font-weight:400;color:#707a8a;text-transform:none;font-size:10px">(comma-separated)</span></label>'+
              '<input class="rx-inp" id="bf-tags" value="'+esc(existingTags)+'" placeholder="health, pharmacy, wellness">'+
            '</div>'+
          '</div>'+

          // Excerpt
          '<div class="rx-field" style="margin-bottom:12px">'+
            '<label class="rx-lbl">Excerpt</label>'+
            '<textarea class="rx-inp" id="bf-excerpt" rows="2" oninput="rxBlogAnalyze()">'+esc(p.excerpt||'')+'</textarea>'+
          '</div>'+

          // Rich text editor
          '<div class="rx-field" style="margin-bottom:12px">'+
            '<label class="rx-lbl" style="display:flex;align-items:center;gap:8px">Content <span id="bf-wc" style="font-weight:400;color:#707a8a;text-transform:none;font-size:11px">0 words</span></label>'+
            // Toolbar
            '<div style="display:flex;flex-wrap:wrap;gap:2px;padding:5px 8px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-bottom:none;border-radius:8px 8px 0 0">'+
              tBtn('bold','<b>B</b>','Bold')+
              tBtn('italic','<i>I</i>','Italic')+
              tBtn('underline','<u>U</u>','Underline')+
              '<span style="width:1px;background:rgba(255,255,255,.1);margin:0 3px;display:inline-block;align-self:stretch"></span>'+
              '<button type="button" onclick="beFmt(\'formatBlock\',\'h2\')" style="'+tbtnStyle()+'">H2</button>'+
              '<button type="button" onclick="beFmt(\'formatBlock\',\'h3\')" style="'+tbtnStyle()+'">H3</button>'+
              '<button type="button" onclick="beFmt(\'formatBlock\',\'h4\')" style="'+tbtnStyle()+'">H4</button>'+
              '<span style="width:1px;background:rgba(255,255,255,.1);margin:0 3px;display:inline-block;align-self:stretch"></span>'+
              '<button type="button" onclick="beFmt(\'insertUnorderedList\')" title="Bullet list" style="'+tbtnStyle()+'">≡</button>'+
              '<button type="button" onclick="beFmt(\'insertOrderedList\')" title="Ordered list" style="'+tbtnStyle()+'">1.</button>'+
              '<button type="button" onclick="beFmt(\'formatBlock\',\'blockquote\')" title="Blockquote" style="'+tbtnStyle()+'">❝</button>'+
              '<span style="width:1px;background:rgba(255,255,255,.1);margin:0 3px;display:inline-block;align-self:stretch"></span>'+
              '<button type="button" onclick="beInsertLink()" title="Insert link" style="'+tbtnStyle()+'">🔗</button>'+
              '<button type="button" onclick="beInsertImage()" title="Insert image" style="'+tbtnStyle()+'">🖼</button>'+
              '<span style="width:1px;background:rgba(255,255,255,.1);margin:0 3px;display:inline-block;align-self:stretch"></span>'+
              '<button type="button" onclick="beFmt(\'undo\')" title="Undo" style="'+tbtnStyle()+'">↩</button>'+
              '<button type="button" onclick="beFmt(\'redo\')" title="Redo" style="'+tbtnStyle()+'">↪</button>'+
              '<button type="button" onclick="beToggleSource()" title="Toggle HTML source" style="'+tbtnStyle()+';margin-left:auto;color:#707a8a">⟨/⟩</button>'+
            '</div>'+
            '<div id="bf-content-editor" contenteditable="true" oninput="rxBlogOnContentInput(this)" '+
              'style="min-height:320px;max-height:550px;overflow-y:auto;padding:14px 16px;background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.1);border-radius:0 0 8px 8px;color:#eaecef;line-height:1.75;font-size:14px;outline:none">'+
            '</div>'+
            '<textarea id="bf-content-source" oninput="rxBlogSyncSource()" style="display:none;width:100%;min-height:320px;padding:14px;background:rgba(0,0,0,.3);border:1px solid rgba(255,255,255,.1);border-radius:0 0 8px 8px;color:#0ecb81;font-family:monospace;font-size:12px;line-height:1.5;box-sizing:border-box;resize:vertical"></textarea>'+
          '</div>'+

          // Featured image
          '<div class="rx-field" style="margin-bottom:12px">'+
            '<label class="rx-lbl">Featured Image URL</label>'+
            '<input class="rx-inp" id="bf-img" value="'+esc(p.featured_image||'')+'" placeholder="https://…" oninput="rxBlogAnalyze()">'+
          '</div>'+

          // Related products
          '<div style="margin-bottom:12px">'+
            '<div class="rx-section-lbl" style="margin-bottom:8px">Related Products <span style="font-weight:400;font-size:11px;text-transform:none;color:#707a8a">(shown at end of post)</span></div>'+
            '<div id="bf-prods">'+relProdPickerHTML(p)+'</div>'+
          '</div>'+

          (p.id?'<button onclick="rxExt.delPost('+p.id+')" style="background:none;border:1px solid rgba(246,70,93,.3);color:#f6465d;cursor:pointer;font-size:12px;padding:6px 12px;border-radius:6px">Delete Post</button>':'')+
        '</div>'+

        // RIGHT COLUMN — SEO Sidebar ─────────────────────────────────────────
        '<div id="bf-seo-panel" style="position:sticky;top:12px">'+

          // SEO Score
          '<div class="rx-stat" style="margin-bottom:10px;padding:12px 14px;text-align:center">'+
            '<div class="rx-section-lbl" style="margin-bottom:4px">SEO Score</div>'+
            '<div id="bf-score-widget">'+seoScoreCircleHTML(0,'No keyword')+'</div>'+
          '</div>'+

          // Focus keyword
          '<div class="rx-stat" style="margin-bottom:10px;padding:12px 14px">'+
            '<label class="rx-lbl" style="margin-bottom:6px;display:block">🎯 Focus Keyword</label>'+
            '<input class="rx-inp" id="bf-kw" value="'+esc(p.focus_keyword||'')+'" placeholder="e.g. ibuprofen dosage" oninput="rxBlogAnalyze()" style="margin-bottom:0">'+
          '</div>'+

          // Meta title + desc (inside SEO panel)
          '<div class="rx-stat" style="margin-bottom:10px;padding:12px 14px">'+
            '<div class="rx-section-lbl" style="margin-bottom:10px">Google Preview</div>'+
            '<label class="rx-lbl" style="margin-bottom:4px;display:block">SEO Title</label>'+
            '<input class="rx-inp" id="bf-metatitle" value="'+esc(p.meta_title||'')+'" placeholder="'+esc(p.title||'Post title…')+'" oninput="rxBlogAnalyze()" style="margin-bottom:8px">'+
            '<label class="rx-lbl" style="margin-bottom:4px;display:block">Meta Description</label>'+
            '<textarea class="rx-inp" id="bf-metadesc" rows="2" maxlength="160" oninput="rxBlogAnalyze()" style="margin-bottom:8px">'+esc(p.meta_description||'')+'</textarea>'+
            '<div id="bf-serp">'+buildSerpHTML(p.meta_title||p.title||'',p.meta_description||'',p.slug||'')+'</div>'+
          '</div>'+

          // Analysis tabs
          '<div class="rx-stat" style="padding:0 0 4px">'+
            '<div style="display:flex;border-bottom:1px solid rgba(255,255,255,.07)">'+
              '<button onclick="rxBlogSetTab(0)" id="bft-0" style="flex:1;padding:9px 4px;font-size:11px;border:none;border-bottom:2px solid #f0b90b;background:none;cursor:pointer;color:#f0b90b;font-weight:700">SEO</button>'+
              '<button onclick="rxBlogSetTab(1)" id="bft-1" style="flex:1;padding:9px 4px;font-size:11px;border:none;border-bottom:2px solid transparent;background:none;cursor:pointer;color:#848e9c">Readability</button>'+
              '<button onclick="rxBlogSetTab(2)" id="bft-2" style="flex:1;padding:9px 4px;font-size:11px;border:none;border-bottom:2px solid transparent;background:none;cursor:pointer;color:#848e9c">Settings</button>'+
            '</div>'+
            '<div id="bf-analysis" style="padding:12px 14px;font-size:12px">'+
              '<div style="text-align:center;color:#707a8a;padding:16px 0">Start typing to see analysis…</div>'+
            '</div>'+
          '</div>'+

        '</div>'+
      '</div>'+
    '</div>';
  }

  /* ═══════════════════════ BLOG GLOBAL HANDLERS ═══════════════════════════ */
  var _blogTab=0, _blogTimer=null;

  window.rxBlogSetTab=function(t){
    _blogTab=t;
    for(var i=0;i<3;i++){
      var b=document.getElementById('bft-'+i);
      if(b){b.style.borderBottomColor=i===t?'#f0b90b':'transparent';b.style.color=i===t?'#f0b90b':'#848e9c';b.style.fontWeight=i===t?'700':'400';}
    }
    rxBlogRunAnalysis();
  };

  window.rxBlogOnTitleInput=function(){
    var se=document.getElementById('bf-slug');
    if(se&&!se.getAttribute('data-manual'))se.value=slugify(g('bf-title'));
    rxBlogAnalyze();
  };

  window.rxBlogRegenSlug=function(){
    var se=document.getElementById('bf-slug');
    if(se){se.value=slugify(g('bf-title'));se.removeAttribute('data-manual');}
    rxBlogAnalyze();
  };

  window.rxBlogOnContentInput=function(el){
    var wc=document.getElementById('bf-wc');
    if(wc){var n=stripHtml(el.innerHTML).split(/\s+/).filter(function(w){return w.length>0;}).length;wc.textContent=n+' words';}
    clearTimeout(_blogTimer);_blogTimer=setTimeout(rxBlogRunAnalysis,500);
  };

  window.rxBlogAnalyze=function(){
    clearTimeout(_blogTimer);_blogTimer=setTimeout(rxBlogRunAnalysis,250);
    // live SERP update
    var serp=document.getElementById('bf-serp');
    if(serp)serp.innerHTML=buildSerpHTML(g('bf-metatitle')||g('bf-title'),g('bf-metadesc'),g('bf-slug'));
  };

  window.rxBlogRunAnalysis=function(){
    var body=document.getElementById('bf-analysis');
    if(!body)return;
    var ed=document.getElementById('bf-content-editor');
    var content=ed?ed.innerHTML:'';
    var opts={title:g('bf-title'),slug:g('bf-slug'),metaTitle:g('bf-metatitle')||g('bf-title'),metaDesc:g('bf-metadesc'),focusKw:g('bf-kw'),content:content,featImg:g('bf-img')};
    var seo=computeSeoAnalysis(opts);
    var read=analyzeReadability(content);
    // update score circle
    var sw=document.getElementById('bf-score-widget');
    if(sw)sw.innerHTML=seoScoreCircleHTML(seo.score);
    // render tab content
    if(_blogTab===0){
      var dc=seo.kwDensity?seo.kwDensity.toFixed(1)+'% density':'no keyword';
      body.innerHTML='<div style="font-size:10px;color:#707a8a;margin-bottom:10px">'+seo.wordCount+' words · '+dc+'</div>'+buildChecksHTML(seo.checks);
    } else if(_blogTab===1){
      var rc=read.score>=70?'#0ecb81':read.score>=40?'#f0b90b':'#f6465d';
      body.innerHTML='<div style="display:flex;align-items:center;gap:8px;margin-bottom:10px">'+
        '<span style="font-size:11px;color:#707a8a">Readability</span>'+
        '<span style="font-size:15px;font-weight:800;color:'+rc+'">'+read.score+'%</span>'+
        '<span style="font-size:10px;padding:2px 7px;border-radius:10px;background:'+rc+'22;color:'+rc+';font-weight:700">'+esc(read.fleschLabel)+'</span>'+
      '</div>'+buildChecksHTML(read.checks);
    } else {
      body.innerHTML='<div class="rx-field" style="margin-bottom:10px">'+
        '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:12px;color:#848e9c">'+
          '<input type="checkbox" class="rx-chk" id="bf-noindex"'+(X.postEditing&&X.postEditing.noindex?' checked':'')+'>'+
          'noindex — exclude from search engines'+
        '</label>'+
      '</div>'+
      '<div class="rx-field">'+
        '<label class="rx-lbl">Canonical URL <span style="font-weight:400;text-transform:none;color:#707a8a">(leave blank for auto)</span></label>'+
        '<input class="rx-inp" id="bf-canonical" value="'+esc((X.postEditing&&X.postEditing.canonical_url)||'')+'" placeholder="/blog/'+esc(g('bf-slug')||'post-slug')+'">'+
      '</div>';
    }
  };

  window.rxBlogInit=function(){
    var ed=document.getElementById('bf-content-editor');
    if(ed&&X.postEditing){
      ed.innerHTML=X.postEditing.content||'<p>Start writing here…</p>';
      var n=stripHtml(ed.innerHTML).split(/\s+/).filter(function(w){return w.length>0;}).length;
      var wc=document.getElementById('bf-wc');if(wc)wc.textContent=n+' words';
    }
    // Editor CSS
    var sid='rx-editor-css';
    if(!document.getElementById(sid)){
      var s=document.createElement('style');s.id=sid;
      s.textContent='#bf-content-editor h2{font-size:1.4em;font-weight:700;margin:14px 0 8px;color:#eaecef}'+
        '#bf-content-editor h3{font-size:1.2em;font-weight:600;margin:12px 0 6px;color:#eaecef}'+
        '#bf-content-editor h4{font-size:1.05em;font-weight:600;margin:10px 0 5px;color:#eaecef}'+
        '#bf-content-editor p{margin:0 0 10px;color:#c8d8f0}'+
        '#bf-content-editor ul,#bf-content-editor ol{margin:0 0 10px;padding-left:22px;color:#c8d8f0}'+
        '#bf-content-editor li{margin-bottom:4px}'+
        '#bf-content-editor blockquote{border-left:3px solid #f0b90b;padding:8px 14px;margin:10px 0;background:rgba(240,185,11,.06);color:#f0b90b;font-style:italic;border-radius:0 6px 6px 0}'+
        '#bf-content-editor a{color:#3B82F6;text-decoration:underline}'+
        '#bf-content-editor img{max-width:100%;border-radius:6px;margin:8px 0}'+
        '#bf-content-editor:empty:before{content:attr(placeholder);color:#4a5568}'+
        '.cms-rte h2{font-size:1.4em;font-weight:700;margin:14px 0 8px;color:#eaecef}'+
        '.cms-rte h3{font-size:1.2em;font-weight:600;margin:12px 0 6px;color:#eaecef}'+
        '.cms-rte p{margin:0 0 10px;color:#c8d8f0}'+
        '.cms-rte ul,.cms-rte ol{margin:0 0 10px;padding-left:22px;color:#c8d8f0}'+
        '.cms-rte blockquote{border-left:3px solid #f0b90b;padding:8px 14px;margin:10px 0;background:rgba(240,185,11,.06);color:#f0b90b;font-style:italic;border-radius:0 6px 6px 0}'+
        '.cms-rte a{color:#3B82F6;text-decoration:underline}'+
        '.cms-rte:empty:before{content:"Start writing here…";color:#4a5568}';
      document.head.appendChild(s);
    }
  };

  window.beFmt=function(cmd,val){document.execCommand(cmd,false,val||null);};
  window.beInsertLink=function(){
    var url=prompt('Link URL:');
    if(url){var txt=window.getSelection().toString()||url;document.execCommand('insertHTML',false,'<a href="'+url+'">'+txt+'</a>');}
  };
  window.beInsertImage=function(){
    var url=prompt('Image URL:');
    if(url)document.execCommand('insertHTML',false,'<img src="'+url+'" alt="">');
  };
  window.beToggleSource=function(){
    var ed=document.getElementById('bf-content-editor');
    var src=document.getElementById('bf-content-source');
    if(!ed||!src)return;
    if(src.style.display==='none'){src.value=ed.innerHTML;src.style.display='';ed.style.display='none';}
    else{ed.innerHTML=src.value;ed.style.display='';src.style.display='none';}
  };
  window.rxBlogSyncSource=function(){
    var src=document.getElementById('bf-content-source');
    var ed=document.getElementById('bf-content-editor');
    if(src&&ed&&src.style.display!=='none')ed.innerHTML=src.value;
  };

  /* ═══════════════════════ CMS RICH TEXT HELPERS ══════════════════════════ */
  function cmsRteHTML(id, content) {
    var ts=tbtnStyle();
    return'<div style="margin-bottom:12px">'+
      '<div style="display:flex;flex-wrap:wrap;gap:2px;padding:5px 8px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-bottom:none;border-radius:8px 8px 0 0">'+
        '<button type="button" onclick="beFmt(\'bold\')" style="'+ts+'"><b>B</b></button>'+
        '<button type="button" onclick="beFmt(\'italic\')" style="'+ts+'"><i>I</i></button>'+
        '<button type="button" onclick="beFmt(\'underline\')" style="'+ts+'"><u>U</u></button>'+
        '<span style="width:1px;background:rgba(255,255,255,.1);margin:0 3px;display:inline-block;align-self:stretch"></span>'+
        '<button type="button" onclick="beFmt(\'formatBlock\',\'h2\')" style="'+ts+'">H2</button>'+
        '<button type="button" onclick="beFmt(\'formatBlock\',\'h3\')" style="'+ts+'">H3</button>'+
        '<span style="width:1px;background:rgba(255,255,255,.1);margin:0 3px;display:inline-block;align-self:stretch"></span>'+
        '<button type="button" onclick="beFmt(\'insertUnorderedList\')" title="Bullet list" style="'+ts+'">≡</button>'+
        '<button type="button" onclick="beFmt(\'insertOrderedList\')" title="Ordered list" style="'+ts+'">1.</button>'+
        '<button type="button" onclick="beFmt(\'formatBlock\',\'blockquote\')" title="Blockquote" style="'+ts+'">❝</button>'+
        '<span style="width:1px;background:rgba(255,255,255,.1);margin:0 3px;display:inline-block;align-self:stretch"></span>'+
        '<button type="button" onclick="cmsInsLink()" title="Insert link" style="'+ts+'">🔗</button>'+
        '<button type="button" onclick="cmsToggleSrc(\''+id+'\')" title="Toggle HTML source" style="'+ts+';margin-left:auto;color:#707a8a">⟨/⟩</button>'+
      '</div>'+
      '<div id="'+id+'" contenteditable="true" class="cms-rte" '+
        'style="min-height:220px;max-height:500px;overflow-y:auto;padding:14px 16px;background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.1);border-radius:0 0 8px 8px;color:#eaecef;line-height:1.75;font-size:14px;outline:none">'+
      '</div>'+
      '<textarea id="'+id+'-src" style="display:none;width:100%;min-height:220px;padding:14px;background:rgba(0,0,0,.3);border:1px solid rgba(255,255,255,.1);border-radius:0 0 8px 8px;color:#0ecb81;font-family:monospace;font-size:12px;line-height:1.5;box-sizing:border-box;resize:vertical"></textarea>'+
    '</div>';
  }
  window.cmsInsLink=function(){
    var url=prompt('Link URL:');
    if(url){var txt=window.getSelection().toString()||url;document.execCommand('insertHTML',false,'<a href="'+url+'">'+txt+'</a>');}
  };
  window.cmsToggleSrc=function(id){
    var ed=document.getElementById(id);var src=document.getElementById(id+'-src');
    if(!ed||!src)return;
    if(src.style.display==='none'){src.value=ed.innerHTML;src.style.display='';ed.style.display='none';}
    else{ed.innerHTML=src.value;ed.style.display='';src.style.display='none';}
  };
  function getCmsRteContent(id){
    var src=document.getElementById(id+'-src');
    if(src&&src.style.display!=='none')return src.value;
    var ed=document.getElementById(id);
    return ed?ed.innerHTML:'';
  }
  window.rxCmsRichInit=function(id,content){
    var ed=document.getElementById(id);
    if(ed)ed.innerHTML=content||'';
  };

  /* ═══════════════════════ SEO ════════════════════════════════════════════ */
  function seoHTML(){
    var tabs=['Products SEO','Redirects','robots.txt'];var t=X.seoSubTab||0;
    var bar='<div style="display:flex;gap:4px;margin-bottom:16px;border-bottom:1px solid rgba(255,255,255,.08);padding-bottom:2px">'+
      tabs.map(function(l,i){return'<button onclick="rxExt.setSeoTab('+i+')" style="padding:6px 14px;font-size:12px;border:none;background:none;cursor:pointer;border-bottom:2px solid '+(t===i?'#f0b90b':'transparent')+';color:'+(t===i?'#f0b90b':'#848e9c')+';font-weight:'+(t===i?'700':'400')+'">'+l+'</button>';}).join('')+'</div>';
    return bar+[seoProductsHTML,seoRedirectsHTML,seoRobotsHTML][t]();
  }

  function seoProductsHTML(){
    if(X.seoProduct)return seoProductEditHTML(X.seoProduct);
    var prods=window._rxProducts||[];
    return'<p style="font-size:12px;color:#707a8a;margin-bottom:12px">Click a product to edit its SEO fields.</p>'+
      '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px">'+
      prods.map(function(p){
        var n=[p.meta_title,p.meta_description,p.focus_keyword].filter(Boolean).length;
        var color=n===3?'#0ecb81':n>0?'#f0b90b':'#f6465d';
        return'<div onclick="rxExt.openSeo('+p.id+')" style="cursor:pointer;padding:10px 12px;background:var(--color-surface-0,#2a2e36);border:1px solid rgba(255,255,255,.08);border-radius:8px;transition:border-color .15s" onmouseover="this.style.borderColor=\'#f0b90b\'" onmouseout="this.style.borderColor=\'rgba(255,255,255,.08)\'">'+
          '<div style="font-size:12px;font-weight:600;color:#eaecef;margin-bottom:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+esc(p.name)+'</div>'+
          '<div style="font-size:10px;color:#707a8a;margin-bottom:5px">'+esc(p.slug)+'</div>'+
          '<div style="font-size:10px;font-weight:700;color:'+color+'">'+n+'/3 SEO fields</div>'+
        '</div>';
      }).join('')+'</div>';
  }

  function seoProductEditHTML(p){
    var st=p.meta_title||p.name||'',sd=p.meta_description||'',su='/products/'+p.id+'/'+encodeURIComponent(p.slug||'');
    var tl=st.length,dl=sd.length;
    return'<div>'+
      '<button onclick="rxExt.closeSeo()" style="background:none;border:none;color:#707a8a;cursor:pointer;font-size:12px;margin-bottom:14px">← Back to products</button>'+
      '<div style="font-size:14px;font-weight:700;color:#eaecef;margin-bottom:14px">'+esc(p.name)+'</div>'+
      '<div class="rx-section-lbl">Google SERP Preview</div>'+
      '<div id="seo-serp-box" style="background:#fff;border-radius:8px;padding:12px 16px;margin-bottom:6px;font-family:Arial,sans-serif">'+
        '<div style="font-size:12px;color:#006621;margin-bottom:2px">grandrx.co.uk'+esc(su)+'</div>'+
        '<div id="seo-serp-title" style="font-size:18px;color:#1a0dab;margin-bottom:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+esc(st)+'</div>'+
        '<div id="seo-serp-desc" style="font-size:13px;color:#545454;line-height:1.4">'+esc(sd||'No meta description.')+'</div>'+
      '</div>'+
      '<div style="display:flex;gap:14px;font-size:10px;margin-bottom:14px">'+
        '<span id="seo-title-len" style="color:'+(tl>60?'#f6465d':tl>50?'#f0b90b':'#0ecb81')+'">Title: '+tl+'/60</span>'+
        '<span id="seo-desc-len" style="color:'+(dl>155?'#f6465d':dl>140?'#f0b90b':'#0ecb81')+'">Desc: '+dl+'/155</span>'+
      '</div>'+
      '<div class="rx-r2" style="margin-bottom:12px">'+
        '<div class="rx-field"><label class="rx-lbl">Meta Title (max 60)</label>'+
          '<input class="rx-inp" id="seo-title" value="'+esc(p.meta_title||'')+'" maxlength="70" placeholder="'+esc(p.name)+'" oninput="rxExt.serpPreview()"></div>'+
        '<div class="rx-field"><label class="rx-lbl">Focus Keyword</label>'+
          '<input class="rx-inp" id="seo-kw" value="'+esc(p.focus_keyword||'')+'" placeholder="e.g. ibuprofen 200mg"></div>'+
      '</div>'+
      '<div class="rx-field" style="margin-bottom:12px"><label class="rx-lbl">Meta Description (max 155)</label>'+
        '<textarea class="rx-inp" id="seo-desc" rows="3" maxlength="155" oninput="rxExt.serpPreview()">'+esc(p.meta_description||'')+'</textarea></div>'+
      '<div class="rx-r2" style="margin-bottom:12px">'+
        '<div class="rx-field"><label class="rx-lbl">OG Title</label>'+
          '<input class="rx-inp" id="seo-ogtitle" value="'+esc(p.og_title||'')+'" placeholder="'+esc(p.meta_title||p.name||'')+'"></div>'+
        '<div class="rx-field"><label class="rx-lbl">OG Description</label>'+
          '<input class="rx-inp" id="seo-ogdesc" value="'+esc(p.og_description||'')+'" placeholder="'+esc(p.meta_description||'')+'"></div>'+
      '</div>'+
      '<div class="rx-r2" style="margin-bottom:12px">'+
        '<div class="rx-field"><label class="rx-lbl">OG Image URL</label><input class="rx-inp" id="seo-ogimg" value="'+esc(p.og_image_url||'')+'" placeholder="https://…"></div>'+
        '<div class="rx-field"><label class="rx-lbl">Canonical URL</label><input class="rx-inp" id="seo-canonical" value="'+esc(p.canonical_url||'')+'" placeholder="'+esc(su)+'"></div>'+
      '</div>'+
      '<div class="rx-field" style="margin-bottom:16px"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:12px;color:#848e9c">'+
        '<input type="checkbox" class="rx-chk" id="seo-noindex" '+(p.noindex?'checked':'')+'>noindex — exclude from search engines</label></div>'+
      '<div style="display:flex;gap:8px">'+
        '<button class="aax-btn-binance-primary" onclick="rxExt.saveSeo('+p.id+')">Save SEO</button>'+
        '<button onclick="rxExt.closeSeo()" class="aax-btn-binance-secondary">Cancel</button>'+
      '</div></div>';
  }

  function seoRedirectsHTML(){
    var editId=X.seoRedirectEditing;
    var editRdr=editId?X.redirects.find(function(r){return r.id===editId;})||{}:null;
    var rows=X.redirects.map(function(r){
      if(editId===r.id){
        return'<tr style="border-top:1px solid rgba(255,255,255,.05);background:rgba(240,185,11,.04)">'+
          '<td style="padding:6px 8px"><input class="rx-inp" id="rdr-edit-from" value="'+esc(r.from_path)+'" style="font-family:monospace;font-size:11px;padding:4px 8px"></td>'+
          '<td style="padding:6px 8px"><input class="rx-inp" id="rdr-edit-to" value="'+esc(r.to_path)+'" style="font-family:monospace;font-size:11px;padding:4px 8px"></td>'+
          '<td style="padding:6px 8px"><select class="rx-inp" id="rdr-edit-code" style="font-size:11px;padding:4px 6px"><option value="301"'+(r.status_code==301?' selected':'')+'>301</option><option value="302"'+(r.status_code==302?' selected':'')+'>302</option></select></td>'+
          '<td style="padding:6px 8px;color:#707a8a;font-size:11px">'+r.hits+' hits</td>'+
          '<td style="padding:6px 8px;text-align:right;white-space:nowrap">'+
            '<button onclick="rxExt.saveRedirectEdit('+r.id+')" class="aax-btn-binance-primary" style="font-size:11px;padding:3px 10px">Save</button> '+
            '<button onclick="rxExt.cancelRedirectEdit()" class="aax-btn-binance-secondary" style="font-size:11px;padding:3px 10px">Cancel</button>'+
          '</td>'+
        '</tr>';
      }
      return'<tr style="border-top:1px solid rgba(255,255,255,.05)">'+
        '<td style="padding:8px 10px;font-size:12px;color:#848e9c;font-family:monospace">'+esc(r.from_path)+'</td>'+
        '<td style="padding:8px 10px;font-size:12px;color:#eaecef;font-family:monospace">'+esc(r.to_path)+'</td>'+
        '<td style="padding:8px 10px"><span style="font-size:10px;font-weight:700;padding:2px 6px;border-radius:4px;background:rgba(240,185,11,.1);color:#f0b90b">'+r.status_code+'</span></td>'+
        '<td style="padding:8px 10px;color:#707a8a;font-size:11px">'+r.hits+' hits</td>'+
        '<td style="padding:8px 10px;text-align:right;white-space:nowrap">'+
          '<button onclick="rxExt.startRedirectEdit('+r.id+')" style="background:rgba(240,185,11,.1);border:1px solid rgba(240,185,11,.2);color:#f0b90b;cursor:pointer;font-size:11px;padding:2px 8px;border-radius:4px;margin-right:4px">Edit</button>'+
          '<button onclick="rxExt.delRedirect('+r.id+')" style="background:none;border:none;color:#f6465d;cursor:pointer;font-size:13px">✕</button>'+
        '</td>'+
      '</tr>';
    }).join('');
    return'<div>'+
      '<div class="rx-stat" style="margin-bottom:14px">'+
        '<div class="rx-section-lbl" style="margin-bottom:12px">Add Redirect</div>'+
        '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">'+
          '<div style="flex:1;min-width:130px"><label class="rx-lbl">From Path</label><input class="rx-inp" id="rdr-from" placeholder="/old-page"></div>'+
          '<div style="flex:1;min-width:130px"><label class="rx-lbl">To Path</label><input class="rx-inp" id="rdr-to" placeholder="/new-page"></div>'+
          '<div style="width:100px"><label class="rx-lbl">Code</label><select class="rx-inp" id="rdr-code"><option value="301">301</option><option value="302">302</option></select></div>'+
          '<button class="aax-btn-binance-primary" onclick="rxExt.addRedirect()">+ Add</button>'+
        '</div></div>'+
      (X.redirects.length===0?'<div style="padding:20px;text-align:center;color:#707a8a;font-size:12px">No redirects.</div>':
      '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">'+
        '<thead><tr style="color:#707a8a;font-size:11px;text-transform:uppercase;letter-spacing:.04em;text-align:left"><th style="padding:8px 10px">From</th><th style="padding:8px 10px">To</th><th style="padding:8px 10px">Code</th><th style="padding:8px 10px">Hits</th><th></th></tr></thead>'+
        '<tbody>'+rows+'</tbody></table></div>')+
    '</div>';
  }

  function seoRobotsHTML(){
    var r=X.cmsBlocks.robots||{};
    return'<div>'+
      '<p style="font-size:12px;color:#707a8a;margin-bottom:12px">Manage <code style="color:#f0b90b">/robots.txt</code> — served at that URL.</p>'+
      '<div class="rx-field"><label class="rx-lbl">Content</label>'+
        '<textarea class="rx-inp" id="robots-txt" rows="12" style="font-family:monospace;font-size:12px">'+esc(r.text||'User-agent: *\nDisallow: /admin\nDisallow: /api/\nDisallow: /cart\nDisallow: /checkout\nDisallow: /account\nDisallow: /payment/\n\nSitemap: https://grandrx.co.uk/sitemap.xml')+'</textarea></div>'+
      '<button class="aax-btn-binance-primary" style="margin-top:8px" onclick="rxExt.saveRobots()">Save robots.txt</button></div>';
  }

  /* ═══════════════════════ CMS ════════════════════════════════════════════ */
  function cmsHTML(){
    var tabs=['Hero Banner','Announcement','About','FAQ','Static Pages'];var t=X.cmsSubTab||0;
    var bar='<div style="display:flex;gap:4px;margin-bottom:16px;border-bottom:1px solid rgba(255,255,255,.08);padding-bottom:2px;flex-wrap:wrap">'+
      tabs.map(function(l,i){return'<button onclick="rxExt.setCmsTab('+i+')" style="padding:6px 14px;font-size:12px;border:none;background:none;cursor:pointer;border-bottom:2px solid '+(t===i?'#f0b90b':'transparent')+';color:'+(t===i?'#f0b90b':'#848e9c')+';font-weight:'+(t===i?'700':'400')+'">'+l+'</button>';}).join('')+'</div>';
    return bar+[cmsHeroHTML,cmsAnnouncementHTML,cmsAboutHTML,cmsFaqHTML,cmsStaticHTML][t]();
  }

  function cmsHeroHTML(){
    var h=X.cmsBlocks.hero||{};
    return'<div>'+
      '<div class="rx-field"><label class="rx-lbl">Headline</label><input class="rx-inp" id="cms-hero-hl" value="'+esc(h.headline||'')+'"></div>'+
      '<div class="rx-field"><label class="rx-lbl">Subtext</label><textarea class="rx-inp" id="cms-hero-st" rows="2">'+esc(h.subtext||'')+'</textarea></div>'+
      '<div class="rx-r2">'+
        '<div class="rx-field"><label class="rx-lbl">CTA Label</label><input class="rx-inp" id="cms-hero-cta" value="'+esc(h.cta_label||'Shop Now')+'"></div>'+
        '<div class="rx-field"><label class="rx-lbl">CTA URL</label><input class="rx-inp" id="cms-hero-url" value="'+esc(h.cta_url||'/products')+'"></div></div>'+
      '<div class="rx-field"><label class="rx-lbl">Background Image URL</label><input class="rx-inp" id="cms-hero-img" value="'+esc(h.image||'')+'"></div>'+
      (h.image?'<img src="'+esc(h.image)+'" style="max-height:90px;border-radius:8px;margin-bottom:10px;object-fit:cover" onerror="this.style.display=\'none\'">':'')+
      '<div style="display:flex;gap:8px;align-items:center">'+
        '<button class="aax-btn-binance-primary" onclick="rxExt.saveCmsBlock(\'hero\',{headline:g(\'cms-hero-hl\'),subtext:g(\'cms-hero-st\'),cta_label:g(\'cms-hero-cta\'),cta_url:g(\'cms-hero-url\'),image:g(\'cms-hero-img\')})">Save Hero</button>'+
        '<a href="/" target="_blank" class="aax-btn-binance-secondary" style="text-decoration:none;font-size:12px">Preview ↗</a>'+
      '</div></div>';
  }

  function cmsAnnouncementHTML(){
    var b=X.cmsBlocks.announcement||{};
    return'<div>'+
      '<div class="rx-field"><label class="rx-lbl">Bar Text</label><input class="rx-inp" id="cms-ann-text" value="'+esc(b.text||'')+'"></div>'+
      '<div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:10px;align-items:flex-end;margin-bottom:14px">'+
        '<div class="rx-field"><label class="rx-lbl">Background Colour</label><input class="rx-inp" type="color" id="cms-ann-bg" value="'+esc(b.bg_color||'#3B82F6')+'" style="height:38px;padding:4px 8px"></div>'+
        '<div class="rx-field"><label class="rx-lbl">Text Colour</label><input class="rx-inp" type="color" id="cms-ann-tc" value="'+esc(b.text_color||'#ffffff')+'" style="height:38px;padding:4px 8px"></div>'+
        '<div class="rx-field" style="padding-top:22px"><label style="display:flex;align-items:center;gap:6px;font-size:12px;color:#848e9c;cursor:pointer"><input type="checkbox" class="rx-chk" id="cms-ann-active" '+(b.active!==false?'checked':'')+'>Show bar</label></div>'+
        '<div></div>'+
      '</div>'+
      '<div style="margin-bottom:14px;padding:10px 14px;border-radius:8px;font-size:13px;font-weight:600;text-align:center" id="cms-ann-preview" '+
        'style="background:'+(b.bg_color||'#3B82F6')+';color:'+(b.text_color||'#fff')+'">'+
        esc(b.text||'Announcement preview')+
      '</div>'+
      '<button class="aax-btn-binance-primary" onclick="rxExt.saveAnnouncement()">Save</button></div>';
  }

  function cmsAboutHTML(){
    var b=X.cmsBlocks.about||{};
    return'<div>'+
      '<div class="rx-field">'+
        '<label class="rx-lbl" style="display:flex;align-items:center;gap:8px;margin-bottom:6px">About Content'+
          '<a href="/about" target="_blank" style="font-size:10px;font-weight:400;color:#707a8a;text-decoration:none;text-transform:none;margin-left:auto">Preview ↗</a>'+
        '</label>'+
        cmsRteHTML('cms-rte-about','')+
      '</div>'+
      '<button class="aax-btn-binance-primary" onclick="rxExt.saveCmsAbout()">Save</button></div>';
  }

  function cmsFaqHTML(){
    var b=X.cmsBlocks.faq||{};var items=b.items||[];
    var rows=items.map(function(item,i){
      return'<div style="display:flex;gap:8px;align-items:flex-start;margin-bottom:8px">'+
        '<div style="flex:1"><input class="rx-inp" data-faq-q="'+i+'" value="'+esc(item.q||'')+'" placeholder="Question" style="margin-bottom:5px">'+
        '<textarea class="rx-inp" data-faq-a="'+i+'" rows="2" placeholder="Answer">'+esc(item.a||'')+'</textarea></div>'+
        '<button onclick="rxExt.removeFaqItem('+i+')" style="background:none;border:none;color:#f6465d;cursor:pointer;padding:4px;margin-top:8px">✕</button></div>';
    }).join('');
    return'<div><div id="cms-faq-items">'+rows+'</div>'+
      '<button onclick="rxExt.addFaqItem()" class="aax-btn-binance-secondary" style="margin-bottom:14px">+ Add FAQ Item</button>'+
      '<div><button class="aax-btn-binance-primary" onclick="rxExt.saveFaq()">Save FAQ</button></div></div>';
  }

  function cmsStaticHTML(){
    var b=X.cmsBlocks;var pages=[{key:'terms',label:'Terms & Conditions'},{key:'privacy',label:'Privacy Policy'}];
    var t=X.cmsStaticPage||'terms';
    var sel='<div style="display:flex;gap:8px;margin-bottom:14px">'+
      pages.map(function(p){return'<button onclick="rxExt.setCmsStaticPage(\''+p.key+'\')" style="padding:5px 14px;font-size:12px;border-radius:5px;cursor:pointer;border:1px solid '+(t===p.key?'#f0b90b':'rgba(255,255,255,.12)')+';background:'+(t===p.key?'rgba(240,185,11,.08)':'transparent')+';color:'+(t===p.key?'#f0b90b':'#848e9c')+'">'+p.label+'</button>';}).join('')+'</div>';
    var cur=b[t]||{};
    var previewUrl=t==='terms'?'/terms':'/privacy';
    return'<div>'+sel+
      '<div class="rx-field">'+
        '<label class="rx-lbl" style="display:flex;align-items:center;gap:8px;margin-bottom:6px">Content'+
          '<a href="'+previewUrl+'" target="_blank" style="font-size:10px;font-weight:400;color:#707a8a;text-decoration:none;text-transform:none;margin-left:auto">Preview ↗</a>'+
        '</label>'+
        cmsRteHTML('cms-rte-static','')+
      '</div>'+
      '<button class="aax-btn-binance-primary" onclick="rxExt.saveCmsStatic()">Save</button></div>';
  }

  /* ═══════════════════════ CMS RICH EDITOR INIT ═══════════════════════════ */
  window.rxCmsInit=function(){
    var tab=X.cmsSubTab||0;
    if(tab===2){// About
      var b=X.cmsBlocks.about||{};
      rxCmsRichInit('cms-rte-about',b.content||'');
    } else if(tab===4){// Static pages
      var t=X.cmsStaticPage||'terms';
      var cur=(X.cmsBlocks[t])||{};
      rxCmsRichInit('cms-rte-static',cur.content||'');
    }
  };

  /* ═══════════════════════ ORDERS ═════════════════════════════════════════ */
  function ordersHTML(){
    if(X.selOrder)return orderDetailHTML(X.selOrder);
    var opts=['all','pending','processing','dispatched','delivered','cancelled','refunded'];
    var sc={pending:'#f0b90b',processing:'#3B82F6',dispatched:'#0ecb81',delivered:'#0ecb81',cancelled:'#f6465d',refunded:'#848e9c'};
    var statusBar='<div style="display:flex;align-items:center;gap:6px;margin-bottom:10px;flex-wrap:wrap">'+
      opts.map(function(s){
        var lbl=s==='all'?'All':s.charAt(0).toUpperCase()+s.slice(1);
        var cnt=s==='all'?X.orders.length:X.orders.filter(function(o){return o.status===s;}).length;
        return'<button onclick="rxExt.setOrderFilter(\''+s+'\')" style="padding:4px 10px;font-size:11px;border-radius:5px;cursor:pointer;border:1px solid '+(X.orderFilter===s?'#f0b90b':'rgba(255,255,255,.12)')+';background:'+(X.orderFilter===s?'rgba(240,185,11,.1)':'transparent')+';color:'+(X.orderFilter===s?'#f0b90b':'#848e9c')+'">'+lbl+' ('+cnt+')</button>';
      }).join('')+
      '<button onclick="rxExt.refreshOrders()" style="margin-left:auto;padding:4px 10px;font-size:11px;border-radius:5px;cursor:pointer;border:1px solid rgba(255,255,255,.12);background:transparent;color:#848e9c">↻ Refresh</button></div>';

    // Search + date filters
    var filters='<div style="display:flex;gap:8px;align-items:flex-end;margin-bottom:14px;flex-wrap:wrap">'+
      '<div style="flex:2;min-width:180px"><label class="rx-lbl">Search</label>'+
        '<input class="rx-inp" id="ord-search" placeholder="Name, email or #order ID…" value="'+esc(X.orderSearch)+'" oninput="rxExt.setOrderSearch(this.value)" style="font-size:12px;padding:6px 10px"></div>'+
      '<div><label class="rx-lbl">From</label><input class="rx-inp" type="date" id="ord-date-from" value="'+esc(X.orderDateFrom)+'" onchange="rxExt.setOrderDateFrom(this.value)" style="font-size:12px;padding:6px 8px"></div>'+
      '<div><label class="rx-lbl">To</label><input class="rx-inp" type="date" id="ord-date-to" value="'+esc(X.orderDateTo)+'" onchange="rxExt.setOrderDateTo(this.value)" style="font-size:12px;padding:6px 8px"></div>'+
      (X.orderSearch||X.orderDateFrom||X.orderDateTo?'<button onclick="rxExt.clearOrderFilters()" class="aax-btn-binance-secondary" style="font-size:11px;align-self:flex-end">Clear</button>':'')+
    '</div>';

    var q=(X.orderSearch||'').toLowerCase();
    var flt=X.orders.filter(function(o){
      if(X.orderFilter!=='all'&&o.status!==X.orderFilter)return false;
      if(q){
        var hay=(o.customer_name||'')+' '+(o.customer_email||'')+' #'+o.id;
        if(hay.toLowerCase().indexOf(q)<0)return false;
      }
      if(X.orderDateFrom&&o.created_at&&o.created_at.slice(0,10)<X.orderDateFrom)return false;
      if(X.orderDateTo&&o.created_at&&o.created_at.slice(0,10)>X.orderDateTo)return false;
      return true;
    });

    if(!flt.length)return statusBar+filters+'<div style="padding:30px;text-align:center;color:#707a8a">No orders found.</div>';
    var rows=flt.map(function(o){
      var c=sc[o.status]||'#848e9c';
      return'<tr style="border-top:1px solid rgba(255,255,255,.05);cursor:pointer" onclick="rxExt.openOrder('+o.id+')">'+
        '<td style="padding:10px 12px;font-weight:700;color:#eaecef">#'+o.id+'</td>'+
        '<td style="padding:10px 12px"><div style="font-size:13px;color:#eaecef">'+esc(o.customer_name||'Guest')+'</div>'+
          '<div style="font-size:10px;color:#707a8a">'+esc(o.customer_email||'')+'</div></td>'+
        '<td style="padding:10px 12px;font-weight:700;color:#f0b90b">'+fmt(o.total_pence||0)+'</td>'+
        '<td style="padding:10px 12px"><span style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:10px;font-weight:700;background:'+c+'22;color:'+c+';border:1px solid '+c+'44">'+esc(o.status||'—')+'</span></td>'+
        '<td style="padding:10px 12px;color:#707a8a;font-size:11px">'+(o.created_at?o.created_at.slice(0,10):'—')+'</td>'+
        '<td style="padding:10px 12px;color:#707a8a;font-size:11px">'+((o.items&&o.items.length)||0)+' item'+(o.items&&o.items.length!==1?'s':'')+'</td>'+
        '<td style="padding:10px 12px;font-size:10px;color:#0ecb81">'+(o.tracking_number?'📦 '+esc(o.tracking_number):'')+'</td>'+
      '</tr>';
    }).join('');
    return statusBar+filters+'<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">'+
      '<thead><tr style="color:#707a8a;font-size:11px;text-transform:uppercase;letter-spacing:.04em;text-align:left">'+
        '<th style="padding:8px 12px">Order</th><th style="padding:8px 12px">Customer</th><th style="padding:8px 12px">Total</th><th style="padding:8px 12px">Status</th><th style="padding:8px 12px">Date</th><th style="padding:8px 12px">Items</th><th style="padding:8px 12px">Tracking</th>'+
      '</tr></thead><tbody>'+rows+'</tbody></table></div>';
  }

  function orderDetailHTML(o){
    var sc={pending:'#f0b90b',processing:'#3B82F6',dispatched:'#0ecb81',delivered:'#0ecb81',cancelled:'#f6465d',refunded:'#848e9c'};
    var color=sc[o.status]||'#848e9c';
    var statusOpts=['pending','processing','dispatched','delivered','cancelled','refunded'];
    var addr=[o.address_line1,o.address_line2,o.city,o.postcode,o.country].filter(Boolean).join(', ');
    var items=(o.items||[]).map(function(i){
      return'<tr style="border-top:1px solid rgba(255,255,255,.05)">'+
        '<td style="padding:8px 12px;color:#eaecef">'+esc(i.product_name||'Product #'+i.product_id)+'</td>'+
        '<td style="padding:8px 12px;color:#848e9c;text-align:center">×'+i.qty+'</td>'+
        '<td style="padding:8px 12px;text-align:right;color:#848e9c">'+fmt(i.price_pence||0)+'</td>'+
        '<td style="padding:8px 12px;text-align:right;color:#f0b90b;font-weight:700">'+fmt((i.price_pence||0)*i.qty)+'</td>'+
      '</tr>';
    }).join('');
    return'<div>'+
      '<div style="display:flex;align-items:center;gap:10px;margin-bottom:18px;flex-wrap:wrap">'+
        '<button onclick="rxExt.closeOrder()" style="background:none;border:none;color:#707a8a;cursor:pointer;font-size:13px">← Orders</button>'+
        '<span style="color:rgba(255,255,255,.1)">|</span>'+
        '<span style="font-size:16px;font-weight:800;color:#eaecef">Order #'+o.id+'</span>'+
        '<span style="padding:3px 10px;border-radius:10px;font-size:11px;font-weight:700;background:'+color+'22;color:'+color+';border:1px solid '+color+'44">'+esc(o.status)+'</span>'+
        '<span style="margin-left:auto;font-size:20px;font-weight:800;color:#f0b90b">'+fmt(o.total_pence||0)+'</span>'+
        '<button onclick="rxExt.printPackingSlip('+o.id+')" style="padding:5px 12px;font-size:11px;border-radius:5px;cursor:pointer;border:1px solid rgba(255,255,255,.12);background:transparent;color:#848e9c">🖨 Print</button>'+
      '</div>'+
      '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:14px">'+
        '<div class="rx-stat" style="padding:12px 14px">'+
          '<div class="rx-section-lbl" style="margin-bottom:8px">👤 Customer</div>'+
          (o.customer_name?'<div style="font-size:13px;font-weight:600;color:#eaecef;margin-bottom:3px">'+esc(o.customer_name)+'</div>':'')+
          (o.customer_email?'<div style="font-size:12px;color:#848e9c"><a href="mailto:'+esc(o.customer_email)+'" style="color:#3B82F6;text-decoration:none">'+esc(o.customer_email)+'</a></div>':'')+
        '</div>'+
        '<div class="rx-stat" style="padding:12px 14px">'+
          '<div class="rx-section-lbl" style="margin-bottom:8px">📍 Delivery Address</div>'+
          '<div style="font-size:12px;color:#848e9c;line-height:1.6">'+(addr?esc(addr):'<span style="color:#707a8a">Not provided</span>')+'</div>'+
        '</div>'+
        '<div class="rx-stat" style="padding:12px 14px">'+
          '<div class="rx-section-lbl" style="margin-bottom:8px">💳 Payment</div>'+
          '<div style="font-size:12px;color:#848e9c">'+esc(o.payment_method||'N/A')+
          (o.payment_asset?' · '+esc(o.payment_asset):'')+
          (o.paid_at?'<br><span style="color:#0ecb81;font-size:11px">✓ Paid '+esc(o.paid_at.slice(0,10))+'</span>':'')+
          '</div>'+
        '</div>'+
        '<div class="rx-stat" style="padding:12px 14px">'+
          '<div class="rx-section-lbl" style="margin-bottom:8px">📅 Dates</div>'+
          '<div style="font-size:12px;color:#848e9c">'+esc((o.created_at||'').slice(0,16))+'</div>'+
        '</div>'+
      '</div>'+
      '<div class="rx-stat" style="margin-bottom:14px">'+
        '<div class="rx-section-lbl" style="margin-bottom:10px">🛒 Order Items</div>'+
        '<table style="width:100%;border-collapse:collapse;font-size:13px">'+
          '<thead><tr style="color:#707a8a;font-size:11px;text-align:left"><th style="padding:8px 12px">Product</th><th style="padding:8px 12px;text-align:center">Qty</th><th style="padding:8px 12px;text-align:right">Unit</th><th style="padding:8px 12px;text-align:right">Total</th></tr></thead>'+
          '<tbody>'+items+'</tbody>'+
          '<tfoot><tr style="border-top:2px solid rgba(255,255,255,.08)"><td colspan="3" style="padding:10px 12px;font-weight:700;color:#848e9c">Order Total</td><td style="padding:10px 12px;font-weight:800;color:#f0b90b;text-align:right">'+fmt(o.total_pence||0)+'</td></tr></tfoot>'+
        '</table></div>'+
      '<div class="rx-stat" style="padding:14px">'+
        '<div class="rx-section-lbl" style="margin-bottom:12px">✏️ Update Order</div>'+
        '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px">'+
          '<div><label class="rx-lbl">Status</label>'+
            '<select class="rx-inp" id="ord-status">'+
              statusOpts.map(function(s){return'<option value="'+s+'"'+(o.status===s?' selected':'')+'>'+s.charAt(0).toUpperCase()+s.slice(1)+'</option>';}).join('')+'</select></div>'+
          '<div><label class="rx-lbl">Tracking Number</label>'+
            '<input class="rx-inp" id="ord-tracking" value="'+esc(o.tracking_number||'')+'" placeholder="e.g. RM123456789GB"></div>'+
        '</div>'+
        '<div class="rx-field"><label class="rx-lbl">Internal Notes</label><textarea class="rx-inp" id="ord-notes" rows="2">'+esc(o.notes||'')+'</textarea></div>'+
        '<div style="display:flex;gap:8px;margin-top:12px">'+
          '<button class="aax-btn-binance-primary" onclick="rxExt.saveOrder('+o.id+')">Update Order</button>'+
          '<button onclick="rxExt.closeOrder()" class="aax-btn-binance-secondary">Cancel</button>'+
        '</div></div>'+
    '</div>';
  }

  /* ═══════════════════════ STAFF ══════════════════════════════════════════ */
  function staffHTML(){
    if(X.staffEditing!==null)return staffEditFormHTML(X.staffEditing);
    var roleColor={super_admin:'#f0b90b',admin:'#f0b90b',office_manager:'#3B82F6',team_leader:'#0ecb81',agent:'#848e9c'};
    var q=(X.staffSearch||'').toLowerCase();
    var filtered=q?X.staff.filter(function(s){return (s.name||'').toLowerCase().indexOf(q)>=0||(s.email||'').toLowerCase().indexOf(q)>=0;}):X.staff;
    var rows=filtered.map(function(s){
      var rc=roleColor[s.role]||'#848e9c';
      return'<tr style="border-top:1px solid rgba(255,255,255,.05)">'+
        '<td style="padding:10px 12px"><div style="font-weight:600;color:#eaecef">'+esc(s.name)+'</div><div style="font-size:10px;color:#707a8a">ID: '+s.id+'</div></td>'+
        '<td style="padding:10px 12px;color:#848e9c;font-size:12px">'+esc(s.email)+'</td>'+
        '<td style="padding:10px 12px"><span style="font-size:10px;padding:2px 8px;border-radius:10px;font-weight:700;background:'+rc+'22;color:'+rc+';border:1px solid '+rc+'44">'+esc(s.role)+'</span></td>'+
        '<td style="padding:10px 12px"><span style="font-size:10px;padding:2px 7px;border-radius:10px;font-weight:700;'+(s.active?'background:rgba(14,203,129,.08);color:#0ecb81;border:1px solid rgba(14,203,129,.2)':'background:rgba(246,70,93,.06);color:#f6465d;border:1px solid rgba(246,70,93,.2)')+'">'+
          (s.active?'Active':'Inactive')+'</span></td>'+
        '<td style="padding:10px 12px;color:#707a8a;font-size:11px">'+(s.created_at?s.created_at.slice(0,10):'—')+'</td>'+
        '<td style="padding:10px 12px;text-align:right">'+
          '<div style="display:flex;gap:5px;justify-content:flex-end">'+
            '<button onclick="rxExt.editStaff('+s.id+')" style="background:rgba(240,185,11,.1);border:1px solid rgba(240,185,11,.2);color:#f0b90b;cursor:pointer;font-size:11px;padding:3px 10px;border-radius:5px">Edit</button>'+
            '<button onclick="rxExt.toggleStaff('+s.id+','+(s.active?0:1)+')" style="background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);color:#848e9c;cursor:pointer;font-size:11px;padding:3px 10px;border-radius:5px">'+(s.active?'Deactivate':'Activate')+'</button>'+
          '</div>'+
        '</td>'+
      '</tr>';
    }).join('');
    var addForm='<div class="rx-stat" style="margin-bottom:16px">'+
      '<div class="rx-section-lbl" style="margin-bottom:12px">Add Staff Member</div>'+
      '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">'+
        '<div style="flex:1;min-width:130px"><label class="rx-lbl">Full Name</label><input class="rx-inp" id="st-name" placeholder="Jane Smith"></div>'+
        '<div style="flex:2;min-width:170px"><label class="rx-lbl">Email</label><input class="rx-inp" id="st-email" type="email" placeholder="jane@example.com"></div>'+
        '<div style="width:150px"><label class="rx-lbl">Role</label><select class="rx-inp" id="st-role">'+
          '<option value="super_admin">Super Admin</option><option value="office_manager">Office Manager</option>'+
          '<option value="team_leader">Team Leader</option><option value="agent" selected>Agent</option>'+
        '</select></div>'+
        '<div style="width:160px"><label class="rx-lbl">Password</label><input class="rx-inp" id="st-pass" type="password" placeholder="Min 6 chars"></div>'+
        '<button class="aax-btn-binance-primary" onclick="rxExt.addStaff()" style="white-space:nowrap">+ Add</button>'+
      '</div></div>';
    var searchBar='<div style="margin-bottom:12px">'+
      '<input class="rx-inp" placeholder="Search by name or email…" value="'+esc(X.staffSearch||'')+'" oninput="rxExt.setStaffSearch(this.value)" style="font-size:12px;max-width:320px">'+
    '</div>';
    return addForm+searchBar+(filtered.length===0?'<div style="padding:30px;text-align:center;color:#707a8a">'+(q?'No staff matching "'+esc(q)+'"':'No staff yet.')+'</div>':
      '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">'+
        '<thead><tr style="color:#707a8a;font-size:11px;text-transform:uppercase;letter-spacing:.04em;text-align:left">'+
          '<th style="padding:8px 12px">Name</th><th style="padding:8px 12px">Email</th><th style="padding:8px 12px">Role</th><th style="padding:8px 12px">Status</th><th style="padding:8px 12px">Joined</th><th></th>'+
        '</tr></thead><tbody>'+rows+'</tbody></table></div>');
  }

  function staffEditFormHTML(s){
    var roles=['super_admin','office_manager','team_leader','agent'];
    return'<div>'+
      '<button onclick="rxExt.closeStaffEdit()" style="background:none;border:none;color:#707a8a;cursor:pointer;font-size:13px;margin-bottom:16px">← Back to staff list</button>'+
      '<div style="font-size:14px;font-weight:700;color:#eaecef;margin-bottom:16px">Edit: '+esc(s.name)+'</div>'+
      '<div class="rx-r2" style="margin-bottom:10px">'+
        '<div class="rx-field"><label class="rx-lbl">Full Name</label><input class="rx-inp" id="se-name" value="'+esc(s.name||'')+'"></div>'+
        '<div class="rx-field"><label class="rx-lbl">Email</label><input class="rx-inp" id="se-email" type="email" value="'+esc(s.email||'')+'"></div>'+
      '</div>'+
      '<div class="rx-r2" style="margin-bottom:10px">'+
        '<div class="rx-field"><label class="rx-lbl">Role</label><select class="rx-inp" id="se-role">'+
          roles.map(function(r){return'<option value="'+r+'"'+(s.role===r?' selected':'')+'>'+r.replace(/_/g,' ').replace(/\b\w/g,function(c){return c.toUpperCase();})+'</option>';}).join('')+
        '</select></div>'+
        '<div class="rx-field"><label class="rx-lbl">Status</label><select class="rx-inp" id="se-active">'+
          '<option value="1"'+(s.active?' selected':'')+'>Active</option>'+
          '<option value="0"'+(!s.active?' selected':'')+'>Inactive</option>'+
        '</select></div>'+
      '</div>'+
      '<div class="rx-field" style="margin-bottom:18px">'+
        '<label class="rx-lbl">New Password <span style="font-weight:400;text-transform:none;color:#707a8a">(leave blank to keep)</span></label>'+
        '<input class="rx-inp" id="se-pass" type="password" placeholder="Min 6 characters">'+
      '</div>'+
      '<div style="display:flex;gap:8px;align-items:center">'+
        '<button class="aax-btn-binance-primary" onclick="rxExt.saveStaffEdit('+s.id+')">Save Changes</button>'+
        '<button onclick="rxExt.closeStaffEdit()" class="aax-btn-binance-secondary">Cancel</button>'+
        '<button onclick="rxExt.deleteStaff('+s.id+')" style="margin-left:auto;background:none;border:1px solid rgba(246,70,93,.3);color:#f6465d;cursor:pointer;font-size:12px;padding:6px 12px;border-radius:6px">Delete Account</button>'+
      '</div></div>';
  }

  /* ═══════════════════════ PUBLIC API ════════════════════════════════════ */
  window.rxExt = {
    /* Analytics */
    setAnalyticsDays:function(d){X.analyticsDays=d;loadAnalytics().then(render);},
    refreshAnalytics:function(){loadAnalytics().then(render);},

    /* Blog */
    openPost:function(id){
      GET(BLOG+'/posts/'+id).then(function(d){X.postEditing=d.post;render();setTimeout(rxBlogInit,80);}).catch(function(e){toast(e.message,'err');});
    },
    closeEditor:function(){X.postEditing=null;render();},
    newPost:function(){
      X.postEditing={id:0,title:'',slug:'',excerpt:'',content:'',status:'draft',category_id:null,featured_image:'',meta_title:'',meta_description:'',focus_keyword:'',noindex:0,related_products:[],tags:[]};
      render();setTimeout(rxBlogInit,80);
    },
    savePost:function(id,forceDraft){
      var ed=document.getElementById('bf-content-editor');
      var srcEl=document.getElementById('bf-content-source');
      var content=srcEl&&srcEl.style.display!=='none'?srcEl.value:(ed?ed.innerHTML:'');
      var title=g('bf-title').trim();if(!title)return toast('Title is required','err');
      var status=forceDraft?'draft':g('bf-status');
      var catId=g('bf-cat');
      var tagNames=g('bf-tags').split(',').map(function(t){return t.trim();}).filter(function(t){return t.length>0;});
      var pids=[];document.querySelectorAll('#bf-prods-list input[data-pid]:checked').forEach(function(el){pids.push(parseInt(el.getAttribute('data-pid')));});
      var noindex=!!(document.getElementById('bf-noindex')||{}).checked;
      var pl={title:title,slug:g('bf-slug'),excerpt:g('bf-excerpt'),content:content,status:status,
        category_id:catId?parseInt(catId):null,featured_image:g('bf-img')||null,
        meta_title:g('bf-metatitle'),meta_description:g('bf-metadesc'),focus_keyword:g('bf-kw'),
        noindex:noindex,product_ids:pids,tag_names:tagNames};
      (id?PATCH(BLOG+'/posts/'+id,pl):POST(BLOG+'/posts',pl))
        .then(function(){toast(id?'Post saved':'Post created');X.postEditing=null;return loadPosts().then(render);})
        .catch(function(e){toast(e.message,'err');});
    },
    delPost:function(id){
      var p=X.posts.find(function(x){return x.id===id;});
      if(!confirm('Delete "'+((p&&p.title)||'this post')+'"?'))return;
      DEL(BLOG+'/posts/'+id).then(function(){toast('Post deleted');X.postEditing=null;return loadPosts().then(render);}).catch(function(e){toast(e.message,'err');});
    },

    /* Blog categories */
    openCatMgr:function(){X.blogCatManaging=true;X._catEditId=0;window._catSlugManual=false;render();},
    closeCatMgr:function(){X.blogCatManaging=false;X._catEditId=0;render();},
    addCat:function(){
      var name=g('cat-name').trim(),slug=g('cat-slug').trim()||slugify(g('cat-name'));
      if(!name)return toast('Category name required','err');
      POST(BLOG+'/categories',{name:name,slug:slug})
        .then(function(){toast('Category added');window._catSlugManual=false;return loadPostCats().then(render);}).catch(function(e){toast(e.message,'err');});
    },
    editCat:function(id){X._catEditId=id;window._catSlugManual=true;render();},
    cancelCatEdit:function(){X._catEditId=0;window._catSlugManual=false;render();},
    saveCatEdit:function(id){
      var name=g('cat-name').trim(),slug=g('cat-slug').trim()||slugify(g('cat-name'));
      if(!name)return toast('Name required','err');
      PATCH(BLOG+'/categories/'+id,{name:name,slug:slug})
        .then(function(){toast('Category updated');X._catEditId=0;return loadPostCats().then(render);}).catch(function(e){toast(e.message,'err');});
    },
    delCat:function(id){
      var c=X.postCats.find(function(x){return x.id===id;});
      if(!confirm('Delete category "'+(c&&c.name)+'"? Posts in this category will become uncategorised.'))return;
      DEL(BLOG+'/categories/'+id).then(function(){toast('Deleted');return loadPostCats().then(render);}).catch(function(e){toast(e.message,'err');});
    },

    /* SEO */
    setSeoTab:function(i){X.seoSubTab=i;render();},
    openSeo:function(id){var p=(window._rxProducts||[]).find(function(x){return x.id===id;});if(p){X.seoProduct=p;render();}},
    closeSeo:function(){X.seoProduct=null;render();},
    serpPreview:function(){
      var t=g('seo-title'),d=g('seo-desc');
      var tt=document.getElementById('seo-serp-title');if(tt)tt.textContent=t||X.seoProduct&&X.seoProduct.name||'';
      var dt=document.getElementById('seo-serp-desc');if(dt)dt.textContent=d||'No meta description.';
      var tl=document.getElementById('seo-title-len');if(tl){tl.textContent='Title: '+t.length+'/60';tl.style.color=t.length>60?'#f6465d':t.length>50?'#f0b90b':'#0ecb81';}
      var dl=document.getElementById('seo-desc-len');if(dl){dl.textContent='Desc: '+d.length+'/155';dl.style.color=d.length>155?'#f6465d':d.length>140?'#f0b90b':'#0ecb81';}
    },
    saveSeo:function(id){
      var pl={meta_title:g('seo-title'),meta_description:g('seo-desc'),focus_keyword:g('seo-kw'),
        og_title:g('seo-ogtitle'),og_description:g('seo-ogdesc'),
        og_image_url:g('seo-ogimg'),canonical_url:g('seo-canonical'),
        noindex:!!(document.getElementById('seo-noindex')||{}).checked};
      PUT(API+'/seo/product/'+id,pl).then(function(){
        toast('SEO saved');
        if(window._rxProducts){var p=window._rxProducts.find(function(x){return x.id===id;});if(p)Object.assign(p,pl);}
        X.seoProduct=null;render();
      }).catch(function(e){toast(e.message,'err');});
    },
    addRedirect:function(){
      var from=g('rdr-from').trim(),to=g('rdr-to').trim(),code=g('rdr-code');
      if(!from||!to)return toast('From and To paths required','err');
      POST(API+'/redirects',{from_path:from,to_path:to,status_code:parseInt(code)})
        .then(function(){toast('Redirect added');return loadRedirects().then(render);}).catch(function(e){toast(e.message,'err');});
    },
    delRedirect:function(id){
      if(!confirm('Delete this redirect?'))return;
      DEL(API+'/redirects/'+id).then(function(){toast('Deleted');return loadRedirects().then(render);}).catch(function(e){toast(e.message,'err');});
    },
    startRedirectEdit:function(id){X.seoRedirectEditing=id;render();},
    cancelRedirectEdit:function(){X.seoRedirectEditing=null;render();},
    saveRedirectEdit:function(id){
      var from=g('rdr-edit-from').trim(),to=g('rdr-edit-to').trim(),code=parseInt(g('rdr-edit-code'));
      if(!from||!to)return toast('Paths required','err');
      // Delete + re-add (no PATCH endpoint for redirects)
      DEL(API+'/redirects/'+id).then(function(){
        return POST(API+'/redirects',{from_path:from,to_path:to,status_code:code});
      }).then(function(){toast('Redirect updated');X.seoRedirectEditing=null;return loadRedirects().then(render);}).catch(function(e){toast(e.message,'err');});
    },
    saveRobots:function(){
      var text=g('robots-txt');
      PUT(API+'/cms',{robots:{text:text}}).then(function(){X.cmsBlocks.robots={text:text};toast('robots.txt saved');}).catch(function(e){toast(e.message,'err');});
    },

    /* CMS */
    setCmsTab:function(i){X.cmsSubTab=i;render();setTimeout(rxCmsInit,80);},
    setCmsStaticPage:function(k){X.cmsStaticPage=k;render();setTimeout(rxCmsInit,80);},
    saveCmsBlock:function(key,data){var p={};p[key]=data;PUT(API+'/cms',p).then(function(){X.cmsBlocks[key]=data;toast('Saved');render();}).catch(function(e){toast(e.message,'err');});},
    saveAnnouncement:function(){
      this.saveCmsBlock('announcement',{text:g('cms-ann-text'),bg_color:g('cms-ann-bg'),text_color:g('cms-ann-tc'),active:!!(document.getElementById('cms-ann-active')||{}).checked});
    },
    saveCmsAbout:function(){
      var content=getCmsRteContent('cms-rte-about');
      this.saveCmsBlock('about',{content:content});
    },
    saveCmsStatic:function(){
      var content=getCmsRteContent('cms-rte-static');
      var t=X.cmsStaticPage||'terms';
      this.saveCmsBlock(t,{content:content});
    },
    addFaqItem:function(){var b=X.cmsBlocks.faq||{items:[]};(b.items=b.items||[]).push({q:'',a:''});X.cmsBlocks.faq=b;render();},
    removeFaqItem:function(i){var b=X.cmsBlocks.faq||{items:[]};(b.items||[]).splice(i,1);X.cmsBlocks.faq=b;render();},
    saveFaq:function(){
      var qs=document.querySelectorAll('[data-faq-q]'),as=document.querySelectorAll('[data-faq-a]'),items=[];
      qs.forEach(function(el,i){items.push({q:el.value,a:(as[i]||{}).value||''});});
      this.saveCmsBlock('faq',{items:items});
    },

    /* Orders */
    setOrderFilter:function(f){X.orderFilter=f;render();},
    setOrderSearch:function(v){X.orderSearch=v;render();},
    setOrderDateFrom:function(v){X.orderDateFrom=v;render();},
    setOrderDateTo:function(v){X.orderDateTo=v;render();},
    clearOrderFilters:function(){X.orderSearch='';X.orderDateFrom='';X.orderDateTo='';render();},
    refreshOrders:function(){loadOrders().then(render);},
    openOrder:function(id){X.selOrder=X.orders.find(function(o){return o.id===id;})||null;render();},
    closeOrder:function(){X.selOrder=null;render();},
    saveOrder:function(id){
      var pl={status:g('ord-status'),tracking_number:g('ord-tracking')||null,notes:g('ord-notes')||null};
      PATCH(API+'/orders/'+id,pl).then(function(){
        toast('Order updated');
        return loadOrders().then(function(){X.selOrder=X.orders.find(function(o){return o.id===id;})||null;render();});
      }).catch(function(e){toast(e.message,'err');});
    },
    printPackingSlip:function(id){
      var o=X.orders.find(function(x){return x.id===id;})||X.selOrder;
      if(!o)return;
      var addr=[o.address_line1,o.address_line2,o.city,o.postcode,o.country].filter(Boolean).join(', ');
      var rows=(o.items||[]).map(function(i){
        return'<tr><td>'+esc(i.product_name||'#'+i.product_id)+'</td><td style="text-align:center">'+i.qty+'</td><td style="text-align:right">'+sym()+(((i.price_pence||0)*i.qty)/100).toFixed(2)+'</td></tr>';
      }).join('');
      var html='<!doctype html><html><head><title>Packing Slip — Order #'+o.id+'</title>'+
        '<style>body{font-family:Arial,sans-serif;font-size:13px;color:#000;margin:24px}h1{font-size:18px;margin-bottom:4px}table{width:100%;border-collapse:collapse;margin-top:12px}th,td{border:1px solid #ccc;padding:6px 10px}th{background:#f5f5f5;font-size:11px;text-transform:uppercase}@media print{.no-print{display:none}}</style>'+
        '</head><body>'+
        '<div style="display:flex;justify-content:space-between;align-items:flex-start">'+
          '<div><h1>GrandRX Packing Slip</h1><div style="color:#666">Order #'+o.id+' &nbsp;·&nbsp; '+esc((o.created_at||'').slice(0,10))+'</div></div>'+
          '<button class="no-print" onclick="window.print()" style="padding:8px 16px;font-size:13px;cursor:pointer">🖨 Print</button>'+
        '</div>'+
        '<hr style="margin:12px 0">'+
        '<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:12px">'+
          '<div><strong>Customer</strong><br>'+(o.customer_name?esc(o.customer_name)+'<br>':'')+(o.customer_email?esc(o.customer_email)+'<br>':'')+'</div>'+
          '<div><strong>Delivery Address</strong><br>'+(addr?esc(addr):'Not provided')+'</div>'+
        '</div>'+
        '<table><thead><tr><th>Product</th><th style="text-align:center">Qty</th><th style="text-align:right">Total</th></tr></thead>'+
        '<tbody>'+rows+'</tbody>'+
        '<tfoot><tr><td colspan="2" style="text-align:right"><strong>Order Total</strong></td><td style="text-align:right"><strong>'+fmt(o.total_pence||0)+'</strong></td></tr></tfoot>'+
        '</table>'+
        '<div style="margin-top:12px;font-size:11px;color:#666">Tracking: '+(o.tracking_number?esc(o.tracking_number):'—')+'</div>'+
        '</body></html>';
      var w=window.open('','_blank','width=700,height=600');
      if(w){w.document.write(html);w.document.close();}
    },

    /* Staff */
    setStaffSearch:function(v){X.staffSearch=v;render();},
    addStaff:function(){
      var name=g('st-name').trim(),email=g('st-email').trim(),role=g('st-role'),pass=g('st-pass');
      if(!name||!email)return toast('Name and email required','err');
      if(!pass||pass.length<6)return toast('Password must be at least 6 characters','err');
      POST('/api/admin/staff',{name:name,email:email,role:role,password:pass})
        .then(function(){toast('Staff member added');['st-name','st-email','st-pass'].forEach(function(i){var el=document.getElementById(i);if(el)el.value='';});return loadStaff().then(render);})
        .catch(function(e){toast(e.message,'err');});
    },
    editStaff:function(id){var s=X.staff.find(function(x){return Number(x.id)===Number(id);});if(s){X.staffEditing=s;render();}},
    closeStaffEdit:function(){X.staffEditing=null;render();},
    saveStaffEdit:function(id){
      var pl={name:g('se-name').trim(),email:g('se-email').trim(),role:g('se-role'),active:parseInt(g('se-active'))};
      var pass=g('se-pass');if(pass&&pass.length>=6)pl.password=pass;
      if(!pl.name||!pl.email)return toast('Name and email required','err');
      PATCH('/api/admin/staff/'+id,pl)
        .then(function(){toast('Staff updated');X.staffEditing=null;return loadStaff().then(render);})
        .catch(function(e){toast(e.message,'err');});
    },
    toggleStaff:function(id,active){
      PATCH('/api/admin/staff/'+id,{active:active})
        .then(function(){toast(active?'Activated':'Deactivated');return loadStaff().then(render);})
        .catch(function(e){toast(e.message,'err');});
    },
    deleteStaff:function(id){
      var s=X.staff.find(function(x){return Number(x.id)===Number(id);});
      if(!confirm('Delete "'+((s&&s.name)||'this staff member')+'"? Cannot be undone.'))return;
      DEL('/api/admin/staff/'+id)
        .then(function(){toast('Deleted');X.staffEditing=null;return loadStaff().then(render);})
        .catch(function(e){toast(e.message,'err');});
    },

    /* Render helpers called by pharmacy-panel.js */
    renderTab:function(tabId){
      if(tabId==='analytics')return analyticsHTML();
      if(tabId==='blog')return X.blogCatManaging?blogCatHTML():(X.postEditing?blogEditorHTML(X.postEditing):blogListHTML());
      if(tabId==='seo')return seoHTML();
      if(tabId==='cms')return cmsHTML();
      if(tabId==='orders')return ordersHTML();
      if(tabId==='staff')return staffHTML();
      return'';
    },
    getAddBtn:function(tabId){
      if(tabId==='blog')return X.blogCatManaging?'':
        '<button class="aax-btn-binance-primary" onclick="rxExt.newPost()">+ New Post</button>';
      if(tabId==='orders')return'<button class="aax-btn-binance-secondary" onclick="window.open(\''+API+'/orders/export\',\'_blank\')" style="font-size:12px">⬇ Export CSV</button>';
      return'';
    },
  };

  /* ═══════════════════════ INIT / PATCHING ════════════════════════════════ */
  var _attempts=0;
  function waitForRxP(){
    if(window.rxP&&window._rxPatchDone!==true){window._rxPatchDone=true;init();}
    else if(++_attempts<60)setTimeout(waitForRxP,200);
  }
  setTimeout(waitForRxP,400);

  function init(){
    var orig=window.rxP.reload;
    window.rxP.reload=function(){
      // Save the active tab so refresh stays on the current section instead of
      // jumping back to the React app's default (dashboard/products) tab.
      var savedTab=window._rxCurrentTab;
      var isExtTab=savedTab&&['analytics','blog','seo','cms','orders','staff'].indexOf(savedTab)>=0;
      orig&&orig();
      Promise.all([loadPosts(),loadPostCats(),loadAnalytics(),loadCms(),loadOrders(),loadRedirects(),loadStaff()]).catch(function(){});
      if(isExtTab){
        // Restore our tab after the React reload settles.
        setTimeout(function(){window._rxCurrentTab=savedTab;patchExtRender(savedTab);},400);
      }
    };
    window.rxP._sym=window.rxP._sym||function(){return(window._rxSettings&&window._rxSettings.currencySymbol)||'£';};
    window.rxP._toast=window.rxP._toast||function(m,t){toast(m,t);};
    loadPosts();loadPostCats();loadAnalytics();loadCms();loadOrders();loadRedirects();loadStaff();
    var origTab=window.rxP.tab;
    window.rxP.tab=function(t){
      origTab(t);
      if(['analytics','blog','seo','cms','orders','staff'].indexOf(t)>=0){
        requestAnimationFrame(function(){patchExtRender(t);});
      }
    };
    window.rxP._renderExt=function(){
      var bodyEl=document.getElementById('rx-ph-panel-body');if(!bodyEl)return;
      var tab=window._rxCurrentTab;if(!tab)return;
      if(['analytics','blog','seo','cms','orders','staff'].indexOf(tab)<0)return;
      patchExtRender(tab);
    };
    pollTabBar();
  }

  function patchExtRender(tab){
    var bodyEl=document.getElementById('rx-ph-panel-body');if(!bodyEl)return;
    var tabBarEl=bodyEl.querySelector('.rx-tab-bar');if(!tabBarEl)return;
    ensureExtTabs(tabBarEl,tab);
    var extDiv=document.getElementById('rx-ext-body');
    if(!extDiv){
      Array.prototype.slice.call(bodyEl.children).forEach(function(c){if(c!==tabBarEl)c.remove();});
      extDiv=document.createElement('div');extDiv.id='rx-ext-body';extDiv.style.cssText='padding:20px;';
      bodyEl.appendChild(extDiv);
    }
    var hdr=document.getElementById('rx-ext-header');
    if(!hdr){hdr=document.createElement('div');hdr.id='rx-ext-header';hdr.className='aax-settings-page-header';bodyEl.insertBefore(hdr,extDiv);}
    var tabLabels={analytics:'📊 Analytics',blog:'📝 Blog',seo:'🔍 SEO',cms:'🎨 CMS',orders:'📦 Orders',staff:'👥 Staff'};
    var addBtn=window.rxExt.getAddBtn(tab);
    hdr.innerHTML='<div><h2>GrandRX Pharmacy</h2><p>'+esc(tabLabels[tab]||'')+'</p></div>'+
      (addBtn?'<div style="display:flex;gap:8px;align-items:center">'+addBtn+'</div>':'');
    extDiv.innerHTML=window.rxExt.renderTab(tab);
    if(tab==='seo')window._rxProducts=window._rxProducts||[];
    if(tab==='blog'&&X.postEditing)setTimeout(rxBlogInit,60);
    if(tab==='cms')setTimeout(rxCmsInit,60);
  }

  var extTabs=[
    {id:'analytics',label:'📊 Analytics'},
    {id:'blog',label:'📝 Blog'},
    {id:'seo',label:'🔍 SEO'},
    {id:'cms',label:'🎨 CMS'},
    {id:'orders',label:'📦 Orders'},
    {id:'staff',label:'👥 Staff'},
  ];

  function ensureExtTabs(tabBarEl,activeTab){
    extTabs.forEach(function(td){
      if(!tabBarEl.querySelector('[data-ext-tab="'+td.id+'"]')){
        var btn=document.createElement('button');
        btn.className='aax-tab-btn';btn.setAttribute('data-ext-tab',td.id);btn.textContent=td.label;
        btn.onclick=function(){window._rxCurrentTab=td.id;window.rxP.tab(td.id);};
        tabBarEl.insertBefore(btn,tabBarEl.querySelector('.rx-tab-bar-right')||null);
      }
      var b=tabBarEl.querySelector('[data-ext-tab="'+td.id+'"]');
      if(b){if(activeTab===td.id)b.classList.add('aax-active');else b.classList.remove('aax-active');}
    });
  }

  var pollTimer=null;
  var _tabObserver=null;
  function pollTabBar(){
    clearInterval(pollTimer);
    // Polling runs indefinitely — no iteration cap — so tabs are always re-injected
    // after any React re-render no matter how long the session lasts.
    pollTimer=setInterval(function(){
      var bodyEl=document.getElementById('rx-ph-panel-body');
      if(bodyEl){
        var tbEl=bodyEl.querySelector('.rx-tab-bar');
        if(tbEl){if(window.rxP&&window.rxP._getProducts)window._rxProducts=window.rxP._getProducts();ensureExtTabs(tbEl,window._rxCurrentTab||'');}
      }
    },500);
    // MutationObserver for instant recovery when React replaces the tab bar DOM.
    if(_tabObserver){_tabObserver.disconnect();_tabObserver=null;}
    _tabObserver=new MutationObserver(function(){
      var bodyEl=document.getElementById('rx-ph-panel-body');if(!bodyEl)return;
      var tbEl=bodyEl.querySelector('.rx-tab-bar');if(!tbEl)return;
      ensureExtTabs(tbEl,window._rxCurrentTab||'');
      // If we are on one of our tabs but the ext body was wiped, re-render it.
      var tab=window._rxCurrentTab;
      if(tab&&['analytics','blog','seo','cms','orders','staff'].indexOf(tab)>=0&&!document.getElementById('rx-ext-body')){
        requestAnimationFrame(function(){patchExtRender(tab);});
      }
    });
    _tabObserver.observe(document.body,{childList:true,subtree:true});
  }

  setTimeout(function(){
    if(window.rxP&&window.rxP._getProducts===undefined)window.rxP._getProducts=function(){return window._rxProducts||[];};
    var origR=window.rxP.reload;
    window.rxP.reload=function(){origR&&origR();setTimeout(function(){if(window._rxS&&window._rxS.products)window._rxProducts=window._rxS.products;},1500);};
  },2000);

})();
